<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Form;

use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use TYPO3\CMS\Form\Domain\Finishers\ClosureFinisher;
use TYPO3\CMS\Form\Domain\Finishers\ConfirmationFinisher;
use TYPO3\CMS\Form\Domain\Finishers\DeleteUploadsFinisher;
use TYPO3\CMS\Form\Domain\Finishers\EmailFinisher;
use TYPO3\CMS\Form\Domain\Finishers\FinisherInterface;
use TYPO3\CMS\Form\Domain\Finishers\FlashMessageFinisher;
use TYPO3\CMS\Form\Domain\Finishers\RedirectFinisher;
use TYPO3\CMS\Form\Domain\Finishers\SaveToDatabaseFinisher;
use TYPO3\CMS\Form\Domain\Model\FormDefinition;
use TYPO3\CMS\Form\Domain\Model\FormElements\AbstractSection;
use TYPO3\CMS\Form\Domain\Model\FormElements\FormElementInterface;
use TYPO3\CMS\Form\Domain\Model\Renderable\RenderableInterface;

/**
 * What the API serves of EXT:form: forms of one or more pages, summary pages
 * among them, with the listed element types and those of element adapters,
 * the listed finishers and those of finisher adapters (also where a variant
 * replaces them) and variants that set what EXT:form allows. A form
 * definition is checked before anything is bound or run; anything else is
 * unsupported.
 *
 * @phpstan-type Finisher array{implementation: class-string, effect: bool, message?: true, navigation?: true, result?: true, adapter?: FormFinisherAdapter}
 *
 * @internal
 */
final class FormSupport
{
    public const ELEMENTS = ['Fieldset', 'GridRow', 'GridColumn', 'StaticText', 'ContentElement', 'Text', 'Email', 'Telephone', 'Url', 'Number', 'Date', 'DatePicker', 'Textarea', 'Password', 'AdvancedPassword', 'Checkbox', 'RadioButton', 'SingleSelect', 'CountrySelect', 'MultiCheckbox', 'MultiSelect', 'FileUpload', 'ImageUpload', 'Hidden', 'Honeypot'];

    /** The markup of the RTE preset form-label of EXT:form, which a Checkbox label is edited with. */
    public const LABEL_MARKUP = ['a', 'br', 'i', 'strong'];

    /** The markup of the RTE preset form-content, which the text of a StaticText is edited with. */
    public const CONTENT_MARKUP = [...self::LABEL_MARKUP, 'p', 'ul', 'ol', 'li'];

    /** The element types that carry a value. */
    public const FIELDS = ['Text', 'Email', 'Telephone', 'Url', 'Number', 'Date', 'DatePicker', 'Textarea', 'Password', 'AdvancedPassword', 'Checkbox', 'RadioButton', 'SingleSelect', 'CountrySelect', 'MultiCheckbox', 'MultiSelect', 'FileUpload', 'ImageUpload', 'Hidden'];

    /** The fields whose value is a list of files. */
    public const UPLOADS = ['FileUpload', 'ImageUpload'];

    /** The fields whose value no response carries. */
    public const SECRETS = ['Password', 'AdvancedPassword'];

    /** A SummaryPage shows the values of the other pages and has no elements of its own. */
    public const SUMMARY_PAGE = 'SummaryPage';

    /** The format of a Date value: an RFC 3339 full-date, like the native date input sends it. */
    public const DATE_FORMAT = 'Y-m-d';

    /** The fields whose value is a list of their options. */
    public const LISTS = ['MultiCheckbox', 'MultiSelect'];

    /** The fields of one choice that may offer a prompt for no choice. */
    public const SELECTS = ['SingleSelect', 'CountrySelect'];

    /** The fields that offer options to choose from. */
    public const OPTIONS = ['RadioButton', ...self::SELECTS, ...self::LISTS];

    /**
     * What a variant of the form may set: not another renderer. Finishers it
     * sets replace all others, those of the prototype too.
     */
    private const FORM_VARIANT_OPTIONS = ['label', 'renderingOptions', 'finishers', 'formEditor'];

    /** What a variant of a page or an element may set, like EXT:form allows it. */
    private const VARIANT_OPTIONS = ['label', 'defaultValue', 'properties', 'renderingOptions', 'validators', 'formEditor'];

