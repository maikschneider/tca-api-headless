<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Content;

use MaikSchneider\TcaApiHeadless\Tests\Functional\AbstractApiTestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * Compares the table elements of page 7900 (Fixtures/Table/tables.csv) with the
 * tables fluid_styled_content renders for them: the class, the caption, the
 * header, body and footer rows and which cells are header cells, built from what
 * the API sends.
 */
final class TableParityTest extends AbstractApiTestCase
{
    protected array $coreExtensionsToLoad = ['seo', 'form', 'felogin', 'fluid_styled_content'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Table/tables.csv');
        $this->setUpFrontendRootPage(1, [
            'constants' => ['EXT:fluid_styled_content/Configuration/TypoScript/constants.typoscript'],
            'setup' => [
                'EXT:fluid_styled_content/Configuration/TypoScript/setup.typoscript',
                'EXT:tca_api_headless/Tests/Functional/Fixtures/TypoScript/tables.typoscript',
            ],
        ]);
    }

    #[Test]
    public function tablesRenderWhatTheFrontendRenders(): void
    {
        $frontend = self::frontendTables((string)$this->request('http://localhost/?id=7900')->getBody());
        $page = $this->json($this->request('http://localhost/_api/headless_pages/7900'));

        $tables = [];
        foreach ($page['regions']['main'] as $content) {
            $tables[$content['uid']] = self::table($content);
        }

        self::assertSame([7901, 7902, 7903, 7904, 7905, 7906], array_keys($tables));
        foreach ($tables as $uid => $table) {
            self::assertSame($frontend[$uid] ?? null, $table, 'Table ' . $uid);
        }
    }

    #[Test]
    public function theTableClassIsSentAsStored(): void
    {
        $page = $this->json($this->request('http://localhost/_api/headless_pages/7900'));

        self::assertSame(['', 'striped', 'bordered', '', 'compact', ''], array_column($page['regions']['main'], 'table_class'));
    }

    #[Test]
    public function theTableClassIsTypedOnTableElementsOnly(): void
    {
        $schemas = $this->openApiDocument('main')['components']['schemas'];

        self::assertSame('string', $schemas['HeadlessContentTableRead']['properties']['table_class']['type'] ?? null);
        self::assertArrayNotHasKey('table_class', $schemas['HeadlessContentTextRead']['properties']);
        foreach (['table_delimiter', 'table_enclosure', 'table_tfoot', 'cols'] as $applied) {
            self::assertArrayNotHasKey($applied, $schemas['HeadlessContentTableRead']['properties'], $applied);
        }
    }

    /**
     * A table element of the API as fluid_styled_content renders it.
     *
     * @param array<string, mixed> $content
     * @return array<string, mixed>
     */
    private static function table(array $content): array
    {
        $rowHeaders = $content['table_header_position'] === 2;
        $row = static fn (array $cells, bool $header = false): array => array_map(
            static fn (int $index, string $cell): array => [$header || ($rowHeaders && $index === 0) ? 'th' : 'td', $cell],
            array_keys($cells),
            $cells,
        );

        return [
            'class' => trim('ce-table ' . ($content['table_class'] !== '' ? 'ce-table-' . $content['table_class'] : '')),
            'caption' => $content['table_caption'] ?: null,
            'sections' => array_filter([
                'thead' => $content['bodytext']['head'] !== [] ? [$row($content['bodytext']['head'], true)] : [],
                'tbody' => array_map($row, $content['bodytext']['body']),
                'tfoot' => $content['bodytext']['foot'] !== [] ? [$row($content['bodytext']['foot'])] : [],
            ]),
        ];
    }

    /**
     * The tables of the frontend page by content uid.
     *
     * @return array<int, array<string, mixed>>
     */
    private static function frontendTables(string $html): array
    {
        $document = new \DOMDocument();
        @$document->loadHTML($html);
        $xpath = new \DOMXPath($document);

        $tables = [];
        foreach ($xpath->query('//table') ?: [] as $table) {
            if (!$table instanceof \DOMElement) {
                continue;
            }
            $sections = [];
            foreach (['thead', 'tbody', 'tfoot'] as $section) {
                foreach ($xpath->query($section . '/tr', $table) ?: [] as $tableRow) {
                    $cells = [];
                    foreach ($tableRow instanceof \DOMElement ? $xpath->query('th|td', $tableRow) ?: [] : [] as $cell) {
                        $cells[] = [$cell->nodeName, self::text((string)$cell->nodeValue)];
                    }
                    $sections[$section][] = $cells;
                }
            }
            $uid = (int)substr((string)$xpath->evaluate('string(ancestor::*[starts-with(@id, "c")][1]/@id)', $table), 1);
            $tables[$uid] = [
                'class' => $table->getAttribute('class'),
                'caption' => $xpath->evaluate('count(caption)', $table) > 0 ? self::text((string)$xpath->evaluate('string(caption)', $table)) : null,
                'sections' => $sections,
            ];
        }

        return $tables;
    }

    /**
     * Cell text without the indentation of the template; an empty cell holds a non-breaking space.
     */
    private static function text(string $text): string
    {
        return (string)preg_replace('/[ \t]*\n\s*/', "\n", trim(str_replace("\u{a0}", '', $text)));
    }
}
