<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Form;

use MaikSchneider\TcaApiHeadless\EventListener\DescribeForms;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/**
 * The interaction protocol in the OpenAPI document: closed unions with
 * constant types, and every code the add-on answers with is documented.
 */
final class FormContractTest extends AbstractFormTestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function apiPrefixes(): iterable
    {
        yield 'the default prefix' => ['main', '/_api'];
        yield 'a prefix of the site' => ['api-prefix', '/api'];
    }

    #[Test]
    #[DataProvider('apiPrefixes')]
    public function theOperationsAnswerWithTheInteractionProtocol(string $site, string $prefix): void
    {
        $document = $this->openApiDocument($site);
        $show = $document['paths'][$prefix . '/headless_forms/{uid}']['get'];
        $create = $document['paths'][$prefix . '/headless_forms']['post'];
        $schema = static fn (array $operation, int $status): mixed => $operation['responses'][$status]['content']['application/json']['schema'] ?? null;

        self::assertSame(['X-TCA-API-Preview', 'page'], array_column($show['parameters'], 'name'), 'no sparse fieldsets');
        self::assertSame(
            ['oneOf' => [['$ref' => '#/components/schemas/HeadlessFormsInteraction'], ['$ref' => '#/components/schemas/HeadlessFormsPreview']]],
            $schema($show, 200),
        );
        foreach ([400, 404, 501] as $status) {
            self::assertSame(['$ref' => '#/components/schemas/HeadlessFormsError'], $schema($show, $status), (string)$status);
        }
        self::assertSame(
            ['oneOf' => [['$ref' => '#/components/schemas/HeadlessFormsSubmission'], ['$ref' => '#/components/schemas/HeadlessFormsResume']]],
            $create['requestBody']['content']['application/json']['schema'],
        );
        $responses = array_map(
            static fn (int|string $status): string => implode('|', array_map(
                static fn (array $schema): string => substr($schema['$ref'], \strlen('#/components/schemas/HeadlessForms')),
                $schema($create, (int)$status)['oneOf'] ?? [$schema($create, (int)$status)],
            )),
            array_keys($create['responses']),
        );
        self::assertSame([
            200 => 'Completed|Interaction', 202 => 'Processing', 400 => 'Error', 403 => 'Error', 404 => 'Error', 409 => 'Error', 410 => 'Error',
            413 => 'Error', 415 => 'Error', 422 => 'Interaction', 429 => 'Error', 500 => 'Failed', 501 => 'Error',
        ], array_combine(array_keys($create['responses']), $responses));
        self::assertSame(['schema' => ['type' => 'integer']], array_intersect_key($create['responses'][202]['headers']['Retry-After'], ['schema' => true]));
    }

    #[Test]
    public function theElementsAreAClosedUnionWithConstantTypes(): void
    {
        $schemas = $this->openApiDocument('main')['components']['schemas'];

        $types = [];
        foreach ($schemas['HeadlessFormsElement']['oneOf'] as $element) {
            $element = $schemas[substr($element['$ref'], \strlen('#/components/schemas/'))];
            self::assertFalse($element['additionalProperties']);
            self::assertSame(array_keys($element['properties']), $element['required']);
            $types[] = $element['properties']['type']['const'];
        }
        self::assertSame(['Text', 'Email', 'Telephone', 'Url', 'Number', 'Date', 'DatePicker', 'Textarea', 'Password', 'AdvancedPassword', 'Checkbox', 'RadioButton', 'SingleSelect', 'CountrySelect', 'MultiCheckbox', 'MultiSelect', 'FileUpload', 'ImageUpload', 'Hidden', 'Fieldset', 'GridRow', 'GridColumn', 'StaticText', 'ContentElement', 'AcmeAddress'], $types, 'those of element adapters last');
        self::assertTrue($schemas['HeadlessFormsDatePickerElement']['deprecated']);
        self::assertSame(['$ref' => '#/components/schemas/HeadlessFormsElement'], $schemas['HeadlessFormsFieldsetElement']['properties']['children']['items']);
        foreach (['Interaction' => 'active', 'Preview' => 'preview', 'Completed' => 'completed', 'Failed' => 'failed', 'Processing' => 'processing', 'Error' => 'error'] as $name => $status) {
            self::assertSame(['const' => $status], $schemas['HeadlessForms' . $name]['properties']['status']);
            self::assertFalse($schemas['HeadlessForms' . $name]['additionalProperties']);
        }
        self::assertArrayNotHasKey('HeadlessFormsRead', $schemas);
        self::assertArrayNotHasKey('HeadlessFormsWrite', $schemas);
    }

    #[Test]
    public function theActionsAreTypedInAnswersAndSubmissions(): void
    {
        $schemas = $this->openApiDocument('main')['components']['schemas'];
        $actions = ['type' => 'string', 'enum' => ['next', 'back', 'submit']];

        self::assertSame(['$ref' => '#/components/schemas/HeadlessFormsAction'], $schemas['HeadlessFormsInteraction']['properties']['actions']['items']);
        self::assertSame(1, $schemas['HeadlessFormsInteraction']['properties']['actions']['minItems']);
        self::assertSame(['action' => $actions, 'label' => ['type' => 'string']], $schemas['HeadlessFormsAction']['properties']);
        self::assertSame(['action', 'label'], $schemas['HeadlessFormsAction']['required']);
        self::assertFalse($schemas['HeadlessFormsAction']['additionalProperties']);
        self::assertSame($actions, array_intersect_key($schemas['HeadlessFormsSubmission']['properties']['action'], $actions));
    }

    #[Test]
    public function everyCodeTheAddOnAnswersWithIsDocumented(): void
    {
        $sources = '';
        foreach (['Form/*.php', 'Form/Finisher/*.php', 'OperationHandler/HeadlessFormHandler.php'] as $pattern) {
            foreach (glob(__DIR__ . '/../../../Classes/' . $pattern) ?: [] as $file) {
                $sources .= file_get_contents($file);
            }
        }
        preg_match_all("/error\\(\\d+, '([a-z_]+)'\\)/", $sources, $errors);
        preg_match_all('/^.*(?:failed\(|\'code\' => \').*$/m', $sources, $failureLines);
        preg_match_all("/'([a-z]+_[a-z_]+)'/", implode("\n", $failureLines[0]), $failures);
        $schemas = $this->openApiDocument('main')['components']['schemas'];

        self::assertEqualsCanonicalizing(array_values(array_unique($errors[1])), $schemas['HeadlessFormsError']['properties']['code']['enum']);
        self::assertSame(DescribeForms::ERROR_CODES, $schemas['HeadlessFormsError']['properties']['code']['enum']);
        self::assertEqualsCanonicalizing(array_values(array_unique($failures[1])), DescribeForms::FAILURE_CODES);
    }

    #[Test]
    public function aSiteWithoutFormsHasNoFormSchemas(): void
    {
        $document = $this->openApiDocument('pages-only');

        self::assertSame([], preg_grep('/^HeadlessForms/', array_keys($document['components']['schemas'])));
    }
}