    /**
     * The supported finishers with their implementation and how a run is
     * judged: whether a normal return leaves an effect (a database row, a
     * mail, whatever a closure does), whether its message is the confirmation
     * message, whether it navigates and whether it answers a result.
     *
     * @var array<string, array{implementation: class-string, effect: bool, message?: true, navigation?: true, result?: true}>
     */
    private const FINISHERS = [
        'SaveToDatabase' => ['implementation' => SaveToDatabaseFinisher::class, 'effect' => true],
        'EmailToReceiver' => ['implementation' => EmailFinisher::class, 'effect' => true],
        'EmailToSender' => ['implementation' => EmailFinisher::class, 'effect' => true],
        'Confirmation' => ['implementation' => ConfirmationFinisher::class, 'effect' => false, 'message' => true],
        'Redirect' => ['implementation' => RedirectFinisher::class, 'effect' => false, 'navigation' => true],
        'DeleteUploads' => ['implementation' => DeleteUploadsFinisher::class, 'effect' => true],
        // Its message is answered and never reaches the session.
        'FlashMessage' => ['implementation' => FlashMessageFinisher::class, 'effect' => false, 'result' => true],
        'Closure' => ['implementation' => ClosureFinisher::class, 'effect' => true],
    ];

    /** The types an element adapter must not take: those of EXT:form's own form and pages. */
    private const RESERVED = ['Form', 'Page', self::SUMMARY_PAGE];

    /** @var array<string, FormElementAdapter>|null */
    private ?array $checkedElementAdapters = null;

    /** @var array<string, Finisher>|null */
    private ?array $checkedFinisherAdapters = null;

    /**
     * @param iterable<FormElementAdapter> $elementAdapters
     * @param iterable<FormFinisherAdapter> $finisherAdapters
     */
    public function __construct(
        #[AutowireIterator(FormElementAdapter::TAG)]
        private readonly iterable $elementAdapters = [],
        #[AutowireIterator(FormFinisherAdapter::TAG)]
        private readonly iterable $finisherAdapters = [],
    ) {
    }

    /**
     * The element adapters by type.
     *
     * @return array<string, FormElementAdapter>
     * @throws \InvalidArgumentException when an adapter is misconfigured
     */
    public function elementAdapters(): array
    {
        if ($this->checkedElementAdapters !== null) {
            return $this->checkedElementAdapters;
        }
        $adapters = [];
        foreach ($this->elementAdapters as $adapter) {
            $type = $adapter->type();
            self::assertName($adapter, $type, [...self::ELEMENTS, ...self::RESERVED, ...array_keys($adapters)]);
            $adapters[$type] = $adapter;
        }

        return $this->checkedElementAdapters = $adapters;
    }

    public function elementAdapter(string $type): ?FormElementAdapter
    {
        return $this->elementAdapters()[$type] ?? null;
    }

    /**
     * The finisher adapters by identifier, as finishers are judged.
     *
     * @return array<string, Finisher>
     * @throws \InvalidArgumentException when an adapter is misconfigured
     */
    public function finisherAdapters(): array
    {
        if ($this->checkedFinisherAdapters !== null) {
            return $this->checkedFinisherAdapters;
        }
        $finishers = [];
        foreach ($this->finisherAdapters as $adapter) {
            $identifier = $adapter->identifier();
            self::assertName($adapter, $identifier, [...array_keys(self::FINISHERS), ...array_keys($finishers)]);
            $finishers[$identifier] = ['implementation' => $adapter->implementation(), 'effect' => $adapter->hasEffect(), 'adapter' => $adapter];
        }

        return $this->checkedFinisherAdapters = $finishers;
    }

    /**
     * @param list<string> $taken
     * @throws \InvalidArgumentException
     */
    private static function assertName(FormElementAdapter|FormFinisherAdapter $adapter, string $name, array $taken): void
    {
        // The name becomes part of schema names of the OpenAPI document.
        if (preg_match('/^[A-Za-z][A-Za-z0-9]*$/', $name) !== 1) {
            throw new \InvalidArgumentException(sprintf('Form adapter %s: "%s" is no name of letters and digits.', $adapter::class, $name), 1796050901);
        }
        if (\in_array($name, $taken, true)) {
            throw new \InvalidArgumentException(sprintf('Form adapter %s: "%s" is supported already.', $adapter::class, $name), 1796050902);
        }
    }

