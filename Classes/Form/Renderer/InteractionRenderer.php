<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Form\Renderer;

use MaikSchneider\TcaApiHeadless\Form\EmbeddedContent;
use MaikSchneider\TcaApiHeadless\Form\FieldShape;
use MaikSchneider\TcaApiHeadless\Form\FormRichText;
use MaikSchneider\TcaApiHeadless\Form\FormSupport;
use MaikSchneider\TcaApiHeadless\Form\FormValues;
use MaikSchneider\TcaApiHeadless\Form\Upload\FormUploads;
use MaikSchneider\TcaApiHeadless\Form\Upload\QuarantineUploadConverter;
use Psr\EventDispatcher\EventDispatcherInterface;
use TYPO3\CMS\Core\Country\CountryFilter;
use TYPO3\CMS\Core\Country\CountryProvider;
use TYPO3\CMS\Core\Information\Typo3Version;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Mvc\ExtbaseRequestParameters;
use TYPO3\CMS\Extbase\Property\PropertyMapper;
use TYPO3\CMS\Extbase\Reflection\ObjectAccess;
use TYPO3\CMS\Extbase\Utility\LocalizationUtility;
use TYPO3\CMS\Extbase\Validation\Validator\NumberRangeValidator;
use TYPO3\CMS\Extbase\Validation\Validator\StringLengthValidator;
use TYPO3\CMS\Form\Domain\Model\FormDefinition;
use TYPO3\CMS\Form\Domain\Model\FormElements\AbstractSection;
use TYPO3\CMS\Form\Domain\Model\FormElements\FileUpload;
use TYPO3\CMS\Form\Domain\Model\FormElements\FormElementInterface;
use TYPO3\CMS\Form\Domain\Model\FormElements\Page;
use TYPO3\CMS\Form\Domain\Model\FormElements\StringableFormElementInterface;
use TYPO3\CMS\Form\Domain\Model\Renderable\RenderableInterface;
use TYPO3\CMS\Form\Domain\Model\Renderable\RootRenderableInterface;
use TYPO3\CMS\Form\Domain\Renderer\RendererInterface;
use TYPO3\CMS\Form\Domain\Runtime\FormRuntime;
use TYPO3\CMS\Form\Event\BeforeRenderableIsRenderedEvent;
use TYPO3\CMS\Form\Service\TranslationService;
use TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer;

/**
 * Renders the current page of a form as the JSON the API serves, from within
 * the native FormRuntime::render(). Like the Fluid renderer and its
 * RenderRenderableViewHelper, it triggers the beforeRendering lifecycle of
 * the TYPO3 version for the form and every rendered renderable first.
 *
 * @internal
 */
final class InteractionRenderer implements RendererInterface
{
    private FormRuntime $formRuntime;

    private ?string $honeypot = null;

    /**
     * The rendered fields in their order.
     *
     * @var array<string, FormElementInterface>
     */
    private array $fields = [];

    /**
     * The contentElementUid of each rendered ContentElement element, read
     * together once the page is rendered.
     *
     * @var list<mixed>
     */
    private array $contentUids = [];

    public function __construct(
        private readonly EventDispatcherInterface $eventDispatcher,
        private readonly TranslationService $translationService,
        private readonly PropertyMapper $propertyMapper,
        private readonly FormRichText $formRichText,
        private readonly EmbeddedContent $embeddedContent,
        private readonly FormUploads $formUploads,
        private readonly FormSupport $formSupport,
    ) {
    }

    public function setFormRuntime(FormRuntime $formRuntime): void
    {
        $this->formRuntime = $formRuntime;
    }

    public function getFormRuntime(): FormRuntime
    {
        return $this->formRuntime;
    }

