<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\EventListener;

use MaikSchneider\TcaApi\Event\ModifyOpenApiDocumentEvent;
use MaikSchneider\TcaApi\OpenApi\OpenApiSchemaNames;
use MaikSchneider\TcaApiHeadless\OperationHandler\HeadlessPasswordHandler;
use MaikSchneider\TcaApiHeadless\OperationHandler\HeadlessSessionHandler;
use TYPO3\CMS\Core\Attribute\AsEventListener;

/**
 * Replaces the generic fe_users schemas of the login resources with what
 * their handlers answer: the session with its login token, the felogin form
 * fields of a login or logout, and the recovery and reset of a password.
 *
 * @internal
 */
#[AsEventListener('tca-api-headless/describe-login')]
final class DescribeLogin
{
    public const SESSION_ERRORS = ['unsupported_media_type', 'invalid_request', 'not_found'];

    public const PASSWORD_ERRORS = [
        'invalid_hash', 'invalid_json', 'invalid_request', 'origin_not_allowed', 'request_too_large',
        'unsupported_media_type', 'incomplete_configuration', 'not_found',
    ];

    public function __invoke(ModifyOpenApiDocumentEvent $event): void
    {
        $resources = $event->getResources();
        $document = $event->getDocument();
        $names = new OpenApiSchemaNames($resources);
        $prefix = $event->getContext()->prefix . '/';
        $operations = [
            HeadlessSessionHandler::RESOURCE => ['get', 'post'],
            HeadlessPasswordHandler::RECOVERY_RESOURCE => ['post'],
            HeadlessPasswordHandler::RESET_RESOURCE => ['get', 'post'],
        ];
        foreach ($operations as $resource => $methods) {
            $config = $resources[$resource] ?? null;
            if ($config === null) {
                continue;
            }
            foreach ($methods as $method) {
                if (!isset($document['paths'][$prefix . $resource][$method])) {
                    continue 2;
                }
            }
            $schemaPrefix = $names->of($config);
            foreach (['Read', 'Write', 'Collection'] as $generic) {
                unset($document['components']['schemas'][$schemaPrefix . $generic]);
            }
            $ref = static fn (string $name): array => ['$ref' => '#/components/schemas/' . $schemaPrefix . $name];
            foreach ($this->schemas($resource) as $name => $schema) {
                $document['components']['schemas'][$schemaPrefix . $name] = $schema;
            }
            foreach ($this->operations($resource, $ref) as $method => $operation) {
                $current = &$document['paths'][$prefix . $resource][$method];
                $headers = array_values(array_filter($current['parameters'] ?? [], static fn (array $parameter): bool => ($parameter['in'] ?? null) === 'header'));
                unset($current['parameters'], $current['requestBody']);
                $current = array_replace($current, $operation);
                $current['responses']['404'] = ['description' => 'The site turns tca_api_headless.enabled off', 'content' => ['application/json' => ['schema' => $ref('Error')]]];
                $current['parameters'] = [...($operation['parameters'] ?? []), ...$headers];
                if ($current['parameters'] === []) {
                    unset($current['parameters']);
                }
                unset($current);
            }
        }

        $event->setDocument($document);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function schemas(string $resource): array
    {
        $object = static fn (array $properties, ?array $required = null): array => [
            'type' => 'object',
            'properties' => $properties,
            'required' => $required ?? array_keys($properties),
            'additionalProperties' => false,
        ];
        $strings = ['type' => 'array', 'items' => ['type' => 'string']];

        if ($resource === HeadlessSessionHandler::RESOURCE) {
            $user = $object([
                'uid' => ['type' => 'integer'],
                'username' => ['type' => 'string'],
                'name' => ['type' => 'string'],
            ]);
            $session = [
                'authenticated' => ['type' => 'boolean'],
                'user' => ['oneOf' => [$user, ['type' => 'null']]],
                'loginToken' => [
                    'type' => ['string', 'null'],
                    'description' => 'Request token of the next login, sent as the form field __RequestToken; null while a user is logged in.',
                ],
            ];

            return [
                'Session' => $object($session),
                'LoginFailure' => $object($session + ['error' => ['const' => 'login_failed']]),
                'Login' => $object([
                    'logintype' => ['type' => 'string', 'enum' => ['login', 'logout']],
                    'user' => ['type' => 'string', 'description' => 'Username, for a login.'],
                    'pass' => ['type' => 'string', 'format' => 'password', 'description' => 'Password, for a login.'],
                    '__RequestToken' => ['type' => 'string', 'description' => 'The loginToken of the session, for a login.'],
                    'permalogin' => ['type' => 'string', 'enum' => ['0', '1'], 'description' => 'Whether the session outlasts the browser session, if the TYPO3 configuration lets visitors choose.'],
                ], ['logintype']),
                'Error' => $object(['error' => ['type' => 'string', 'enum' => self::SESSION_ERRORS]]),
            ];
        }

        $error = $object(['error' => ['type' => 'string', 'enum' => self::PASSWORD_ERRORS]]);
        if ($resource === HeadlessPasswordHandler::RECOVERY_RESOURCE) {
            return [
                'Request' => $object(['userIdentifier' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255, 'description' => 'Username or email address.']]),
                'Accepted' => $object(['status' => ['const' => 'accepted']]),
                'Error' => $error,
            ];
        }

        return [
            'Link' => $object(['requirements' => $strings + ['description' => 'Requirements of the password policy for the new password.']]),
            'Request' => $object([
                'hash' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255, 'description' => 'The parameter hash of the recovery link.'],
                'password' => ['type' => 'string', 'format' => 'password', 'minLength' => 1, 'maxLength' => 1024],
            ]),
            'Changed' => $object(['status' => ['const' => 'changed']]),
            'Rejected' => $object(['error' => ['const' => 'password_rejected'], 'violations' => $strings]),
            'Error' => $error,
        ];
    }

    /**
     * @param \Closure(string): array<string, string> $ref
     * @return array<string, array<string, mixed>>
     */
    private function operations(string $resource, \Closure $ref): array
    {
        $json = static fn (array $schema, string $description): array => ['description' => $description, 'content' => ['application/json' => ['schema' => $schema]]];
        $body = static fn (string $mediaType, string $schema): array => ['required' => true, 'content' => [$mediaType => ['schema' => $ref($schema)]]];

        if ($resource === HeadlessSessionHandler::RESOURCE) {
            return [
                'get' => [
                    'summary' => 'Read the frontend user session',
                    'description' => 'The logged-in user, or a login token for the felogin login form. Never cached.',
                    'responses' => ['200' => $json($ref('Session'), 'The session')],
                ],
                'post' => [
                    'summary' => 'Log in or out',
                    'description' => 'The fields of the felogin form. TYPO3 checks the credentials, the login token and the login rate limit before the API runs (a rate-limited login gets TYPO3\'s error response), and sets or removes the session cookie.',
                    'requestBody' => $body('application/x-www-form-urlencoded', 'Login'),
                    'responses' => [
                        '200' => $json($ref('Session'), 'The session after the login or logout'),
                        '400' => $json($ref('Error'), 'No logintype'),
                        '401' => $json($ref('LoginFailure'), 'The login failed: unknown user, wrong password or missing token'),
                        '403' => ['description' => 'Above the login rate limit, TYPO3 answers with its error page before the API runs', 'content' => ['text/html' => ['schema' => ['type' => 'string']]]],
                        '415' => $json($ref('Error'), 'The request is not form-encoded'),
                    ],
                ],
            ];
        }

        $errors = [
            '400' => $json($ref('Error'), 'Malformed request'),
            '403' => $json($ref('Error'), 'The origin is not allowed'),
            '413' => $json($ref('Error'), 'The request is too large'),
            '415' => $json($ref('Error'), 'The request is not JSON'),
        ];
        if ($resource === HeadlessPasswordHandler::RECOVERY_RESOURCE) {
            return [
                'post' => [
                    'summary' => 'Request a password recovery mail',
                    'description' => 'Sends the felogin recovery mail if the username or email address belongs to a user of the storage folder. The answer is the same either way.',
                    'requestBody' => $body('application/json', 'Request'),
                    'responses' => ['202' => $json($ref('Accepted'), 'Accepted')] + $errors + ['500' => $json($ref('Error'), 'Password recovery is not configured')],
                ],
            ];
        }

        return [
            'get' => [
                'summary' => 'Check a recovery link',
                'description' => 'Whether the hash of a recovery link is valid, with the requirements for the new password.',
                'parameters' => [['name' => 'hash', 'in' => 'query', 'required' => true, 'schema' => ['type' => 'string']]],
                'responses' => [
                    '200' => $json($ref('Link'), 'The link is valid'),
                    '400' => $json($ref('Error'), 'The link is invalid or expired'),
                ],
            ],
            'post' => [
                'summary' => 'Set the new password',
                'description' => 'Sets the password of the user of a valid recovery link, invalidates the link and ends the user\'s sessions.',
                'requestBody' => $body('application/json', 'Request'),
                'responses' => ['200' => $json($ref('Changed'), 'The password is set')]
                    + ['400' => $json($ref('Error'), 'Malformed request, or an invalid or expired link')]
                    + $errors
                    + ['422' => $json($ref('Rejected'), 'The password policy rejects the password')],
            ],
        ];
    }
}