    /**
     * Whether the API serves elements of the type.
     */
    public function isElement(string $type): bool
    {
        return \in_array($type, self::ELEMENTS, true) || $this->elementAdapter($type) !== null;
    }

    /**
     * Whether elements of the type carry a value.
     */
    public function isField(string $type): bool
    {
        return \in_array($type, self::FIELDS, true) || $this->elementAdapter($type) !== null;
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
            if ($type !== 'Page' && $type !== self::SUMMARY_PAGE) {
                throw new UnsupportedFormConfiguration(sprintf('The page type "%s" is not supported.', \is_string($type) ? $type : '?'), 1796050012);
            }
            if ($type === self::SUMMARY_PAGE && ($page['renderables'] ?? []) !== []) {
                throw new UnsupportedFormConfiguration('A summary page has no elements.', 1796050020);
            }
            $this->assertElements($page['renderables'] ?? [], $prototype);
        }
        // Values of all pages are one tree: a path must be unique across the pages.
        // Values of AdvancedPassword, upload and adapted fields hold objects.
        $objects = array_column(array_filter(self::renderables($pages), fn (array $renderable): bool => \in_array($renderable['type'] ?? null, ['AdvancedPassword', ...self::UPLOADS], true) || $this->elementAdapter((string)($renderable['type'] ?? '')) !== null), 'identifier');
        self::assertValuePaths($this->fields($pages), $objects);

