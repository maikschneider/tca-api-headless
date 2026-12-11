<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Login;

use MaikSchneider\TcaApiHeadless\Routing\FrontendBase;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Crypto\HashAlgo;
use TYPO3\CMS\Core\Crypto\HashService;
use TYPO3\CMS\Core\Crypto\PasswordHashing\PasswordHashFactory;
use TYPO3\CMS\Core\Crypto\Random;
use TYPO3\CMS\Core\Information\Typo3Version;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Mail\FluidEmail;
use TYPO3\CMS\Core\Mail\MailerInterface;
use TYPO3\CMS\Core\Mail\TemplatedEmailFactory;
use TYPO3\CMS\Core\PasswordPolicy\Event\EnrichPasswordValidationContextDataEvent;
use TYPO3\CMS\Core\PasswordPolicy\PasswordPolicyAction;
use TYPO3\CMS\Core\PasswordPolicy\PasswordPolicyValidator;
use TYPO3\CMS\Core\PasswordPolicy\Validator\Dto\ContextData;
use TYPO3\CMS\Core\Session\SessionManager;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\TypoScript\AST\Node\RootNode;
use TYPO3\CMS\Core\TypoScript\FrontendTypoScript;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Fluid\View\TemplatePaths;
use TYPO3\CMS\FrontendLogin\Configuration\RecoveryConfiguration;
use TYPO3\CMS\FrontendLogin\Controller\PasswordRecoveryController;
use TYPO3\CMS\FrontendLogin\Domain\Repository\FrontendUserRepository;
use TYPO3\CMS\FrontendLogin\Event\PasswordChangeEvent;
use TYPO3\CMS\FrontendLogin\Event\SendRecoveryEmailEvent;

/**
 * Password recovery like the felogin plugin of the TYPO3 version: the same
 * recovery hash in fe_users, rate limit, mail template, password policy and
 * events. The link in the mail leads to the password reset page of the
 * frontend instead of the plugin.
 *
 * @internal
 */
