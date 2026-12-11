<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Content;

use MaikSchneider\TcaApi\Configuration\ApiDefinition;
use MaikSchneider\TcaApi\Configuration\ColumnDefinition;
use MaikSchneider\TcaApi\Registry\ApiRegistry;
use MaikSchneider\TcaApiHeadless\FlexForm\FlexFormMapping;
use MaikSchneider\TcaApiHeadless\FlexForm\FlexFormMappings;
use MaikSchneider\TcaApiHeadless\Processing\FlexFormProcessor;
use MaikSchneider\TcaApiHeadless\Tests\Functional\AbstractApiTestCase;
use MaikSchneider\TcaApiHeadless\Tests\Functional\Content\Fixture\TeaserFlexForm;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Configuration\FlexForm\FlexFormTools;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;

/**
 * FlexForm values of content types (fixture extension headless_flexform):
 * flexform_teaser has a FlexFormMapping (TeaserFlexForm) for every field but
 * settings.internalNote, flexform_plain has a FlexForm without one. Site
 * "flexform" (root 7600, EN + DE strict) delivers both; page 7604 holds
 * teasers whose stored FlexForm doesn't match the mapping. Teaser 7600 has a
 * hidden second image.
 */
final class FlexFormTest extends AbstractApiTestCase
{
    protected array $testExtensionsToLoad = [
        'maikschneider/tca-api',
        'maikschneider/tca-api-headless',
        __DIR__ . '/../Fixtures/Extensions/headless_flexform',
    ];

