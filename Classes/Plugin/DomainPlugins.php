<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Plugin;

use MaikSchneider\TcaApi\Registry\ApiRegistry;
use MaikSchneider\TcaApiHeadless\Cache\CacheDependencies;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/**
 * The domain plugins by content type, checked: a plugin of a content type
 * tt_content doesn't have, an argument of an unknown type or a record of a
 * resource without show endpoint is rejected.
 *
 * @phpstan-type Argument array{type: string, values: list<string|int>|null, resource: string|null}
 * @phpstan-type Plugin array{namespace: string, arguments: array<string, Argument>}
 *
 * @internal
 */
final class DomainPlugins
{
    public const TYPES = ['string', 'integer', 'record'];

    /** @var array<string, Plugin>|null */
    private ?array $checked = null;

    /**
     * @param iterable<DomainPlugin> $plugins
     */
    public function __construct(
        #[AutowireIterator(DomainPlugin::TAG)]
        private readonly iterable $plugins,
        private readonly ApiRegistry $apiRegistry,
        private readonly CacheDependencies $cacheDependencies,
    ) {
    }

    /**
     * @return array<string, Plugin> by content type
     * @throws \InvalidArgumentException when a plugin is misconfigured
     */
    public function all(): array
    {
        return $this->checked ??= $this->check();
    }

    /**
     * The arguments the plugins allow among the route arguments of a page URL,
     * by content type; plugins without any are left out.
     *
     * @param array<array-key, mixed> $routeArguments
     * @return array<string, array<string, string|int|array{'@type': string, '@id': string, uid: int}>>
     */
    public function routeArguments(array $routeArguments, string $apiPrefix): array
    {
        $plugins = [];
        foreach ($this->all() as $contentType => $plugin) {
            $given = $routeArguments[$plugin['namespace']] ?? null;
            if (!\is_array($given)) {
                continue;
            }
            $arguments = [];
            foreach ($plugin['arguments'] as $name => $argument) {
                $value = $this->value($given[$name] ?? null, $argument, $apiPrefix);
                if ($value !== null) {
                    $arguments[$name] = $value;
                }
            }
            if ($arguments !== []) {
                $plugins[$contentType] = $arguments;
            }
        }

        return $plugins;
    }

    /**
     * @param Argument $argument
     * @return string|int|array{'@type': string, '@id': string, uid: int}|null null for a value the argument doesn't allow
     */
    private function value(mixed $value, array $argument, string $apiPrefix): string|int|array|null
    {
        if (\is_int($value)) {
            $value = (string)$value;
        }
        if (!\is_string($value)) {
            return null;
        }
        if ($argument['type'] === 'string') {
            return $argument['values'] === null || \in_array($value, $argument['values'], true) ? $value : null;
        }
        // Route arguments are strings; only the canonical form of an integer counts (no "+", leading zeros, blanks or overflow).
        if ((string)(int)$value !== $value) {
            return null;
        }
        $integer = (int)$value;
        if ($argument['type'] === 'integer') {
            return $argument['values'] === null || \in_array($integer, $argument['values'], true) ? $integer : null;
        }

        $resource = $this->apiRegistry->get((string)$argument['resource']);
        if ($resource === null || $integer <= 0) {
            return null;
        }

        return ['@type' => $resource->resourceType, '@id' => $apiPrefix . '/' . $resource->resourceName . '/' . $integer, 'uid' => $integer];
    }

    /**
     * Lets the response of a path depend on the records the plugins route to:
     * a route aspect resolves a path to a record by its alias and visibility,
     * which an edit, a new record or its start or end changes.
     */
    public function dependOnRecords(): void
    {
        $tables = [];
        foreach ($this->all() as $plugin) {
            foreach ($plugin['arguments'] as $argument) {
                $table = $argument['resource'] !== null ? $this->apiRegistry->get($argument['resource'])?->table : null;
                if ($table !== null) {
                    $tables[$table] = $table;
                }
            }
        }
        foreach ($tables as $table) {
            $this->cacheDependencies->addTag($table);
            $this->cacheDependencies->expireWithTable($table);
        }
    }