final readonly class PasswordRecovery
{
    public function __construct(
        private FrontendUserRepository $users,
        private HashService $hashService,
        private Random $random,
        private Context $context,
        private EventDispatcherInterface $eventDispatcher,
        private MailerInterface $mailer,
        private LanguageServiceFactory $languageServiceFactory,
        private PasswordHashFactory $passwordHashFactory,
        private SessionManager $sessionManager,
        private FrontendBase $frontendBase,
        // felogin's limiter: Symfony's factory on TYPO3 13, which implements the interface from Symfony 7.3 on.
        private RateLimiterFactory|RateLimiterFactoryInterface $rateLimiterFactory,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * Why the site cannot send recovery mails, or null.
     */
    public function configurationProblem(LoginSettings $settings): ?string
    {
        if ($settings->passwordResetPage() <= 0) {
            return 'The site setting ' . LoginSettings::PASSWORD_RESET_PAGE . ' names no page.';
        }
        if ($this->sender($settings) === null) {
            return 'Neither felogin.emailFrom and felogin.emailFromName nor the default mail sender of TYPO3 are set.';
        }

        return null;
    }

    /**
     * Sends the recovery mail to the user with this username or email address
     * in the storage folder, if there is one with a valid email address and
     * the rate limit allows it. The time it takes says nothing about that.
     */
    public function request(string $userIdentifier, ServerRequestInterface $request, Site $site, SiteLanguage $language): void
    {
        $settings = new LoginSettings($site);
        $user = $this->users->findUserByUsernameOrEmailOnPages($userIdentifier, $settings->storagePageIds());
        if ($user !== null
            && GeneralUtility::validEmail((string)$user['email'])
            && $this->rateLimiterFactory->create((string)$user['email'])->consume()->isAccepted()
        ) {
            $validUntil = (int)$this->context->getPropertyFromAspect('date', 'timestamp') + 3600 * $settings->recoveryLifetime();
            $hash = $validUntil . '|' . $this->hmac($this->random->generateRandomHexString(16), RecoveryConfiguration::class);
            $this->users->updateForgotHashForUserByUid((int)$user['uid'], $this->hmac($hash, PasswordRecoveryController::class));
            try {
                $this->send($user, $hash, $validUntil, $settings, $request, $site, $language);
            } catch (\Throwable $exception) {
                // Answering with an error would tell that the account exists.
                $this->logger->error('The password recovery mail could not be sent: {message}', ['message' => $exception->getMessage(), 'exception' => $exception]);
            }
        }

        usleep(random_int(200000, 3000000));
    }

    /**
     * The user of a recovery hash that is well-formed, not expired and stored, or null.
     *
     * @return array<string, mixed>|null
     */
    public function user(string $hash): ?array
    {
        if (strpos($hash, '|') !== 10 || (int)explode('|', $hash)[0] < (int)$this->context->getPropertyFromAspect('date', 'timestamp')) {
            return null;
        }

        return $this->users->findOneByForgotPasswordHash($this->hmac($hash, PasswordRecoveryController::class));
    }

    /**
     * @return list<string>
     */
    public function requirements(ServerRequestInterface $request): array
    {
        return $this->withRequest($request, fn (): array => array_values(array_map(
            htmlspecialchars_decode(...),
            $this->passwordPolicyValidator()->getRequirements(),
        )));
    }

    /**
     * The violations of the password policy by a new password of the user.
     *
     * @param array<string, mixed> $user
     * @return list<string>
     */
    public function violations(string $password, array $user, ServerRequestInterface $request): array
    {
        $contextData = new ContextData(loginMode: 'FE', currentPasswordHash: (string)$user['password']);
        $contextData->setData('currentUsername', (string)$user['username']);
        $contextData->setData('currentFirstname', (string)$user['first_name']);
        $contextData->setData('currentLastname', (string)$user['last_name']);
        $event = new EnrichPasswordValidationContextDataEvent($contextData, $user, PasswordRecoveryController::class);
        $this->eventDispatcher->dispatch($event);
        $contextData = $event->getContextData();

        return $this->withRequest($request, function () use ($password, $contextData): array {
            $validator = $this->passwordPolicyValidator();

            return $validator->isValidPassword($password, $contextData) ? [] : array_values(array_map(strval(...), $validator->getValidationErrors()));
        });
    }

    /**
     * Sets the password of the user of the hash, invalidates the hash and ends the user's sessions.
     *
     * @param array<string, mixed> $user
     */
    public function change(string $hash, string $password, array $user, ServerRequestInterface $request): void
    {
        $hashedPassword = $this->passwordHashFactory->getDefaultHashInstance('FE')->getHashedPassword($password)
            ?? throw new \RuntimeException('The new password could not be hashed.', 1797019502);
        $this->eventDispatcher->dispatch(new PasswordChangeEvent($user, $hashedPassword, $password, $request));
        $this->users->updatePasswordAndInvalidateHash($this->hmac($hash, PasswordRecoveryController::class), $hashedPassword);
        $this->sessionManager->invalidateAllSessionsByUserId($this->sessionManager->getSessionBackend('FE'), (int)$user['uid']);
    }

    /**
     * @param array<string, mixed> $user
     */
    private function send(array $user, string $hash, int $validUntil, LoginSettings $settings, ServerRequestInterface $request, Site $site, SiteLanguage $language): void
    {
        // Mail templates translate with the labels of their language files: the API loads no TypoScript.
        $typoScript = new FrontendTypoScript(new RootNode(), [], [], []);
        $typoScript->setSetupArray([]);
        $request = $request->withAttribute('frontend.typoscript', $typoScript);
        $url = $this->frontendBase->pageUrl($settings->passwordResetPage(), $site, $language, $request);
        $displayName = trim(implode(' ', array_filter([(string)$user['first_name'], (string)$user['middle_name'], (string)$user['last_name']])));
        $receiver = new Address((string)$user['email'], $displayName !== '' ? $displayName . ' (' . $user['username'] . ')' : (string)$user['username']);

        $email = $this->email($settings, $request)
            ->subject($this->languageServiceFactory->createFromSiteLanguage($language)->sL('LLL:EXT:felogin/Resources/Private/Language/locallang.xlf:password_recovery_mail_header'))
            ->from($this->sender($settings) ?? throw new \LogicException('The recovery mail has no sender.', 1797019501))
            ->to($receiver)
            ->assignMultiple([
                'receiverName' => $receiver->getName(),
                'userData' => $user,
                'url' => $url . (str_contains($url, '?') ? '&' : '?') . 'hash=' . rawurlencode($hash),
                'validUntil' => date($settings->string('felogin.dateFormat', 'Y-m-d H:i'), $validUntil),
            ])
            ->setTemplate($settings->string('felogin.email.templateName', 'PasswordRecovery'));
        $replyTo = (string)($GLOBALS['TYPO3_CONF_VARS']['MAIL']['defaultMailReplyToAddress'] ?? '');
        if ($replyTo !== '') {
            $email->addReplyTo(new Address($replyTo, (string)($GLOBALS['TYPO3_CONF_VARS']['MAIL']['defaultMailReplyToName'] ?? '')));
        }

        $event = new SendRecoveryEmailEvent($email, $user);
        $this->eventDispatcher->dispatch($event);
        // TYPO3 13 reads label overrides of the extension from the configuration of the global request.
        $this->withRequest($request, function () use ($event): bool {
            $this->mailer->send($event->getEmail());

            return true;
        });
    }

    /**
     * A plain-text email with the mail template paths of felogin, set up like
     * the felogin plugin of the TYPO3 version. The HTML template of felogin
     * formats with the parseFunc of the site's TypoScript, which the API
     * does not load.
     */
    private function email(LoginSettings $settings, ServerRequestInterface $request): FluidEmail
    {
        $paths = [];
        foreach (['template' => 'EXT:felogin/Resources/Private/Email/Templates/', 'layout' => '', 'partial' => ''] as $kind => $default) {
            $path = $settings->string('felogin.email.' . $kind . 'RootPath', $default);
            $paths[$kind] = $path !== '' ? [20 => $path] : [];
        }

        if ((new Typo3Version())->getMajorVersion() >= 14) {
            // @phpstan-ignore class.notFound, class.notFound (TYPO3 14 adds the mail template paths of the site)
            $email = GeneralUtility::makeInstance(TemplatedEmailFactory::class)->createWithOverrides($paths['template'], $paths['layout'], $paths['partial'], $request);

            return $email->format(FluidEmail::FORMAT_PLAIN);
        }

        $templatePaths = new TemplatePaths();
        $templatePaths->setTemplateRootPaths(array_replace($GLOBALS['TYPO3_CONF_VARS']['MAIL']['templateRootPaths'] ?? [], $paths['template']));
        $templatePaths->setLayoutRootPaths(array_replace($GLOBALS['TYPO3_CONF_VARS']['MAIL']['layoutRootPaths'] ?? [], $paths['layout']));
        $templatePaths->setPartialRootPaths(array_replace($GLOBALS['TYPO3_CONF_VARS']['MAIL']['partialRootPaths'] ?? [], $paths['partial']));
        $email = new FluidEmail($templatePaths);
        $email->setRequest($request);

        return $email->format(FluidEmail::FORMAT_PLAIN);
    }

    private function sender(LoginSettings $settings): ?Address
    {
        $address = $settings->string('felogin.emailFrom', '') ?: (string)($GLOBALS['TYPO3_CONF_VARS']['MAIL']['defaultMailFromAddress'] ?? '');
        $name = $settings->string('felogin.emailFromName', '') ?: (string)($GLOBALS['TYPO3_CONF_VARS']['MAIL']['defaultMailFromName'] ?? '');

        return $address !== '' && $name !== '' ? new Address($address, $name) : null;
    }

    private function passwordPolicyValidator(): PasswordPolicyValidator
    {
        $passwordPolicy = $GLOBALS['TYPO3_CONF_VARS']['FE']['passwordPolicy'] ?? 'default';

        return GeneralUtility::makeInstance(PasswordPolicyValidator::class, PasswordPolicyAction::UPDATE_USER_PASSWORD, \is_string($passwordPolicy) ? $passwordPolicy : '');
    }

    /**
     * @param non-empty-string $secret
     */
    private function hmac(string $value, string $secret): string
    {
        if ((new Typo3Version())->getMajorVersion() >= 14) {
            // @phpstan-ignore class.notFound, arguments.count (felogin of TYPO3 14 signs recovery hashes with SHA3-256)
            return $this->hashService->hmac($value, $secret, HashAlgo::SHA3_256);
        }

        return $this->hashService->hmac($value, $secret);
    }

    /**
     * Core's password validators translate their messages into the language
     * of the global frontend request, which the API does not set.
     *
     * @template T
     * @param \Closure(): T $callback
     * @return T
     */
    private function withRequest(ServerRequestInterface $request, \Closure $callback): mixed
    {
        $previous = $GLOBALS['TYPO3_REQUEST'] ?? null;
        $GLOBALS['TYPO3_REQUEST'] = $request;
        try {
            return $callback();
        } finally {
            $GLOBALS['TYPO3_REQUEST'] = $previous;
        }
    }
}