    private const PAGE = 'http://flexform.localhost/_api/headless_pages/7600';

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['sys_file_storage', 'sys_file', 'FlexForm/flexform'] as $fixture) {
            $this->importCSVDataSet(__DIR__ . '/../Fixtures/' . $fixture . '.csv');
        }
    }

    #[Test]
    public function aMappedContentTypeSendsTheTypedValuesOfItsMappingOnly(): void
    {
        $teaser = $this->content(self::PAGE)[0];
        $values = $teaser['pi_flexform'];

        self::assertSame(['title', 'limit', 'ratio', 'layout', 'showDate', 'link', 'intro', 'image'], array_keys($values));
        self::assertSame('Latest news', $values['title']);
        self::assertSame(3, $values['limit']);
        self::assertSame(1.5, $values['ratio']);
        self::assertSame('cards', $values['layout']);
        self::assertTrue($values['showDate']);
        self::assertSame(['href' => 'http://flexform.localhost/archive', 'target' => '_blank', 'title' => 'All news'], $values['link']);
        self::assertSame(['Read ', 'more'], array_column($values['intro'][0]['children'], 'text'));
        self::assertSame(['strong'], $values['intro'][0]['children'][1]['marks']);
        self::assertSame([[2, 'og-image.png']], array_map(static fn (array $file): array => [$file['uid'], $file['name']], $values['image']));
        self::assertStringNotContainsString('Do not publish', (string)json_encode($teaser));
        self::assertStringNotContainsString('T3FlexForms', (string)json_encode($teaser));
    }

    #[Test]
    public function aTranslationSendsTheValuesOfItsOwnFlexForm(): void
    {
        $values = $this->content('http://flexform.localhost/de/_api/headless_pages/7600')[0]['pi_flexform'];

        self::assertSame('Neueste Nachrichten', $values['title']);
        self::assertSame(5, $values['limit']);
        self::assertNull($values['ratio']);
        self::assertSame('list', $values['layout']);
        self::assertFalse($values['showDate']);
        self::assertSame(['href' => 'http://flexform.localhost/de/archiv', 'target' => null, 'title' => null], $values['link']);
        self::assertSame(['Mehr lesen'], array_column($values['intro'][0]['children'], 'text'));
        self::assertSame([[1, 'brochure.pdf']], array_map(static fn (array $file): array => [$file['uid'], $file['name']], $values['image']));
    }

    #[Test]
    public function aContentTypeWithoutMappingSendsNoValues(): void
    {
        [, $plain, $empty] = $this->content(self::PAGE);

        self::assertSame('flexform_plain', $plain['CType']);
        self::assertNull($plain['pi_flexform']);
        self::assertStringNotContainsString('Unmapped', (string)json_encode($plain));
        self::assertSame(
            ['title' => null, 'limit' => null, 'ratio' => null, 'layout' => null, 'showDate' => null, 'link' => null, 'intro' => [], 'image' => []],
            $empty['pi_flexform'],
        );
    }

    #[Test]
    public function aFlexFormThatDoesNotMatchTheMappingIsSentAsNull(): void
    {
        $content = $this->content('http://flexform.localhost/_api/headless_pages/7604');

        self::assertSame(
            [['Malformed', null], ['Not a number', null], ['Unknown layout', null]],
            array_map(static fn (array $record): array => [$record['header'], $record['pi_flexform']], \array_slice($content, 0, 3)),
        );
        self::assertSame('Still delivered', $content[3]['header']);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function mismatchingFlexForms(): iterable
    {
        $flexForm = static fn (string $field, string $value, string $sheet = 'sDEF'): string => '<T3FlexForms><data><sheet index="' . $sheet . '"><language index="lDEF"><field index="' . $field . '"><value index="vDEF">' . $value . '</value></field></language></sheet></data></T3FlexForms>';

        yield 'malformed XML' => ['<T3FlexForms><data>', 'The FlexForm of content type "flexform_teaser" is no valid XML'];
        yield 'no integer' => [$flexForm('settings.limit', 'many'), 'FlexForm field "settings.limit" of content type "flexform_teaser" is not an integer.'];
        yield 'no number' => [$flexForm('settings.ratio', 'wide'), 'FlexForm field "settings.ratio" of content type "flexform_teaser" is not a number.'];
        yield 'no finite number' => [$flexForm('settings.ratio', '1e309'), 'FlexForm field "settings.ratio" of content type "flexform_teaser" is not a number.'];
        yield 'no number of files' => [$flexForm('settings.image', 'bogus', 'media'), 'FlexForm field "settings.image" of content type "flexform_teaser" is not a number of files.'];
        yield 'no boolean' => [$flexForm('settings.showDate', 'yes'), 'FlexForm field "settings.showDate" of content type "flexform_teaser" is not a boolean.'];
        yield 'no mapped value' => [$flexForm('settings.layout', 'grid'), 'FlexForm field "settings.layout" of content type "flexform_teaser" is not one of the mapped values.'];
        yield 'no single value' => [
            '<T3FlexForms><data><sheet index="sDEF"><language index="lDEF"><field index="settings.title"><el index="el"><field index="a"><value index="vDEF">x</value></field></el></field></language></sheet></data></T3FlexForms>',
            'FlexForm field "settings.title" of content type "flexform_teaser" is not a single value.',
        ];
    }

    #[Test]
    #[DataProvider('mismatchingFlexForms')]
    public function aFlexFormThatDoesNotMatchTheMappingFailsExplicitly(string $flexForm, string $message): void
    {
        $this->expectException(\UnexpectedValueException::class);
        $this->expectExceptionMessage($message);

        $this->get(FlexFormProcessor::class)->process($flexForm, new ColumnDefinition(groups: ['show']), ['rawRow' => ['uid' => 1, 'CType' => 'flexform_teaser']]);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidMappings(): iterable
    {
        yield 'unknown path' => [['title' => ['path' => 'settings.headline', 'type' => 'string']], 'the data structure of content type "flexform_teaser" has no field "settings.headline".'];
        yield 'no path' => [['title' => ['type' => 'string']], 'has no field "".'];
        yield 'unknown type' => [['title' => ['path' => 'settings.title', 'type' => 'date']], 'type must be one of string, integer, number, boolean, link, richText, files.'];
        yield 'files of no file field' => [['image' => ['path' => 'settings.title', 'type' => 'files']], 'files need a field of type "file", "settings.title" is not.'];
        yield 'values of a boolean' => [['showDate' => ['path' => 'settings.showDate', 'type' => 'boolean', 'values' => [true]]], 'values must be a non-empty list of strings for type string or of integers for type integer.'];
        yield 'string values of an integer' => [['limit' => ['path' => 'settings.limit', 'type' => 'integer', 'values' => ['3']]], 'values must be a non-empty list of strings for type string or of integers for type integer.'];
        yield 'unknown option' => [['title' => ['path' => 'settings.title', 'type' => 'string', 'default' => 'x']], 'unknown option(s) "default".'];
        yield 'invalid output name' => [['the title' => ['path' => 'settings.title', 'type' => 'string']], 'the output name must start with a letter'];
        yield 'field on two sheets' => [['caption' => ['path' => 'settings.caption', 'type' => 'string']], 'has the field "settings.caption" on more than one sheet.'];
        yield 'no field' => [[], 'maps no field.'];
    }

    /**
     * @param array<string, mixed> $fields
     */
    #[Test]
    #[DataProvider('invalidMappings')]
    public function aMappingThatDoesNotMatchTheDataStructureIsRejected(array $fields, string $message): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        $this->mappings(self::mapping('flexform_teaser', $fields))->fields('flexform_teaser');
    }

    #[Test]
    public function aMappingIsCheckedAgainstTheDataStructureOfItsContentType(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('the data structure of content type "text" has no field "settings.title".');

        $this->mappings(self::mapping('text', ['title' => ['path' => 'settings.title', 'type' => 'string']]))->fields('text');
    }

    #[Test]
    public function aContentTypeCanHaveOneMappingOnly(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('FlexForm of content type "flexform_teaser" is mapped by both');

        $this->mappings(new TeaserFlexForm(), self::mapping('flexform_teaser', []));
    }

    #[Test]
    public function theOpenApiDocumentTypesTheMappedValuesPerContentType(): void
    {
        $document = $this->openApiDocument('flexform');
        $schemas = $document['components']['schemas'];

        $teaser = $schemas['HeadlessContentFlexformTeaserRead']['properties']['pi_flexform'];
        self::assertSame(['type' => 'null'], $teaser['oneOf'][1]);
        self::assertSame(['title', 'limit', 'ratio', 'layout', 'showDate', 'link', 'intro', 'image'], $teaser['oneOf'][0]['required']);
        self::assertFalse($teaser['oneOf'][0]['additionalProperties']);
        self::assertSame([
            'title' => ['type' => ['string', 'null']],
            'limit' => ['type' => ['integer', 'null']],
            'ratio' => ['type' => ['number', 'null']],
            'layout' => ['type' => ['string', 'null'], 'enum' => ['cards', 'list', null]],
            'showDate' => ['type' => ['boolean', 'null']],
            'link' => ['oneOf' => [['$ref' => '#/components/schemas/HeadlessLink'], ['type' => 'null']]],
            'intro' => ['$ref' => '#/components/schemas/PortableText'],
            'image' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/FileObject']],
        ], $teaser['oneOf'][0]['properties']);
        self::assertSame('null', $schemas['HeadlessContentFlexformPlainRead']['properties']['pi_flexform']['type']);
        self::assertArrayNotHasKey('pi_flexform', $schemas['HeadlessContentTextRead']['properties']);

        self::assertMatchesSchema($document, 'HeadlessPagesRead', $this->request(self::PAGE));
        self::assertMatchesSchema($document, 'HeadlessPagesRead', $this->request('http://flexform.localhost/de/_api/headless_pages/7600'));
        self::assertMatchesSchema($document, 'HeadlessPagesRead', $this->request('http://flexform.localhost/_api/headless_pages/7604'));
    }

    #[Test]
    public function sitesWithoutFlexFormTypesKeepTheirContract(): void
    {
        self::assertStringNotContainsString('pi_flexform', (string)json_encode($this->openApiDocument('main')));
    }

    #[Test]
    public function aCallbackOfTheColumnKeepsItsOwnSchema(): void
    {
        $raw = require __DIR__ . '/../../../Configuration/TcaApi/HeadlessContent.php';
        $raw['general']['recordTypes']['include'] = ['text', 'flexform_teaser', 'flexform_plain'];
        $raw['columns']['pi_flexform'] += ['callback' => [self::class, 'flexFormCallback'], 'type' => 'string'];
        $this->get(ApiRegistry::class)->register('headless_content', ApiDefinition::fromArray($raw));

        $schemas = $this->openApiDocument('flexform')['components']['schemas'];

        self::assertSame('string', $schemas['HeadlessContentFlexformTeaserRead']['properties']['pi_flexform']['type']);
    }

    public static function flexFormCallback(): string
    {
        return '';
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function content(string $url): array
    {
        $response = $this->request($url);
        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());

        return $this->json($response)['regions']['main'];
    }

    private function mappings(FlexFormMapping ...$mappings): FlexFormMappings
    {
        return new FlexFormMappings($mappings, $this->get(FlexFormTools::class), $this->get(TcaSchemaFactory::class));
    }

    /**
     * @param array<string, mixed> $fields
     */
    private static function mapping(string $contentType, array $fields): FlexFormMapping
    {
        return new class($contentType, $fields) implements FlexFormMapping {
            /**
             * @param array<string, mixed> $fields
             */
            public function __construct(
                private readonly string $contentType,
                private readonly array $fields,
            ) {
            }

            public function contentType(): string
            {
                return $this->contentType;
            }

            public function fields(): array
            {
                return $this->fields;
            }
        };
    }
}