    /**
     * @return array<string, Plugin>
     */
    private function check(): array
    {
        $checked = [];
        $namespaces = [];
        foreach ($this->plugins as $plugin) {
            $fail = static fn (string $problem): \InvalidArgumentException => new \InvalidArgumentException(
                sprintf('Domain plugin %s: %s', $plugin::class, $problem),
                1797000001,
            );
            $contentType = $plugin->contentType();
            if (!isset($GLOBALS['TCA']['tt_content']['types'][$contentType])) {
                throw $fail(\in_array($contentType, self::listTypes(), true)
                    ? sprintf('"%s" is a plugin of the content type "list" (list_type), which TYPO3 14 removes. Register the plugin as a content type (CType) and migrate its content elements.', $contentType)
                    : sprintf('tt_content has no content type "%s".', $contentType));
            }
            if (isset($checked[$contentType])) {
                throw $fail(sprintf('content type "%s" is described by another plugin as well.', $contentType));
            }
            $namespace = $plugin->argumentNamespace();
            if (preg_match('/^[A-Za-z][A-Za-z0-9_]*$/', $namespace) !== 1) {
                throw $fail('the argument namespace must start with a letter and contain only letters, digits and underscores.');
            }
            if (isset($namespaces[$namespace])) {
                throw $fail(sprintf('the argument namespace "%s" is used by the plugin of content type "%s" as well.', $namespace, $namespaces[$namespace]));
            }
            $namespaces[$namespace] = $contentType;
            if ($plugin->arguments() === []) {
                throw $fail('it allows no argument.');
            }
            $arguments = [];
            foreach ($plugin->arguments() as $name => $argument) {
                $arguments[(string)$name] = $this->checkArgument($name, $argument, $fail);
            }
            $checked[$contentType] = ['namespace' => $namespace, 'arguments' => $arguments];
        }

        return $checked;
    }

    /**
     * @param array<string, mixed> $argument
     * @param \Closure(string): \InvalidArgumentException $fail
     * @return array{type: string, values: list<string|int>|null, resource: string|null}
     */
    private function checkArgument(int|string $name, array $argument, \Closure $fail): array
    {
        $failArgument = static fn (string $problem): \InvalidArgumentException => $fail(sprintf('argument "%s": %s', $name, $problem));
        if (!\is_string($name) || preg_match('/^[A-Za-z][A-Za-z0-9_]*$/', $name) !== 1) {
            throw $failArgument('the name must start with a letter and contain only letters, digits and underscores.');
        }
        $unknown = array_diff(array_keys($argument), ['type', 'values', 'resource']);
        if ($unknown !== []) {
            throw $failArgument(sprintf('unknown option(s) "%s".', implode('", "', $unknown)));
        }
        $type = $argument['type'] ?? null;
        if (!\in_array($type, self::TYPES, true)) {
            throw $failArgument(sprintf('type must be one of %s.', implode(', ', self::TYPES)));
        }
        $values = $argument['values'] ?? null;
        $valueType = $type === 'integer' ? 'is_int' : 'is_string';
        if ($values !== null && ($type === 'record' || !\is_array($values) || $values === [] || !array_is_list($values) || array_filter($values, static fn (mixed $value): bool => !$valueType($value)) !== [])) {
            throw $failArgument('values must be a non-empty list of strings for type string or of integers for type integer.');
        }
        $resource = $argument['resource'] ?? null;
        if ($type !== 'record' && $resource !== null) {
            throw $failArgument('only a record has a resource.');
        }
        if ($type === 'record' && (!\is_string($resource) || !($this->apiRegistry->get($resource)?->hasOperation('show') ?? false))) {
            throw $failArgument(sprintf('a record needs a TCA API resource with a show endpoint, "%s" is none.', \is_string($resource) ? $resource : ''));
        }

        return ['type' => $type, 'values' => $values, 'resource' => $resource];
    }

    /**
     * The plugins of the content type "list" of TYPO3 13.
     *
     * @return list<string>
     */
    private static function listTypes(): array
    {
        $items = $GLOBALS['TCA']['tt_content']['columns']['list_type']['config']['items'] ?? [];

        return array_values(array_map(static fn (array $item): string => (string)($item['value'] ?? ''), \is_array($items) ? $items : []));
    }
}
