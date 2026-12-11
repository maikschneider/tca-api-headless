<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\OperationHandler;

use MaikSchneider\TcaApi\Configuration\ApiDefinition;
use MaikSchneider\TcaApi\OperationHandler\OperationHandlerInterface;
use MaikSchneider\TcaApiHeadless\Login\LoginSettings;
use MaikSchneider\TcaApiHeadless\Login\PrivateJson;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Authentication\LoginType;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\SecurityAspect;
use TYPO3\CMS\Core\Security\RequestToken;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Frontend\Authentication\FrontendUserAuthentication;

/**
 * The frontend user session: GET reads it, the collection POST logs in or
 * out with the fields of the felogin form.
 *
 * Core's frontend user authentication handles the POST before the API does,
 * as for any frontend request: it checks the credentials, the request token
 * of the login, the storage folder it carries and the login rate limit, and
 * sets or removes the session cookie. This handler only reports the outcome.
 * An anonymous session carries a login token like the felogin form.
 *
 * @internal
 */
final readonly class HeadlessSessionHandler implements OperationHandlerInterface
{
    public const RESOURCE = 'headless_session';

    public function __construct(
        private Context $context,
        private PrivateJson $json,
    ) {
    }

    public function supports(ServerRequestInterface $request, string $operation, ApiDefinition $config): bool
    {
        return $config->resourceName === self::RESOURCE;
    }

    public function getPriority(): int
    {
        return 100;
    }

    public function handle(ServerRequestInterface $request, ApiDefinition $config): ResponseInterface
    {
        $site = $request->getAttribute('site');
        if (!$site instanceof Site || $site->getSettings()->get('tca_api_headless.enabled', true) !== true) {
            return $this->json->error(404, 'not_found');
        }
        if ($request->getAttribute('tca_api.operation') !== 'create') {
            return $this->session($request, $site);
        }

        if (strtolower(trim(explode(';', $request->getHeaderLine('Content-Type'))[0])) !== 'application/x-www-form-urlencoded') {
            return $this->json->error(415, 'unsupported_media_type');
        }
        $body = $request->getParsedBody();
        $type = LoginType::tryFrom(\is_array($body) && \is_string($body['logintype'] ?? null) ? $body['logintype'] : '');
        if ($type === null) {
            return $this->json->error(400, 'invalid_request');
        }
        if ($type === LoginType::LOGIN && !$this->context->getPropertyFromAspect('frontend.user', 'isLoggedIn')) {
            return $this->session($request, $site, 'login_failed');
        }

        return $this->session($request, $site);
    }

    private function session(ServerRequestInterface $request, Site $site, ?string $error = null): ResponseInterface
    {
        $frontendUser = $request->getAttribute('frontend.user');
        $user = $this->context->getPropertyFromAspect('frontend.user', 'isLoggedIn') && $frontendUser instanceof FrontendUserAuthentication
            ? $frontendUser->user
            : null;

        $body = [
            'authenticated' => \is_array($user),
            'user' => \is_array($user) ? [
                'uid' => (int)$user['uid'],
                'username' => (string)$user['username'],
                'name' => (string)($user['name'] ?? ''),
            ] : null,
            'loginToken' => \is_array($user) ? null : $this->loginToken($site),
        ];

        return $this->json->response($error === null ? 200 : 401, $error === null ? $body : $body + ['error' => $error]);
    }

    /**
     * The request token of the felogin form: a login with it may only find
     * users in the storage folder of the site.
     */
    private function loginToken(Site $site): string
    {
        $token = RequestToken::create('core/user-auth/fe')
            ->withMergedParams(['pid' => implode(',', (new LoginSettings($site))->storagePageIds())]);
        $signingProvider = SecurityAspect::provideIn($this->context)->getSigningSecretResolver()->findByType('nonce');
        if ($signingProvider === null) {
            throw new \RuntimeException('The nonce signing provider of request tokens is missing.', 1797019500);
        }

        return $token->toHashSignedJwt($signingProvider->provideSigningSecret());
    }
}
