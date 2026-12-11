<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\OperationHandler;

use MaikSchneider\TcaApi\Configuration\ApiDefinition;
use MaikSchneider\TcaApi\OperationHandler\OperationHandlerInterface;
use MaikSchneider\TcaApiHeadless\Login\LoginSettings;
use MaikSchneider\TcaApiHeadless\Login\PasswordRecovery;
use MaikSchneider\TcaApiHeadless\Login\PrivateJson;
use MaikSchneider\TcaApiHeadless\Routing\RequestOrigin;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;

/**
 * Password recovery of felogin: the recovery resource sends the mail with the
 * recovery link, the reset resource checks a link (GET with its hash) and
 * sets the new password (POST). Nothing tells whether an account exists.
 *
 * Requests that change something are JSON and come from the site's own
 * origin or its frontend base.
 *
 * @internal
 */
final readonly class HeadlessPasswordHandler implements OperationHandlerInterface
{
    public const RECOVERY_RESOURCE = 'headless_password_recovery';

    public const RESET_RESOURCE = 'headless_password_reset';

    /** Bytes a request may have at most. */
    private const MAX_BODY_SIZE = 4096;

    public function __construct(
        private PasswordRecovery $passwordRecovery,
        private RequestOrigin $requestOrigin,
        private PrivateJson $json,
        private LoggerInterface $logger,
    ) {
    }

    public function supports(ServerRequestInterface $request, string $operation, ApiDefinition $config): bool
    {
        return \in_array($config->resourceName, [self::RECOVERY_RESOURCE, self::RESET_RESOURCE], true);
    }

    public function getPriority(): int
    {
        return 100;
    }

    public function handle(ServerRequestInterface $request, ApiDefinition $config): ResponseInterface
    {
        $site = $request->getAttribute('site');
        $language = $request->getAttribute('language');
        if (!$site instanceof Site || !$language instanceof SiteLanguage || $site->getSettings()->get('tca_api_headless.enabled', true) !== true) {
            return $this->json->error(404, 'not_found');
        }

        if ($request->getAttribute('tca_api.operation') !== 'create') {
            $hash = $request->getQueryParams()['hash'] ?? null;

            return \is_string($hash) && $this->passwordRecovery->user($hash) !== null
                ? $this->json->response(200, ['requirements' => $this->passwordRecovery->requirements($request)])
                : $this->json->error(400, 'invalid_hash');
        }

        if (strtolower(trim(explode(';', $request->getHeaderLine('Content-Type'))[0])) !== 'application/json') {
            return $this->json->error(415, 'unsupported_media_type');
        }
        if (!$this->requestOrigin->isAllowed($request, $site)) {
            return $this->json->error(403, 'origin_not_allowed');
        }
        $json = (string)$request->getBody();
        if (\strlen($json) > self::MAX_BODY_SIZE) {
            return $this->json->error(413, 'request_too_large');
        }
        try {
            $body = json_decode($json, true, 4, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return $this->json->error(400, 'invalid_json');
        }

        return $config->resourceName === self::RECOVERY_RESOURCE
            ? $this->recover($body, $request, $site, $language)
            : $this->reset($body, $request);
    }

    private function recover(mixed $body, ServerRequestInterface $request, Site $site, SiteLanguage $language): ResponseInterface
    {
        if (!\is_array($body) || array_keys($body) !== ['userIdentifier'] || !self::isText($body['userIdentifier'], 255)) {
            return $this->json->error(400, 'invalid_request');
        }
        $problem = $this->passwordRecovery->configurationProblem(new LoginSettings($site));
        if ($problem !== null) {
            $this->logger->error('Password recovery is not configured: {problem}', ['problem' => $problem]);

            return $this->json->error(500, 'incomplete_configuration');
        }

        $this->passwordRecovery->request($body['userIdentifier'], $request, $site, $language);

        return $this->json->response(202, ['status' => 'accepted']);
    }

    private function reset(mixed $body, ServerRequestInterface $request): ResponseInterface
    {
        if (!\is_array($body)
            || array_diff(array_keys($body), ['hash', 'password']) !== []
            || \count($body) !== 2
            || !self::isText($body['hash'] ?? null, 255)
            || !self::isText($body['password'] ?? null, 1024)
        ) {
            return $this->json->error(400, 'invalid_request');
        }
        $user = $this->passwordRecovery->user($body['hash']);
        if ($user === null) {
            return $this->json->error(400, 'invalid_hash');
        }
        $violations = $this->passwordRecovery->violations($body['password'], $user, $request);
        if ($violations !== []) {
            return $this->json->response(422, ['error' => 'password_rejected', 'violations' => $violations]);
        }

        $this->passwordRecovery->change($body['hash'], $body['password'], $user, $request);

        return $this->json->response(200, ['status' => 'changed']);
    }

    /**
     * @phpstan-assert-if-true non-empty-string $value
     */
    private static function isText(mixed $value, int $maxLength): bool
    {
        return \is_string($value) && $value !== '' && mb_strlen($value) <= $maxLength;
    }
}