    public function render(): string
    {
        $form = $this->formRuntime->getFormDefinition();
        $page = $this->formRuntime->getCurrentPage();
        if ($page === null) {
            throw new \LogicException('A form past its last page has nothing to render.', 1796050101);
        }
        // Like the native renderer and its template: the definition, the runtime, then the page.
        $this->beforeRendering($form);
        $this->beforeRendering($this->formRuntime);
        $this->beforeRendering($page);
        $values = [];
        $this->contentUids = [];
        $elements = $this->elements($page, $values);
        $elements = $this->withContent($elements, $this->embeddedContent());
        [$fieldErrors, $formErrors] = $this->errors();

        return json_encode([
            'definition' => [
                'id' => $form->getRenderingOptions()['_originalIdentifier'] ?? $form->getIdentifier(),
                'label' => $this->text($this->formRuntime, 'label') ?? '',
                'step' => ['id' => $page->getIdentifier(), 'type' => $page->getType(), 'position' => $page->getIndex(), 'label' => $this->text($page, 'label') ?? ''],
                'elements' => $elements,
                'summary' => $page->getType() === FormSupport::SUMMARY_PAGE ? $this->summary($form) : null,
                'honeypot' => $this->honeypot,
            ],
            'values' => FormValues::tree($values),
            'fieldErrors' => $fieldErrors,
            'formErrors' => $formErrors,
            'actions' => $this->actions($page),
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * The buttons of the native navigation: back to the previous enabled
     * page, next to the following one, submit on the last.
     *
     * @return list<array{action: string, label: string}>
     */
    private function actions(Page $page): array
    {
        $actions = [];
        if ($this->formRuntime->getPreviousEnabledPage() !== null) {
            $actions[] = ['action' => 'back', 'label' => $this->text($page, 'previousButtonLabel') ?? ''];
        }
        $actions[] = $this->formRuntime->getNextEnabledPage() !== null
            ? ['action' => 'next', 'label' => $this->text($page, 'nextButtonLabel') ?? '']
            : ['action' => 'submit', 'label' => $this->text($this->formRuntime, 'submitButtonLabel') ?? ''];

        return $actions;
    }

    private function beforeRendering(RootRenderableInterface $renderable): void
    {
        if ((new Typo3Version())->getMajorVersion() >= 14) {
            // @phpstan-ignore class.notFound (the event of TYPO3 14 replaces the hook of TYPO3 13)
            $this->eventDispatcher->dispatch(new BeforeRenderableIsRenderedEvent($renderable, $this->formRuntime));
            return;
        }
        foreach ($GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['ext/form']['beforeRendering'] ?? [] as $className) {
            if (!\is_string($className) || !class_exists($className)) {
                throw new \UnexpectedValueException('A beforeRendering hook of EXT:form is no class.', 1796050102);
            }
            $hook = GeneralUtility::makeInstance($className);
            if (method_exists($hook, 'beforeRendering')) {
                $hook->beforeRendering($this->formRuntime, $renderable);
            }
        }
    }

    /**
     * @param array<string, mixed> $values collects the current values of the rendered fields
     * @return list<array<string, mixed>>
     */
    private function elements(AbstractSection $parent, array &$values): array
    {
        $elements = [];
        foreach ($parent->getElements() as $element) {
            $this->beforeRendering($element);
            if (!$element->isEnabled()) {
                continue;
            }
            if ($element->getType() === 'Honeypot') {
                $this->honeypot = $element->getIdentifier();
                continue;
            }
            $elements[] = $this->element($element, $values);
        }

        return $elements;
    }

    /**
     * @param array<string, mixed> $values
     * @return array<string, mixed>
     */
    private function element(RenderableInterface $element, array &$values): array
    {
        $data = [
            'id' => $element->getIdentifier(),
            'type' => $element->getType(),
            'label' => $this->label($element),
            'description' => $this->text($element, 'elementDescription'),
        ];
        if ($element instanceof AbstractSection) {
            return $data + ['children' => $this->elements($element, $values)];
        }
        if ($element->getType() === 'StaticText') {
            return $data + ['text' => $this->richText($element, 'text', FormSupport::CONTENT_MARKUP)];
        }
        if (!$element instanceof FormElementInterface) {
            return $data;
        }
        if ($element->getType() === 'ContentElement') {
            // The position of its uid, replaced by its content in withContent().
            $this->contentUids[] = $element->getProperties()['contentElementUid'] ?? null;

            return $data + ['content' => \count($this->contentUids) - 1];
        }

        $this->fields[$element->getIdentifier()] = $element;
        $data['required'] = $element->isRequired();
        $data['valuePath'] = FormValues::path($element->getIdentifier());
        $adapter = $this->formSupport->elementAdapter($element->getType());
        if ($adapter !== null) {
            $values[$element->getIdentifier()] = $adapter->value($this->formRuntime[$element->getIdentifier()]);

            return $data + $adapter->describe($element, $this->formRuntime);
        }
        if ($element instanceof FileUpload) {
            $values[$element->getIdentifier()] = $this->uploads($element);
            $allowedMimeTypes = $element->getProperties()['allowedMimeTypes'] ?? [];

            return $data + [
                'multiple' => FormUploads::isMultiple($element),
                'allowRemoval' => FormUploads::allowsRemoval($element),
                'allowedMimeTypes' => array_values(array_filter(\is_array($allowedMimeTypes) ? $allowedMimeTypes : [], static fn (mixed $type): bool => \is_string($type) && $type !== '')),
            ];
        }
        // A password is never answered, not even the one just sent.
        $values[$element->getIdentifier()] = \in_array($element->getType(), FormSupport::SECRETS, true)
            ? null
            : self::value($this->formRuntime[$element->getIdentifier()], \in_array($element->getType(), FormSupport::LISTS, true));
        if (\in_array($element->getType(), FormSupport::OPTIONS, true)) {
            if (\in_array($element->getType(), FormSupport::SELECTS, true)) {
                // Like the native templates: translated, but only if configured.
                $data['prompt'] = empty($element->getProperties()['prependOptionLabel']) ? null : $this->text($element, 'prependOptionLabel');
            }
            $options = $element->getType() === 'CountrySelect'
                ? self::countries($element->getProperties())
                : (array)$this->translationService->translateFormElementValue($element, ['options'], $this->formRuntime);
            $data['options'] = [];
            foreach ($options as $optionValue => $label) {
                $data['options'][] = ['value' => (string)$optionValue, 'label' => (string)$label];
            }

            return $data;
        }
        if ($element->getType() === 'Checkbox') {
            $value = $element->getProperties()['value'] ?? '';
            $data['value'] = \is_scalar($value) ? (string)$value : '';
            $data['richLabel'] = $this->richText($element, 'label', FormSupport::LABEL_MARKUP);

            return $data;
        }
        if ($element->getType() === 'Hidden') {
            return $data;
        }

        $attributes = $this->attributes($element);
        if ($element->getType() === 'Date') {
            $values[$element->getIdentifier()] = self::date($this->dateInput($element), FormSupport::DATE_FORMAT);
            // The limits of the native date input, as TYPO3 14 resolves relative ones before rendering.
            $data['minimum'] = self::date($attributes['min'] ?? null, FormSupport::DATE_FORMAT) ?: null;
            $data['maximum'] = self::date($attributes['max'] ?? null, FormSupport::DATE_FORMAT) ?: null;
            $data['step'] = self::attribute($attributes, 'step');

            return $data;
        }
        if ($element->getType() === 'DatePicker') {
            $dateFormat = $element->getProperties()['dateFormat'] ?? null;
            $dateFormat = \is_string($dateFormat) && $dateFormat !== '' ? $dateFormat : FormSupport::DATE_FORMAT;
            // The time selectors add hour and minute, in the format the element turns its value into a string with.
            $data['format'] = $dateFormat . (empty($element->getProperties()['displayTimeSelector']) ? '' : ' H:i');
            $values[$element->getIdentifier()] = self::date($this->datePickerDate($element), $data['format']);
            $data['placeholder'] = self::attribute($attributes, 'placeholder') ?? $dateFormat;

            return $data;
        }
        $data['placeholder'] = self::attribute($attributes, 'placeholder');
        if ($element->getType() === 'Number') {
            [$data['minimum'], $data['maximum']] = $this->numberRange($element);
            $data['step'] = self::attribute($attributes, 'step');

            return $data;
        }
        [$data['minLength'], $data['maxLength']] = $this->lengthLimits($element);
        if ($element->getType() === 'AdvancedPassword') {
            $data['confirmationLabel'] = $this->text($element, 'confirmationLabel');
        }

        return $data;
    }

    /**
     * The additional attributes of the native input, translated like the
     * native templates do: the whole array, keyed "properties.<attribute>".
     *
     * @return array<array-key, mixed>
     */
    private function attributes(FormElementInterface $element): array
    {
        $attributes = $this->translationService->translateFormElementValue($element, ['fluidAdditionalAttributes'], $this->formRuntime);

        return \is_array($attributes) ? $attributes : [];
    }

    /**
     * @param array<array-key, mixed> $attributes
     */
    private static function attribute(array $attributes, string $name): ?string
    {
        $value = $attributes[$name] ?? null;

        return \is_scalar($value) && (string)$value !== '' ? (string)$value : null;
    }

    /**
     * The value a native date input shows: what was sent for it, like every
     * text field of Fluid after a submission; else the value, which falls
     * back to the default for no date.
     */
    private function dateInput(FormElementInterface $element): mixed
    {
        return ObjectAccess::getPropertyPath($this->formRuntime->getRequest()->getArguments(), $element->getIdentifier())
            ?? $this->formRuntime[$element->getIdentifier()];
    }

    /**
     * The date a DatePicker shows, like its native view helper selects it:
     * the value, else the initial date.
     */
    private function datePickerDate(FormElementInterface $element): ?\DateTimeInterface
    {
        $value = $this->formRuntime[$element->getIdentifier()];
        if ($value instanceof \DateTimeInterface) {
            return $value;
        }
        if ($value !== null) {
            $date = $this->propertyMapper->convert($value, \DateTime::class);

            return $date instanceof \DateTime ? $date : null;
        }
        $initialDate = $element->getProperties()['initialDate'] ?? null;

        return \is_string($initialDate) ? new \DateTime($initialDate) : null;
    }

    /**
     * A date in the format, without converting its time zone: a date the
     * format reads back as it is, else no value.
     */
    private static function date(mixed $value, string $format): ?string
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format($format);
        }

        return \is_string($value) && ($value === '' || FieldShape::isDate($value, $format)) ? $value : null;
    }

    /**
     * The countries of a CountrySelect like its native template renders them
     * with <f:form.countrySelect>: filtered, by localized name in the locale
     * of the site language, the prioritized countries first.
     *
     * @param array<string, mixed> $properties
     * @return array<string, string> label by alpha-2 code
     */
    private static function countries(array $properties): array
    {
        $codes = static fn (string $property): array => array_values(array_map(strval(...), array_filter((array)($properties[$property] ?? []), \is_scalar(...))));
        $filter = (new CountryFilter())
            ->setOnlyCountries($codes('onlyCountries'))
            ->setExcludeCountries($codes('excludeCountries'));
        $countries = [];
        foreach (GeneralUtility::makeInstance(CountryProvider::class)->getFiltered($filter) as $code => $country) {
            $countries[(string)$code] = (string)LocalizationUtility::translate($country->getLocalizedNameLabel());
        }
        asort($countries, PHP_VERSION_ID >= 80600 ? SORT_STRING : SORT_LOCALE_STRING);

        $prioritized = [];
        foreach ($codes('prioritizedCountries') as $code) {
            if (isset($countries[$code])) {
                $prioritized[$code] = $countries[$code];
                unset($countries[$code]);
            }
        }

        return $prioritized + $countries;
    }

    /**
     * The value of a field as JSON: a string, a list of strings for a field
     * of several choices (the empty string the native inputs send for no
     * choice is the empty list), or null for no value.
     *
     * @return string|list<string>|null
     */
    private static function value(mixed $value, bool $list): string|array|null
    {
        if (!$list) {
            return \is_scalar($value) ? (string)$value : null;
        }
        if (\is_array($value)) {
            return array_values(array_map(static fn (mixed $item): string => \is_scalar($item) ? (string)$item : '', $value));
        }

        return match (true) {
            $value === null => null,
            $value === '' => [],
            default => \is_scalar($value) ? [(string)$value] : null,
        };
    }

    /**
     * The tightest range of the element's NumberRange validators, with their
     * defaults: a validator without a minimum allows nothing below 0.
     *
     * @return array{int|float|null, int|float|null}
     */
    private function numberRange(FormElementInterface $element): array
    {
        $minimum = null;
        $maximum = null;
        foreach ($element->getValidators() as $validator) {
            if (!$validator instanceof NumberRangeValidator) {
                continue;
            }
            $options = $validator->getOptions();
            if (!is_numeric($options['minimum'] ?? null) || !is_numeric($options['maximum'] ?? null)) {
                continue;
            }
            // The validator swaps a minimum above the maximum.
            [$low, $high] = [min(+$options['minimum'], +$options['maximum']), max(+$options['minimum'], +$options['maximum'])];
            $minimum = $minimum === null ? $low : max($minimum, $low);
            $maximum = $maximum === null ? $high : min($maximum, $high);
        }

        return [$minimum, $maximum === PHP_INT_MAX ? null : $maximum];
    }

    /**
     * The tightest limits of the element's StringLength validators.
     *
     * @return array{?int, ?int}
     */
    private function lengthLimits(FormElementInterface $element): array
    {
        $minimum = null;
        $maximum = null;
        foreach ($element->getValidators() as $validator) {
            if (!$validator instanceof StringLengthValidator) {
                continue;
            }
            $options = $validator->getOptions();
            if ((int)($options['minimum'] ?? 0) > 0) {
                $minimum = max($minimum ?? 0, (int)$options['minimum']);
            }
            if (isset($options['maximum']) && (int)$options['maximum'] > 0) {
                $maximum = min($maximum ?? PHP_INT_MAX, (int)$options['maximum']);
            }
        }

        return [$minimum, $maximum === PHP_INT_MAX ? null : $maximum];
    }

    /**
     * The files of an upload field, each by its upload id. The quarantine
     * converter of the field knows the seed of the interaction.
     *
     * @return list<array{id: string, name: string, size: int, mediaType: string}>
     */
    private function uploads(FileUpload $field): array
    {
        $converter = $this->formRuntime->getFormDefinition()->getProcessingRule($field->getIdentifier())->getPropertyMappingConfiguration()->getTypeConverter();
        if (!$converter instanceof QuarantineUploadConverter || $converter->getUploads() === null) {
            throw new \LogicException('An upload field of the API stores its files in the quarantine.', 1796050104);
        }

        return $this->formUploads->value($this->formRuntime[$field->getIdentifier()], $converter->getUploads()->seed);
    }

    /**
     * The errors of the fields at their value paths, those a validator adds
     * to a property of a field's value below it, and those of no field.
     *
     * @return array{list<array{path: list<string>, code: string, message: string}>, list<array{code: string, message: string}>}
     */
    private function errors(): array
    {
        $parameters = $this->formRuntime->getRequest()->getAttribute('extbase');
        if (!$parameters instanceof ExtbaseRequestParameters) {
            return [[], []];
        }
        $prefix = $this->formRuntime->getIdentifier() . '.';
        $flattened = $parameters->getOriginalRequestMappingResults()->getFlattenedErrors();
        $fieldErrors = [];
        foreach ($this->fields as $identifier => $element) {
            $field = $prefix . $identifier;
            foreach ($flattened as $property => $errors) {
                $property = (string)$property;
                if ($property !== $field && !str_starts_with($property, $field . '.')) {
                    continue;
                }
                // Value paths never overlap: a property below a field's path is part of its value.
                $path = FormValues::path(substr($property, \strlen($prefix)));
                foreach ($errors as $error) {
                    $message = $error->render();
                    if ($error->getCode() !== 0) {
                        $message = $this->translationService->translateFormElementError($element, $error->getCode(), $error->getArguments(), $message, $this->formRuntime);
                    }
                    $fieldErrors[] = ['path' => $path, 'code' => (string)$error->getCode(), 'message' => $message];
                }
                unset($flattened[$property]);
            }
        }
        $formErrors = [];
        foreach ($flattened as $errors) {
            foreach ($errors as $error) {
                $formErrors[] = ['code' => (string)$error->getCode(), 'message' => $error->render()];
            }
        }

        return [$fieldErrors, $formErrors];
    }

    /**
     * The values of the active fields of all pages, like the native summary
     * page lists them: in their order, a Fieldset by its label before its
     * fields, the value as it is displayed. The prototype's variants hide
     * Hidden fields on a SummaryPage; secrets are never listed.
     *
     * @return list<array<string, mixed>>
     */
    private function summary(FormDefinition $form): array
    {
        $entries = [];
        foreach ($form->getRenderablesRecursively() as $element) {
            if (!$element instanceof FormElementInterface || !FormSupport::isActive($element)) {
                continue;
            }
            $entry = ['id' => $element->getIdentifier(), 'type' => $element->getType(), 'label' => $this->label($element), 'section' => self::section($element)];
            if ($element->getRenderingOptions()['_isSection'] ?? false) {
                $entries[] = ['kind' => 'section'] + $entry;
            } elseif ($this->formSupport->isField($element->getType()) && !\in_array($element->getType(), FormSupport::SECRETS, true)) {
                $entries[] = ['kind' => 'field'] + $entry + ['valuePath' => FormValues::path($element->getIdentifier()), 'value' => $this->displayValue($element)];
            }
        }

        return $entries;
    }

    /**
     * The identifier of the Fieldset an element is part of; null outside any.
     */
    private static function section(RenderableInterface $element): ?string
    {
        for ($parent = $element->getParentRenderable(); $parent instanceof RenderableInterface; $parent = $parent->getParentRenderable()) {
            if ($parent->getRenderingOptions()['_isSection'] ?? false) {
                return $parent->getIdentifier();
            }
        }

        return null;
    }

    /**
     * The value of a field as the native summary page displays it: an option
     * or a country by its label, a date in its display format, a file by its
     * name; that of an element adapter's field as the element turns it into
     * a string, if it can. A string, a list of strings for a field of several
     * choices or files, or null for no value.
     *
     * @return string|list<string>|null
     */
    private function displayValue(FormElementInterface $element): string|array|null
    {
        $value = $this->formRuntime[$element->getIdentifier()];
        $options = $element->getProperties()['options'] ?? null;
        $country = $element->getType() === 'CountrySelect' && \is_string($value) && $value !== ''
            ? GeneralUtility::makeInstance(CountryProvider::class)->getByIsoCode($value)
            : null;
        if ($this->formSupport->elementAdapter($element->getType()) !== null) {
            $value = $element instanceof StringableFormElementInterface && $value !== null ? $element->valueToString($value) : $value;
        } elseif ($element instanceof FileUpload) {
            $names = array_map(static fn (File $file): string => $file->getName(), FormUploads::files($value));
            $value = FormUploads::isMultiple($element) ? $names : ($names[0] ?? null);
        } elseif ($country !== null) {
            $value = (string)LocalizationUtility::translate($country->getLocalizedNameLabel());
        } elseif (\is_array($options)) {
            $labels = (array)$this->translationService->translateFormElementValue($element, ['options'], $this->formRuntime);
            $label = static fn (mixed $item): mixed => \is_int($item) || \is_string($item) ? $labels[$item] ?? $item : $item;
            $value = \is_array($value) ? array_map($label, $value) : $label($value);
        } elseif ($value instanceof \DateTimeInterface) {
            $value = $element instanceof StringableFormElementInterface ? $element->valueToString($value) : $value->format(\DateTimeInterface::W3C);
        }

        if (\is_array($value)) {
            $value = array_values(array_map(static fn (mixed $item): string => \is_scalar($item) ? (string)$item : '', $value));

            return $value === [] ? null : $value;
        }

        return \is_scalar($value) && (string)$value !== '' ? (string)$value : null;
    }

    /**
     * The label as plain text: TYPO3 14 renders that of a Checkbox as rich
     * text, its markup is not part of the label.
     */
    private function label(RenderableInterface $element): string
    {
        $label = $this->text($element, 'label') ?? '';
        if ($element->getType() === 'Checkbox' && (new Typo3Version())->getMajorVersion() >= 14) {
            return trim(html_entity_decode(strip_tags($label), ENT_QUOTES | ENT_HTML5));
        }

        return $label;
    }

    /**
     * A text TYPO3 14 edits and renders as rich text, as Portable Text of
     * the markup of its RTE preset, links resolved like those of rich text
     * columns. TYPO3 13 renders it as plain text, that of a StaticText with
     * its line breaks.
     *
     * @param list<string> $tags
     * @return list<array<string, mixed>>
     */
    private function richText(RenderableInterface $element, string $property, array $tags): array
    {
        $html = FormRichText::html($this->text($element, $property) ?? '', $element->getType() === 'StaticText');

        return $this->formRichText->portableText($html, $tags, $this->formRuntime->getRequest());
    }

    /**
     * The content elements the rendered ContentElement elements show,
     * composed like page content in one read; null for each the visitor may
     * not see.
     *
     * @return list<array<string, mixed>|null>
     */
    private function embeddedContent(): array
    {
        if ($this->contentUids === []) {
            return [];
        }
        $request = $this->formRuntime->getRequest();
        $contentObject = $request->getAttribute('currentContentObject');
        if (!$contentObject instanceof ContentObjectRenderer) {
            throw new \LogicException('The form request has no content object of the form.', 1796050103);
        }

        return $this->embeddedContent->read($this->contentUids, $contentObject->data, $request);
    }

    /**
     * The elements with the content of each ContentElement element in place
     * of its position.
     *
     * @param list<array<string, mixed>> $elements
     * @param list<array<string, mixed>|null> $contents
     * @return list<array<string, mixed>>
     */
    private function withContent(array $elements, array $contents): array
    {
        foreach ($elements as $index => $element) {
            if (isset($element['children'])) {
                $elements[$index]['children'] = $this->withContent($element['children'], $contents);
            } elseif ($element['type'] === 'ContentElement' && \is_int($element['content'] ?? null)) {
                $elements[$index]['content'] = $contents[$element['content']];
            }
        }

        return $elements;
    }

    private function text(RootRenderableInterface $renderable, string ...$propertyParts): ?string
    {
        $text = $this->translationService->translateFormElementValue($renderable, $propertyParts, $this->formRuntime);

        return \is_string($text) && $text !== '' ? $text : null;
    }
}