        $this->assertFinisherConfigurations(self::finishers($definition, $prototype), $prototype);
        $this->assertVariants($definition, $pages, $prototype);
    }

    /**
     * A ContentElement element or a Confirmation finisher must not show the
     * form itself: no contentElementUid of the definition, its variants and
     * the prototype (its element types, their variants, its finishers) is
     * one of the form content element.
     *
     * @param array<string, mixed> $definition
     * @param array<string, mixed> $prototype
     * @param list<int> $identities the uids of the form content element
     * @throws UnsupportedFormConfiguration
     */
    public static function assertNoSelfEmbedding(array $definition, array $prototype, array $identities): void
    {
        $configurations = [$definition, $prototype];
        while (($configuration = array_shift($configurations)) !== null) {
            foreach ($configuration as $key => $value) {
                if (\is_array($value)) {
                    $configurations[] = $value;
                } elseif ($key === 'contentElementUid' && \in_array(EmbeddedContent::uid($value), $identities, true)) {
                    throw new UnsupportedFormConfiguration('A form cannot show its own content element.', 1796050022);
                }
            }
        }
    }

    /**
     * @param mixed $finishers finisher configurations, as a definition or a variant lists them
     * @param array<string, mixed> $prototype
     * @throws UnsupportedFormConfiguration
     */
    private function assertFinisherConfigurations(mixed $finishers, array $prototype): void
    {
        if (!\is_array($finishers)) {
            throw new UnsupportedFormConfiguration('The finishers must be a list.', 1796050021);
        }
        foreach ($finishers as $finisher) {
            $identifier = \is_array($finisher) && \is_string($finisher['identifier'] ?? null) ? $finisher['identifier'] : '';
            $implementation = $prototype['finishersDefinition'][$identifier]['implementationClassName'] ?? null;
            if ($implementation === null || $implementation !== ($this->finisher($identifier)['implementation'] ?? null)) {
                throw new UnsupportedFormConfiguration(sprintf('The finisher "%s" is not supported.', $identifier), 1796050003);
            }
        }
    }

    /**
     * The form as built, after the hooks and events of building it: they can
     * add elements and finishers too.
     *
     * @throws UnsupportedFormConfiguration
     */
    public function assertBuilt(FormDefinition $form): void
    {
        foreach ($form->getPages() as $page) {
            if ($page->getType() !== 'Page' && $page->getType() !== self::SUMMARY_PAGE) {
                throw new UnsupportedFormConfiguration(sprintf('The page type "%s" is not supported.', $page->getType()), 1796050012);
            }
            if ($page->getType() === self::SUMMARY_PAGE && $page->getElements() !== []) {
                throw new UnsupportedFormConfiguration('A summary page has no elements.', 1796050020);
            }
            foreach ($page->getElementsRecursively() as $element) {
                if (!$this->isElement($element->getType())) {
                    throw new UnsupportedFormConfiguration(sprintf('The element type "%s" is not supported.', $element->getType()), 1796050006);
                }
                // A hook can add an element of a type the definition doesn't name.
                if ($this->elementAdapter($element->getType()) !== null && $element instanceof AbstractSection) {
                    throw new UnsupportedFormConfiguration(sprintf('The element type "%s" of an adapter is no field.', $element->getType()), 1796050025);
                }
            }
        }
        $this->assertFinishers($form->getFinishers());
    }

    /**
     * The finishers a form runs, as created: a variant can replace them, a
     * hook can add such a variant.
     *
     * @param list<FinisherInterface> $finishers
     * @throws UnsupportedFormConfiguration
     */
    public function assertFinishers(array $finishers): void
    {
        foreach ($finishers as $finisher) {
            $identifier = self::finisherIdentifier($finisher);
            $implementation = $this->finisher($identifier)['implementation'] ?? null;
            if ($implementation === null || !$finisher instanceof $implementation) {
                throw new UnsupportedFormConfiguration(sprintf('The finisher "%s" is not supported.', $identifier), 1796050003);
            }
        }
    }

    /**
     * The identifier a finisher was created with, as FormRuntime reads it.
     */
    public static function finisherIdentifier(FinisherInterface $finisher): string
    {
        return method_exists($finisher, 'getFinisherIdentifier') ? (string)$finisher->getFinisherIdentifier() : '';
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
     * @return Finisher|null
     */
    public function finisher(string $identifier): ?array
    {
        return self::FINISHERS[$identifier] ?? $this->finisherAdapters()[$identifier] ?? null;
    }

    /**
     * The supported finishers by identifier: EXT:form's, then those of adapters.
     *
     * @return array<string, Finisher>
     */
    public function supportedFinishers(): array
    {
        return self::FINISHERS + $this->finisherAdapters();
    }

    /**
     * @param mixed $renderables
     * @param array<string, mixed> $prototype
     * @throws UnsupportedFormConfiguration
     */
    private function assertElements(mixed $renderables, array $prototype): void
    {
        if (!\is_array($renderables)) {
            throw new UnsupportedFormConfiguration('The renderables of a container must be a list.', 1796050005);
        }
        foreach ($renderables as $renderable) {
            $type = $renderable['type'] ?? null;
            if (!\is_string($type) || !$this->isElement($type)) {
                throw new UnsupportedFormConfiguration(sprintf('The element type "%s" is not supported.', \is_string($type) ? $type : '?'), 1796050006);
            }
            // An adapter describes a field, never a section with elements of its own.
            $implementation = (string)($prototype['formElementsDefinition'][$type]['implementationClassName'] ?? '');
            if ($this->elementAdapter($type) !== null && (!is_a($implementation, FormElementInterface::class, true) || is_a($implementation, AbstractSection::class, true))) {
                throw new UnsupportedFormConfiguration(sprintf('The element type "%s" of an adapter is no field.', $type), 1796050025);
            }
            $this->assertElements($renderable['renderables'] ?? [], $prototype);
        }
    }

    /**
     * Variants are applied natively whenever their condition matches, also
     * while the finishers run; their options are checked here so that none
     * fails then. Those of the prototype count too: it gives them to the form
     * and to every page and element of a type.
     *
     * @param array<string, mixed> $definition
     * @param list<mixed> $pages
     * @param array<string, mixed> $prototype
     * @throws UnsupportedFormConfiguration
     */
    private function assertVariants(array $definition, array $pages, array $prototype): void
    {
        $types = (array)($prototype['formElementsDefinition'] ?? []);
        $validators = (array)($prototype['validatorsDefinition'] ?? []);
        $variants = [
            ...self::variantsOf($definition, self::FORM_VARIANT_OPTIONS),
            ...self::variantsOf((array)($types['Form'] ?? []), self::FORM_VARIANT_OPTIONS),
        ];
        $renderables = self::renderables($pages);
        foreach ($renderables as $renderable) {
            $variants = [...$variants, ...self::variantsOf($renderable, self::VARIANT_OPTIONS)];
        }
        foreach (array_unique(array_column($renderables, 'type')) as $type) {
            $variants = [...$variants, ...self::variantsOf((array)($types[$type] ?? []), self::VARIANT_OPTIONS)];
        }

        while (($entry = array_shift($variants)) !== null) {
            [$variant, $options] = $entry;
            if (!\is_array($variant) || !\is_string($variant['identifier'] ?? null) || $variant['identifier'] === '') {
                throw new UnsupportedFormConfiguration('A variant needs an identifier.', 1796050014);
            }
            if (\array_key_exists('finishers', $variant) && $options === self::FORM_VARIANT_OPTIONS) {
                $this->assertFinisherConfigurations($variant['finishers'], $prototype);
            }
            // Applied, a variant adds the variants it holds.
            $variants = [...$variants, ...self::variantsOf($variant, $options)];
            $unknown = array_diff(array_keys($variant), ['identifier', 'condition', 'variants', ...$options]);
            if ($unknown !== []) {
                throw new UnsupportedFormConfiguration(sprintf('The variant "%s" sets the unsupported option "%s".', $variant['identifier'], reset($unknown)), 1796050015);
            }
            foreach ((array)($variant['validators'] ?? []) as $validator) {
                $identifier = \is_array($validator) ? ($validator['identifier'] ?? null) : null;
                if (!\is_string($identifier) || !\is_array($validators[$identifier] ?? null)) {
                    throw new UnsupportedFormConfiguration(sprintf('The variant "%s" adds an unknown validator.', $variant['identifier']), 1796050016);
                }
            }
        }
    }

    /**
     * @param array<array-key, mixed> $renderable
     * @param list<string> $options
     * @return list<array{mixed, list<string>}> each variant with the options it may set
     */
    private static function variantsOf(array $renderable, array $options): array
    {
        $variants = $renderable['variants'] ?? [];
        if (!\is_array($variants)) {
            throw new UnsupportedFormConfiguration('The variants of a renderable must be a list.', 1796050017);
        }

        return array_map(static fn (mixed $variant): array => [$variant, $options], array_values($variants));
    }

    /**
     * Enabled, and so are its sections and its page.
     */
    public static function isActive(RenderableInterface $renderable): bool
    {
        for ($current = $renderable; $current instanceof RenderableInterface; $current = $current->getParentRenderable()) {
            if (!$current->isEnabled()) {
                return false;
            }
        }

        return true;
    }

    /**
     * The pages and every renderable on them.
     *
     * @param array<array-key, mixed> $renderables
     * @return list<array<array-key, mixed>>
     */
    private static function renderables(array $renderables): array
    {
        $all = [];
        foreach ($renderables as $renderable) {
            if (\is_array($renderable)) {
                $all = [...$all, $renderable, ...self::renderables((array)($renderable['renderables'] ?? []))];
            }
        }

        return $all;
    }

    /**
     * The identifiers of the fields among the renderables, recursively.
     *
     * @param array<array-key, mixed> $renderables
     * @return list<string>
     */
    private function fields(array $renderables): array
    {
        $fields = [];
        foreach ($renderables as $renderable) {
            if (!\is_array($renderable)) {
                continue;
            }
            if ($this->isField((string)($renderable['type'] ?? ''))) {
                $fields[] = (string)($renderable['identifier'] ?? '');
            }
            $fields = [...$fields, ...$this->fields((array)($renderable['renderables'] ?? []))];
        }

        return $fields;
    }

    /**
     * EXT:form reads the dots of an identifier as a path into nested values:
     * every field needs a path of its own that no other field's runs through.
     *
     * @param list<string> $identifiers
     * @param array<array-key, mixed> $objects the identifiers of fields whose value holds objects, one level deeper
     * @throws UnsupportedFormConfiguration
     */
    private static function assertValuePaths(array $identifiers, array $objects): void
    {
        $paths = [];
        foreach ($identifiers as $identifier) {
            $path = FormValues::path($identifier);
            $depth = \in_array($identifier, $objects, true) ? FormValues::MAX_DEPTH - 1 : FormValues::MAX_DEPTH;
            // A first segment of two underscores is an argument of EXT:form itself, like __state.
            if (\in_array('', $path, true) || \count($path) > $depth || str_starts_with($path[0], '__')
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
