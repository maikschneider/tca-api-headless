<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Form;

use TYPO3\CMS\Form\Domain\Finishers\ConfirmationFinisher;
use TYPO3\CMS\Form\Domain\Finishers\EmailFinisher;
use TYPO3\CMS\Form\Domain\Finishers\RedirectFinisher;
use TYPO3\CMS\Form\Domain\Finishers\SaveToDatabaseFinisher;

/**
 * What the API serves of EXT:form: forms of one or more pages with the listed
 * element types and a static list of the listed finishers. A form definition is
 * checked before anything is bound or run; anything else is unsupported.
 *
 * @internal
 */
final readonly class FormSupport
{
    public const ELEMENTS = ['Fieldset', 'GridRow', 'GridColumn', 'Text', 'Email', 'Textarea', 'SingleSelect', 'Honeypot'];

    /** The element types that carry a value. */
    public const FIELDS = ['Text', 'Email', 'Textarea', 'SingleSelect'];

    /**
     * The supported finishers with their implementation and how a run is
     * judged: whether a normal return leaves an effect (a database row, a
     * mail), whether its output is the confirmation message and whether it
     * navigates.
     *
     * @var array<string, array{implementation: class-string, effect: bool, message?: true, navigation?: true}>
     */
    private const FINISHERS = [
        'SaveToDatabase' => ['implementation' => SaveToDatabaseFinisher::class, 'effect' => true],
        'EmailToReceiver' => ['implementation' => EmailFinisher::class, 'effect' => true],
        'EmailToSender' => ['implementation' => EmailFinisher::class, 'effect' => true],
        'Confirmation' => ['implementation' => ConfirmationFinisher::class, 'effect' => false, 'message' => true],
        'Redirect' => ['implementation' => RedirectFinisher::class, 'effect' => false, 'navigation' => true],
    ];

    /**
     * @param array<string, array{implementation: class-string, effect: bool, message?: true, navigation?: true}> $additionalFinishers
     *        more finishers by identifier; for tests only
     */
    public function __construct(private array $additionalFinishers = [])
    {
    }

    /**
     * @param array<string, mixed> $definition the form definition with its overrides applied
     * @param array<string, mixed> $prototype the configuration of the form's prototype
     * @throws UnsupportedFormConfiguration
     */
    public function assertSupported(array $definition, array $prototype): void
    {
        if (($definition['invalid'] ?? false) === true) {
            throw new UnsupportedFormConfiguration('The form definition could not be loaded.', 1796050001);
        }
        $pages = $definition['renderables'] ?? [];
        if (!\is_array($pages) || $pages === [] || !array_is_list($pages)) {
            throw new UnsupportedFormConfiguration('A form needs a list of pages.', 1796050002);
        }
        foreach ($pages as $page) {
            $type = \is_array($page) ? ($page['type'] ?? null) : null;
            if ($type !== 'Page') {
                throw new UnsupportedFormConfiguration(sprintf('The page type "%s" is not supported.', \is_string($type) ? $type : '?'), 1796050012);
            }
            $this->assertElements($page['renderables'] ?? []);
        }
        // Values of all pages are one tree: a path must be unique across the pages.
        self::assertValuePaths(self::fields($pages));

        $finishersDefinition = (array)($prototype['finishersDefinition'] ?? []);
        foreach (self::finishers($definition, $prototype) as $finisher) {
            $identifier = (string)($finisher['identifier'] ?? '');
            $implementation = $finishersDefinition[$identifier]['implementationClassName'] ?? null;
            if ($implementation === null || $implementation !== ($this->finisher($identifier)['implementation'] ?? null)) {
                throw new UnsupportedFormConfiguration(sprintf('The finisher "%s" is not supported.', $identifier), 1796050003);
            }
        }
        // Such a variant replaces the observed finishers by unobserved ones while the form is bound,
        // also one the prototype gives every form.
        $variants = [...(array)($definition['variants'] ?? []), ...(array)($prototype['formElementsDefinition']['Form']['variants'] ?? [])];
        foreach ($variants as $variant) {
            if (\is_array($variant) && \array_key_exists('finishers', $variant)) {
                throw new UnsupportedFormConfiguration('Variants that replace the finishers are not supported.', 1796050004);
            }
        }
    }

    /**
     * The finishers a bound form runs, in their order: those the prototype
     * gives every form, then those of the definition.
     *
     * @param array<string, mixed> $definition
     * @param array<string, mixed> $prototype
     * @return list<array<string, mixed>>
     */
    public static function finishers(array $definition, array $prototype): array
    {
        return array_values([...(array)($prototype['formElementsDefinition']['Form']['finishers'] ?? []), ...(array)($definition['finishers'] ?? [])]);
    }

    /**
     * @return array{implementation: class-string, effect: bool, message?: true, navigation?: true}|null
     */
    public function finisher(string $identifier): ?array
    {
        return self::FINISHERS[$identifier] ?? $this->additionalFinishers[$identifier] ?? null;
    }

    /**
     * @param mixed $renderables
     * @throws UnsupportedFormConfiguration
     */
    private function assertElements(mixed $renderables): void
    {
        if (!\is_array($renderables)) {
            throw new UnsupportedFormConfiguration('The renderables of a container must be a list.', 1796050005);
        }
        foreach ($renderables as $renderable) {
            $type = $renderable['type'] ?? null;
            if (!\in_array($type, self::ELEMENTS, true)) {
                throw new UnsupportedFormConfiguration(sprintf('The element type "%s" is not supported.', \is_string($type) ? $type : '?'), 1796050006);
            }
            $this->assertElements($renderable['renderables'] ?? []);
        }
    }

    /**
     * The identifiers of the fields among the renderables, recursively.
     *
     * @param array<array-key, mixed> $renderables
     * @return list<string>
     */
    public static function fields(array $renderables): array
    {
        $fields = [];
        foreach ($renderables as $renderable) {
            if (!\is_array($renderable)) {
                continue;
            }
            if (\in_array($renderable['type'] ?? null, self::FIELDS, true)) {
                $fields[] = (string)($renderable['identifier'] ?? '');
            }
            $fields = [...$fields, ...self::fields((array)($renderable['renderables'] ?? []))];
        }

        return $fields;
    }

    /**
     * EXT:form reads the dots of an identifier as a path into nested values:
     * every field needs a path of its own that no other field's runs through.
     *
     * @param list<string> $identifiers
     * @throws UnsupportedFormConfiguration
     */
    private static function assertValuePaths(array $identifiers): void
    {
        $paths = [];
        foreach ($identifiers as $identifier) {
            $path = FormValues::path($identifier);
            // A first segment of two underscores is an argument of EXT:form itself, like __state.
            if (\in_array('', $path, true) || \count($path) > FormValues::MAX_DEPTH || str_starts_with($path[0], '__')
                // EXT:form reads quoted segments like CSV fields.
                || str_getcsv($identifier, '.', '"', '\\') !== $path
            ) {
                throw new UnsupportedFormConfiguration(sprintf('The identifier "%s" is no value path.', $identifier), 1796050007);
            }
            $paths[] = $identifier . '.';
        }
        sort($paths, SORT_STRING);
        foreach ($paths as $index => $path) {
            if (isset($paths[$index + 1]) && str_starts_with($paths[$index + 1], $path)) {
                throw new UnsupportedFormConfiguration(sprintf('The value paths of "%s" and "%s" overlap.', rtrim($path, '.'), rtrim($paths[$index + 1], '.')), 1796050011);
            }
        }
    }
}
