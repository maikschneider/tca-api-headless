<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\EventListener;

use MaikSchneider\TcaApi\Dispatcher\RequestDispatcher;
use MaikSchneider\TcaApi\Event\ModifyOpenApiDocumentEvent;
use MaikSchneider\TcaApi\OpenApi\OpenApiSchemaNames;
use MaikSchneider\TcaApiHeadless\Composition\PageContentReader;
use MaikSchneider\TcaApiHeadless\Form\FormSupport;
use MaikSchneider\TcaApiHeadless\Form\FormValues;
use MaikSchneider\TcaApiHeadless\OperationHandler\HeadlessFormHandler;
use TYPO3\CMS\Core\Attribute\AsEventListener;

/**
 * Replaces the generic record schemas of the forms resource with the
 * interaction protocol: closed unions of the elements and of the responses,
 * each with a constant type or status.
 *
 * @internal
 */
#[AsEventListener('tca-api-headless/describe-forms')]
final readonly class DescribeForms
{
    public const ERROR_CODES = [
        'invalid_json', 'invalid_request', 'invalid_state', 'unknown_values', 'invalid_values', 'origin_not_allowed', 'form_not_found', 'action_not_allowed',
        'request_id_conflict', 'revision_conflict', 'interaction_terminal', 'definition_changed', 'interaction_expired',
        'request_too_large', 'upload_too_large', 'too_many_uploads', 'unsupported_media_type', 'too_many_attempts', 'unsupported_form_configuration', 'page_not_found',
    ];

    public const FAILURE_CODES = ['finisher_exception', 'finisher_error', 'navigation_rejected', 'internal_error', 'processing_orphaned'];

    private const CONTAINERS = ['Fieldset', 'GridRow', 'GridColumn'];

    public function __construct(private FormSupport $formSupport)
    {
    }

    public function __invoke(ModifyOpenApiDocumentEvent $event): void
    {
        $resources = $event->getResources();
        $forms = $resources[HeadlessFormHandler::RESOURCE] ?? null;
        $content = $resources[PageContentReader::RESOURCE] ?? null;
        $document = $event->getDocument();
        $showPath = $event->getContext()->prefix . '/' . HeadlessFormHandler::RESOURCE . '/{uid}';
        $createPath = $event->getContext()->prefix . '/' . HeadlessFormHandler::RESOURCE;
        if ($forms === null || $content === null || !isset($document['paths'][$showPath]['get'], $document['paths'][$createPath]['post'])) {
            return;
        }
        $schemaNames = new OpenApiSchemaNames($resources);
        $prefix = $schemaNames->of($forms);
        $ref = static fn (string $name): array => ['$ref' => '#/components/schemas/' . $prefix . $name];
        $schemas = $this->schemas($ref, DescribeRegions::contentItem($document['components']['schemas'], $content, $schemaNames, $event->getContext()->settings));
        foreach (['Read', 'Write', 'Collection'] as $generic) {
            unset($document['components']['schemas'][$prefix . $generic]);
        }
        foreach ($schemas as $name => $schema) {
            $document['components']['schemas'][$prefix . $name] = $schema;
        }
        $document['components']['schemas'] += DescribeBodytext::portableTextSchemas();

        $json = static fn (array $schema, string $description): array => ['description' => $description, 'content' => ['application/json' => ['schema' => $schema]]];
        $show = &$document['paths'][$showPath]['get'];
        // Only the preview header of TCA API applies, and the page a preview shows.
        $show['parameters'] = [
            ...array_values(array_filter((array)($show['parameters'] ?? []), static fn (mixed $parameter): bool => \is_array($parameter) && ($parameter['name'] ?? null) === RequestDispatcher::PREVIEW_HEADER)),
            [
                'name' => 'page',
                'in' => 'query',
                'required' => false,
                'schema' => ['type' => 'integer', 'minimum' => 0, 'default' => 0],
                'description' => 'Preview only: the index of the page to show (step.position), 0 for the first. A live request ignores it.',
            ],
        ];
        $show['summary'] = 'Begin an interaction with a form, or preview a page of it';
        $show['description'] = 'Every call begins a new interaction with the form content element: its first page, values and handle. A preview (header ' . RequestDispatcher::PREVIEW_HEADER . ') begins none: it shows any page of the form as the form editor previews it, with its default values, and cannot be submitted.';
        $show['responses']['200'] = $json(['oneOf' => [$ref('Interaction'), $ref('Preview')]], 'The new interaction, or in a preview the page');
        $show['responses']['400'] = $json($ref('Error'), 'A preview of a page that is no index');
        $show['responses']['404']['description'] = 'The form is not available, or in a preview the form has no page of this index (page_not_found)';
        $show['responses']['404']['content']['application/json'] = ['schema' => $ref('Error')];
        $show['responses']['501'] = $json($ref('Error'), 'The form uses page types, elements or finishers the API does not support');
        unset($show);

        $create = &$document['paths'][$createPath]['post'];
        $create['summary'] = 'Submit or resume an interaction';
        $create['description'] = 'Sends the values of the current page with one of the actions it offers (next, back, submit), or reads the current state of an interaction after a lost response. A retry with the same requestId gets the stored result; nothing runs twice. There is no exactly-once guarantee for effects outside TYPO3. Files of upload fields go as multipart/form-data: the JSON as part "payload", each file as a part of its own that the values name.';
        $create['requestBody'] = ['required' => true, 'content' => [
            'application/json' => ['schema' => ['oneOf' => [$ref('Submission'), $ref('Resume')]]],
            'multipart/form-data' => [
                'schema' => [
                    'type' => 'object',
                    'properties' => ['payload' => ['type' => 'string', 'description' => 'The Submission as JSON.']],
                    'required' => ['payload'],
                    'additionalProperties' => ['type' => 'string', 'format' => 'binary', 'description' => 'A file, by the part name a value {"part": …} names.'],
                ],
                'encoding' => ['payload' => ['contentType' => 'application/json']],
            ],
        ]];
        $error = static fn (string $description): array => $json($ref('Error'), $description);
        $create['responses'] = [
            '200' => $json(['oneOf' => [$ref('Completed'), $ref('Interaction')]], 'The finishers ran, or the page a next or back action leads to as the next revision (also when resumed)'),
            '202' => [
                'description' => 'Another request is processing the interaction',
                'headers' => ['Retry-After' => ['description' => 'Seconds to wait before resuming', 'schema' => ['type' => 'integer']]],
                'content' => ['application/json' => ['schema' => $ref('Processing')]],
            ],
            '400' => $error('Malformed request, values of unknown fields, of another shape than their field or no option of it, or a state of another form or language'),
            '403' => $error('The origin is not allowed'),
            '404' => $error('The form is not available'),
            '409' => $error('Outdated revision, an action the current page does not offer, a reused requestId, a finished interaction or a changed form'),
            '410' => $error('The interaction expired'),
            '413' => $error('The request or one of its files is too large, or the interaction accepts no further files'),
            '415' => $error('The request is neither JSON nor multipart/form-data'),
            '422' => $json($ref('Interaction'), 'Invalid values of the page: the next revision of the same page with errors'),
            '429' => $error('The interaction accepts no further attempts'),
            '500' => $json($ref('Failed'), 'A finisher failed'),
            '501' => $error('The form uses page types, elements or finishers the API does not support'),
        ];
        unset($create);

        $event->setDocument($document);
    }

    /**
     * @param \Closure(string): array<string, string> $ref
     * @param array<string, mixed> $content the schema of a composed content element
     * @return array<string, array<string, mixed>>
     */
    private function schemas(\Closure $ref, array $content): array
    {
        $object = static fn (array $properties): array => [
            'type' => 'object',
            'properties' => $properties,
            'required' => array_keys($properties),
            'additionalProperties' => false,
        ];
        $nullable = static fn (string $type): array => ['type' => [$type, 'null']];
        $state = ['type' => 'string', 'description' => 'Opaque handle of the interaction.'];
        $protocol = ['const' => 1];
        $base = static fn (string $type): array => [
            'id' => ['type' => 'string'],
            'type' => ['const' => $type],
            'label' => ['type' => 'string'],
            'description' => $nullable('string'),
        ];

        $schemas = [];
        $elements = [];
        $options = ['type' => 'array', 'items' => $ref('Option'), 'description' => 'The choices: a value must be one of their values.'];
        $strings = ['type' => 'array', 'items' => ['type' => 'string']];
        $section = $nullable('string') + ['description' => 'The id of the Fieldset the entry is part of; null outside any.'];
        $portableText = ['$ref' => '#/components/schemas/PortableText'];
        foreach (FormSupport::FIELDS as $type) {
            $schema = $object($base($type) + [
                'required' => ['type' => 'boolean'],
                'valuePath' => [
                    'type' => 'array',
                    'items' => ['type' => 'string'],
                    'minItems' => 1,
                    'maxItems' => FormValues::MAX_DEPTH,
                    'description' => 'Where the value of the field is in values: its identifier split at the dots.',
                ],
            ] + match ($type) {
                'SingleSelect', 'CountrySelect' => ['prompt' => $nullable('string') + ['description' => 'The label of the first option of the native select, which stands for no choice ("").'], 'options' => $options],
                'RadioButton', 'MultiCheckbox', 'MultiSelect' => ['options' => $options],
                'Checkbox' => [
                    'value' => ['type' => 'string', 'description' => 'The value of the checked checkbox; an empty string unchecks it.'],
                    'richLabel' => $portableText + ['description' => 'The label with the markup of the RTE preset form-label: strong, em, links and line breaks. label is its plain text.'],
                ],
                'Hidden' => [],
                'Number' => [
                    'placeholder' => $nullable('string'),
                    'minimum' => $nullable('number') + ['description' => 'The tightest range of its NumberRange validators.'],
                    'maximum' => $nullable('number'),
                    'step' => $nullable('string') + ['description' => 'The step attribute of the native input; not validated on the server.'],
                ],
                'Date' => [
                    'minimum' => $nullable('string') + ['format' => 'date', 'description' => 'The min attribute of the native date input; its DateRange validators judge on the server.'],
                    'maximum' => $nullable('string') + ['format' => 'date', 'description' => 'The max attribute of the native date input.'],
                    'step' => $nullable('string') + ['description' => 'The step attribute of the native date input, in days; not validated on the server.'],
                ],
                'DatePicker' => [
                    'format' => ['type' => 'string', 'description' => 'The PHP date format of the value: the dateFormat of the element, with " H:i" if it shows time selectors.'],
                    'placeholder' => ['type' => 'string', 'description' => 'The placeholder of the native input, else its dateFormat.'],
                ],
                'AdvancedPassword' => ['placeholder' => $nullable('string'), 'minLength' => $nullable('integer'), 'maxLength' => $nullable('integer'), 'confirmationLabel' => $nullable('string') + ['description' => 'The label of the input that repeats the password.']],
                'FileUpload', 'ImageUpload' => [
                    'multiple' => ['type' => 'boolean', 'description' => 'Whether it takes several files (TYPO3 14); else one.'],
                    'allowRemoval' => ['type' => 'boolean', 'description' => 'Whether a file it holds may be removed (TYPO3 14); else only a new file replaces that of a field of one file.'],
                    'allowedMimeTypes' => $strings + ['description' => 'The media types its MimeType validator accepts, as the accept attribute of the native input lists them.'],
                ],
                default => ['placeholder' => $nullable('string'), 'minLength' => $nullable('integer'), 'maxLength' => $nullable('integer')],
            });
            if ($type === 'DatePicker') {
                $schema += ['deprecated' => true, 'description' => 'EXT:form deprecates the DatePicker in TYPO3 14 and removes it in 15; use Date.'];
            }
            $schemas[$type . 'Element'] = $schema;
            $elements[] = $ref($type . 'Element');
        }
        foreach (self::CONTAINERS as $type) {
            $schemas[$type . 'Element'] = $object($base($type) + ['children' => ['type' => 'array', 'items' => $ref('Element')]]);
            $elements[] = $ref($type . 'Element');
        }
        $schemas['StaticTextElement'] = $object($base('StaticText') + [
            'text' => $portableText + ['description' => 'The text with the markup of the RTE preset form-content: that of form-label, paragraphs and lists.'],
        ]) + ['description' => 'Text to show, with its label as a heading; no field.'];
        $elements[] = $ref('StaticTextElement');
        $schemas['ContentElementElement'] = $object($base('ContentElement') + [
            'content' => [
                'oneOf' => [$content, ['type' => 'null']],
                'description' => 'The content element, composed like page content; null if the visitor may not see it (hidden, not in the request language, on a page they may not access, of a type the site does not deliver) or it is the form itself.',
            ],
        ]) + ['description' => 'A content element to show; no field.'];
        $elements[] = $ref('ContentElementElement');

        $adapters = $this->formSupport->elementAdapters();
        $valueSchemas = [];
        foreach ($adapters as $type => $adapter) {
            $schemas[$type . 'Element'] = $object($base($type) + [
                'required' => ['type' => 'boolean'],
                'valuePath' => ['type' => 'array', 'items' => ['type' => 'string'], 'minItems' => 1, 'maxItems' => FormValues::MAX_DEPTH],
            ] + $adapter->schema()) + ['description' => 'A field of an element adapter.'];
            $elements[] = $ref($type . 'Element');
            $valueSchemas[] = $adapter->valueSchema();
        }
        $results = [];
        $flashMessage = $object([
            'title' => $nullable('string') + ['description' => 'Plain text; null without title.'],
            'message' => ['type' => 'string', 'description' => 'Plain text.'],
            'severity' => ['type' => 'string', 'enum' => ['notice', 'info', 'ok', 'warning', 'error']],
        ]) + ['description' => 'The flash message, which the native form shows with its confirmation or on the page a redirect leads to.'];
        foreach ($this->formSupport->supportedFinishers() as $identifier => $finisher) {
            $resultSchema = isset($finisher['adapter']) ? $finisher['adapter']->resultSchema() : ($identifier === 'FlashMessage' ? $flashMessage : null);
            $schema = $object(['finisher' => ['const' => $identifier]] + ($resultSchema !== null ? ['result' => $resultSchema] : []));
            if ($resultSchema !== null && isset($finisher['adapter'])) {
                // An adapter may answer no result of a run.
                $schema['required'] = ['finisher'];
            }
            $schemas[$identifier . 'FinisherResult'] = $schema;
            $results[] = $ref($identifier . 'FinisherResult');
        }

        return $schemas + [
            'Element' => ['oneOf' => $elements],
            'Option' => $object(['value' => ['type' => 'string'], 'label' => ['type' => 'string']]),
            'Upload' => $object([
                'id' => ['type' => 'string', 'description' => 'Opaque id of the file in this interaction; send {"id": …} to keep it.'],
                'name' => ['type' => 'string', 'description' => 'The name the file is stored with.'],
                'size' => ['type' => 'integer', 'description' => 'Bytes.'],
                'mediaType' => ['type' => 'string', 'description' => 'The media type detected from its content.'],
            ]) + ['description' => 'A file an upload field holds. It waits in a quarantine folder until the form is submitted and is never served.'],
            'SubmittedUpload' => ['oneOf' => [
                $object(['id' => ['type' => 'string', 'description' => 'The id of a file the field holds, to keep it.']]),
                $object(['part' => ['type' => 'string', 'pattern' => trim(HeadlessFormHandler::PART_PATTERN, '/'), 'description' => 'The name of the part of the multipart request with a new file.']]),
            ]],
            'Values' => [
                'type' => 'object',
                'description' => 'The values of the fields along their valuePath: a string (a Date as YYYY-MM-DD, a DatePicker in its format), a list of options for MultiCheckbox and MultiSelect, a list of files for FileUpload and ImageUpload, null for a field without value. Password and AdvancedPassword are always null: a password is never sent back.',
                'additionalProperties' => ['anyOf' => [$nullable('string'), $strings, ['type' => 'array', 'items' => $ref('Upload')], $ref('Values'), ...$valueSchemas]],
            ],
            'SubmittedValues' => [
                'type' => 'object',
                'description' => sprintf(
                    'The values of the fields of the current page along their valuePath, nested %d objects deep and %d properties and list items in total at most. A field left out has no value, an empty string or list clears it. Fields with options take only those, each once; date fields only existing dates in their format; an AdvancedPassword an object of the strings "password" and "confirmation"; an upload field the list of its files, those it keeps and new ones (left out, it keeps its files).',
                    FormValues::MAX_DEPTH,
                    FormValues::MAX_ENTRIES,
                ),
                'additionalProperties' => ['anyOf' => [['type' => 'string'], $strings, ['type' => 'array', 'items' => $ref('SubmittedUpload')], $ref('SubmittedValues'), ...$valueSchemas]],
            ],
            'FieldError' => $object([
                'path' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'The valuePath of the field.'],
                'code' => ['type' => 'string', 'description' => 'Code of the validator error.'],
                'message' => ['type' => 'string'],
            ]),
            'FormError' => $object([
                'code' => ['type' => 'string', 'description' => 'Code of the validator error.'],
                'message' => ['type' => 'string'],
            ]),
            'Definition' => $object([
                'id' => ['type' => 'string'],
                'label' => ['type' => 'string'],
                'step' => $object([
                    'id' => ['type' => 'string'],
                    'type' => ['type' => 'string', 'enum' => ['Page', FormSupport::SUMMARY_PAGE], 'description' => 'A SummaryPage has no fields; it lists the values of the other pages in summary.'],
                    'position' => ['type' => 'integer'],
                    'label' => ['type' => 'string'],
                ]),
                'elements' => ['type' => 'array', 'items' => $ref('Element')],
                'summary' => [
                    'oneOf' => [['type' => 'array', 'items' => $ref('SummaryEntry')], ['type' => 'null']],
                    'description' => 'On a SummaryPage, the values of the active fields of all pages as the native summary page displays them; null on any other page.',
                ],
                'honeypot' => ['type' => ['string', 'null'], 'description' => 'Name of a field to send empty and never show. It can change with every revision.'],
            ]),
            'SummaryEntry' => ['oneOf' => [$ref('SummarySection'), $ref('SummaryField')]],
            'SummarySection' => $object([
                'kind' => ['const' => 'section'],
                'id' => ['type' => 'string'],
                'type' => ['const' => 'Fieldset'],
                'label' => ['type' => 'string'],
                'section' => $section,
            ]) + ['description' => 'A Fieldset, before the entries that are part of it.'],
            'SummaryField' => $object([
                'kind' => ['const' => 'field'],
                'id' => ['type' => 'string'],
                'type' => ['type' => 'string', 'enum' => [...array_values(array_diff(FormSupport::FIELDS, FormSupport::SECRETS)), ...array_keys($adapters)]],
                'label' => ['type' => 'string'],
                'section' => $section,
                'valuePath' => ['type' => 'array', 'items' => ['type' => 'string'], 'minItems' => 1, 'maxItems' => FormValues::MAX_DEPTH],
                'value' => [
                    'anyOf' => [['type' => 'string'], $strings, ['type' => 'null']],
                    'description' => 'The value as displayed: options and countries by their label, a Date in its displayFormat, a file by its name; a list for MultiCheckbox, MultiSelect and an upload field of several files; null for no value.',
                ],
            ]) + ['description' => 'An active field and its value. Password and AdvancedPassword are never listed; the native variants of the prototype hide Hidden fields on a SummaryPage.'],
            'Interaction' => $object([
                'protocolVersion' => $protocol,
                'status' => ['const' => 'active'],
                'state' => $state,
                'revision' => ['type' => 'integer'],
                'expiresAt' => ['type' => 'string', 'format' => 'date-time'],
                'definition' => $ref('Definition'),
                'values' => $ref('Values'),
                'fieldErrors' => ['type' => 'array', 'items' => $ref('FieldError')],
                'formErrors' => ['type' => 'array', 'items' => $ref('FormError')],
                'actions' => [
                    'type' => 'array',
                    'items' => $ref('Action'),
                    'minItems' => 1,
                    'description' => 'The buttons of the page: back to the previous page, next to the following one, submit on the last.',
                ],
            ]),
            'Action' => $object(['action' => ['type' => 'string', 'enum' => HeadlessFormHandler::ACTIONS], 'label' => ['type' => 'string']]),
            'Preview' => $object([
                'protocolVersion' => $protocol,
                'status' => ['const' => 'preview'],
                'pageCount' => ['type' => 'integer', 'minimum' => 1, 'description' => 'The number of pages of the form; the parameter page takes 0 up to one less.'],
                'definition' => $ref('Definition'),
                'values' => $ref('Values'),
                'actions' => [
                    'type' => 'array',
                    'items' => $ref('Action'),
                    'minItems' => 1,
                    'description' => 'The buttons the page shows; a preview has no state to submit them with.',
                ],
            ]) + ['description' => 'A page of a form as the form editor previews it, with the default values of its fields: no interaction, no honeypot, no finishers.'],
            'Completed' => $object([
                'protocolVersion' => $protocol,
                'status' => ['const' => 'completed'],
                'state' => $state,
                'requestId' => ['type' => 'string'],
                'completion' => $object([
                    'message' => $portableText + ['description' => 'The messages of the Confirmation finishers that ran, each in blocks of its own, with the markup of the RTE preset form-content (TYPO3 13: plain text with line breaks); empty without one.'],
                    'content' => [
                        'type' => 'array',
                        'items' => $content,
                        'description' => 'The content elements Confirmation finishers show instead of a message, composed like page content, in their order; those the visitor may not see are left out.',
                    ],
                    'navigation' => ['oneOf' => [$object(['url' => ['type' => 'string', 'format' => 'uri'], 'mode' => ['const' => 'replace']]), ['type' => 'null']]],
                    'results' => [
                        'type' => 'array',
                        'items' => ['oneOf' => $results],
                        'description' => 'The finishers that ran, in their order (a disabled one did not), each with its result if it answers one: the message of a FlashMessage finisher, what the adapter of a finisher answers of its run.',
                    ],
                    'cancelled' => ['type' => 'boolean', 'description' => 'Whether a finisher cancelled the remaining ones, like a Redirect does (EXT:form\'s FinisherContext::cancel()): the finishers after it did not run.'],
                ]),
            ]),
            'Failed' => $object([
                'protocolVersion' => $protocol,
                'status' => ['const' => 'failed'],
                'state' => $state,
                'requestId' => ['type' => 'string'],
                'code' => ['type' => 'string', 'enum' => self::FAILURE_CODES],
                'outcome' => ['type' => 'string', 'enum' => ['none', 'partial', 'unknown'], 'description' => 'Whether finishers with effects (database, mail) ran before the failure.'],
                'retryAllowed' => ['const' => false],
            ]),
            'Processing' => $object([
                'protocolVersion' => $protocol,
                'status' => ['const' => 'processing'],
                'state' => $state,
                'revision' => ['type' => 'integer'],
                'requestId' => ['type' => 'string'],
                'pollAfterSeconds' => ['type' => 'integer'],
                'processingDeadline' => ['type' => 'string', 'format' => 'date-time'],
            ]),
            'Error' => $object([
                'protocolVersion' => $protocol,
                'status' => ['const' => 'error'],
                'code' => ['type' => 'string', 'enum' => self::ERROR_CODES],
            ]),
            'Submission' => $object([
                'protocolVersion' => $protocol,
                'form' => ['type' => 'integer', 'description' => 'uid of the form content element.'],
                'state' => $state,
                'expectedRevision' => ['type' => 'integer'],
                'action' => ['type' => 'string', 'enum' => HeadlessFormHandler::ACTIONS, 'description' => 'One of the actions of the current revision.'],
                'requestId' => ['type' => 'string', 'pattern' => '^[A-Za-z0-9._:-]{8,128}$', 'description' => 'New for every attempt, the same for its retries.'],
                'values' => $ref('SubmittedValues'),
            ]),
            'Resume' => $object([
                'protocolVersion' => $protocol,
                'form' => ['type' => 'integer'],
                'state' => $state,
                'intent' => ['const' => 'resume'],
            ]),
        ];
    }
}
