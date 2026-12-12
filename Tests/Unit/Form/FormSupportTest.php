<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Unit\Form;

use MaikSchneider\TcaApiHeadless\Form\FormSupport;
use MaikSchneider\TcaApiHeadless\Form\UnsupportedFormConfiguration;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Form\Domain\Finishers\DeleteUploadsFinisher;
use TYPO3\CMS\Form\Domain\Finishers\SaveToDatabaseFinisher;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class FormSupportTest extends UnitTestCase
{
    private const DEFINITION = [
        'finishers' => [['identifier' => 'SaveToDatabase']],
        'renderables' => [['type' => 'Page', 'identifier' => 'page-1', 'renderables' => [['type' => 'Text', 'identifier' => 'name']]]],
    ];

    private const PROTOTYPE = [
        'finishersDefinition' => ['SaveToDatabase' => ['implementationClassName' => SaveToDatabaseFinisher::class]],
    ];

    #[Test]
    public function aFormWithoutVariantsIsSupported(): void
    {
        $this->expectNotToPerformAssertions();

        (new FormSupport())->assertSupported(self::DEFINITION, self::PROTOTYPE);
    }

    #[Test]
    public function aVariantOfThePrototypeThatReplacesTheFinishersIsUnsupported(): void
    {
        $prototype = self::PROTOTYPE;
        $prototype['formElementsDefinition']['Form']['variants'] = [
            ['identifier' => 'label-only', 'condition' => 'true', 'label' => 'Other label'],
            ['identifier' => 'replace-finishers', 'condition' => 'true', 'finishers' => [['identifier' => 'SaveToDatabase']]],
        ];

        $this->expectException(UnsupportedFormConfiguration::class);
        $this->expectExceptionCode(1796050004);

        (new FormSupport())->assertSupported(self::DEFINITION, $prototype);
    }

    #[Test]
    public function aLabelVariantOfThePrototypeIsSupported(): void
    {
        $this->expectNotToPerformAssertions();
        $prototype = self::PROTOTYPE;
        $prototype['formElementsDefinition']['Form']['variants'] = [['identifier' => 'label-only', 'condition' => 'true', 'label' => 'Other label']];

        (new FormSupport())->assertSupported(self::DEFINITION, $prototype);
    }

    #[Test]
    public function anUnsupportedFinisherOfThePrototypeIsUnsupported(): void
    {
        $prototype = self::PROTOTYPE;
        $prototype['finishersDefinition']['DeleteUploads'] = ['implementationClassName' => DeleteUploadsFinisher::class];
        $prototype['formElementsDefinition']['Form']['finishers'] = [['identifier' => 'DeleteUploads']];

        $this->expectException(UnsupportedFormConfiguration::class);
        $this->expectExceptionCode(1796050003);

        (new FormSupport())->assertSupported(self::DEFINITION, $prototype);
    }

    #[Test]
    public function theFinishersOfThePrototypeRunFirst(): void
    {
        $prototype = self::PROTOTYPE;
        $prototype['formElementsDefinition']['Form']['finishers'] = [['identifier' => 'EmailToReceiver']];

        self::assertSame(['EmailToReceiver', 'SaveToDatabase'], array_column(FormSupport::finishers(self::DEFINITION, $prototype), 'identifier'));
    }

    /**
     * @return iterable<string, array{list<string>, int|null}>
     */
    public static function identifiers(): iterable
    {
        yield 'nested and dotted fields' => [['name', 'address.city', 'address.line.0', 'address.line.1', 'address-note'], null];
        yield 'the deepest path' => [['a.b.c.d.e.f.g.h'], null];
        yield 'a path too deep' => [['a.b.c.d.e.f.g.h.i'], 1796050007];
        yield 'an empty segment' => [['address..city'], 1796050007];
        yield 'a trailing dot' => [['address.'], 1796050007];
        yield 'an argument of EXT:form' => [['__state'], 1796050007];
        yield 'a quoted segment' => [['person."name"'], 1796050007];
        yield 'a quoted dot' => [['"person.name"'], 1796050007];
        yield 'a field below a field' => [['address', 'address.city'], 1796050011];
        yield 'a field above a field' => [['address.city.zip', 'name', 'address.city'], 1796050011];
        yield 'the same field twice' => [['name', 'name'], 1796050011];
    }

    /**
     * @param list<string> $identifiers
     */
    #[Test]
    #[DataProvider('identifiers')]
    public function everyFieldHasAValuePathOfItsOwn(array $identifiers, ?int $code): void
    {
        $fields = array_map(static fn (string $identifier): array => ['type' => 'Text', 'identifier' => $identifier], $identifiers);
        // Containers carry no value: their identifiers never conflict.
        $definition = ['renderables' => [['type' => 'Page', 'identifier' => 'page-1', 'renderables' => [
            ['type' => 'Fieldset', 'identifier' => 'address', 'renderables' => $fields],
        ]]]];
        if ($code === null) {
            $this->expectNotToPerformAssertions();
        } else {
            $this->expectException(UnsupportedFormConfiguration::class);
            $this->expectExceptionCode($code);
        }

        (new FormSupport())->assertSupported($definition, self::PROTOTYPE);
    }

    #[Test]
    public function fieldsOfDifferentPagesShareNoValuePath(): void
    {
        $definition = ['renderables' => [
            ['type' => 'Page', 'identifier' => 'page-1', 'renderables' => [['type' => 'Text', 'identifier' => 'address']]],
            ['type' => 'Page', 'identifier' => 'page-2', 'renderables' => [['type' => 'Text', 'identifier' => 'address.city']]],
        ]];
        $this->expectException(UnsupportedFormConfiguration::class);
        $this->expectExceptionCode(1796050011);

        (new FormSupport())->assertSupported($definition, self::PROTOTYPE);
    }

    /**
     * @return iterable<string, array{mixed, int|null}>
     */
    public static function pages(): iterable
    {
        $page = static fn (string $identifier, string $field, string $type = 'Page'): array => ['type' => $type, 'identifier' => $identifier, 'renderables' => [['type' => 'Text', 'identifier' => $field]]];
        yield 'three pages' => [[$page('page-1', 'name'), $page('page-2', 'city'), $page('page-3', 'message')], null];
        yield 'no page' => [[], 1796050002];
        yield 'pages by key' => [['first' => $page('page-1', 'name')], 1796050002];
        yield 'a summary page' => [[$page('page-1', 'name'), $page('summary', 'city', 'SummaryPage')], 1796050012];
        yield 'an element instead of a page' => [[['type' => 'Text', 'identifier' => 'name']], 1796050012];
        yield 'an unsupported element on a later page' => [[$page('page-1', 'name'), ['type' => 'Page', 'identifier' => 'page-2', 'renderables' => [['type' => 'Checkbox', 'identifier' => 'consent']]]], 1796050006];
    }

    #[Test]
    #[DataProvider('pages')]
    public function aFormIsAListOfPages(mixed $pages, ?int $code): void
    {
        if ($code === null) {
            $this->expectNotToPerformAssertions();
        } else {
            $this->expectException(UnsupportedFormConfiguration::class);
            $this->expectExceptionCode($code);
        }

        (new FormSupport())->assertSupported(['renderables' => $pages], self::PROTOTYPE);
    }
}
