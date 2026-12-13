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

    /**
     * @return iterable<string, array{array<string, mixed>, array<string, mixed>, bool}>
     */
    public static function embeddedContentElements(): iterable
    {
        $element = static fn (mixed $uid): array => ['renderables' => [['type' => 'Page', 'identifier' => 'page-1', 'renderables' => [['type' => 'ContentElement', 'identifier' => 'note', 'properties' => ['contentElementUid' => $uid]]]]]];
        $confirmation = static fn (mixed $uid): array => [['identifier' => 'Confirmation', 'options' => ['contentElementUid' => $uid]]];

        yield 'another content element' => [$element(5), [], false];
        yield 'none' => [$element(''), [], false];
        yield 'the form' => [$element(7), [], true];
        yield 'the form as a string' => [$element('7'), [], true];
        yield 'the translation of the form' => [$element(8), [], true];
        yield 'the form in a variant' => [['variants' => [['identifier' => 'v', 'condition' => 'true', 'finishers' => $confirmation(7)]]], [], true];
        yield 'the form in a finisher of the prototype' => [[], ['formElementsDefinition' => ['Form' => ['finishers' => $confirmation(7)]]], true];
        yield 'the form in a variant of the prototype' => [[], ['formElementsDefinition' => ['Form' => ['variants' => [['identifier' => 'v', 'condition' => 'true', 'finishers' => $confirmation(7)]]]]], true];
        yield 'the form in a variant of an element type' => [[], ['formElementsDefinition' => ['ContentElement' => ['variants' => [['identifier' => 'v', 'condition' => 'true', 'properties' => ['contentElementUid' => 7]]]]]], true];
        yield 'the form in the options of a finisher definition' => [[], ['finishersDefinition' => ['Confirmation' => ['options' => ['contentElementUid' => 7]]]], true];
    }

    /**
     * @param array<string, mixed> $definition
     * @param array<string, mixed> $prototype
     */
    #[Test]
    #[DataProvider('embeddedContentElements')]
    public function aFormMustNotShowItself(array $definition, array $prototype, bool $rejected): void
    {
        if ($rejected) {
            $this->expectExceptionCode(1796050022);
        } else {
            $this->expectNotToPerformAssertions();
        }

        FormSupport::assertNoSelfEmbedding($definition, $prototype, [7, 8]);
    }

    #[Test]
    public function aVariantOfThePrototypeThatReplacesTheFinishersBySupportedOnesIsSupported(): void
    {
        $this->expectNotToPerformAssertions();
        $prototype = self::PROTOTYPE;
        $prototype['formElementsDefinition']['Form']['variants'] = [
            ['identifier' => 'label-only', 'condition' => 'true', 'label' => 'Other label'],
            ['identifier' => 'replace-finishers', 'condition' => 'true', 'finishers' => [['identifier' => 'SaveToDatabase']]],
        ];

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
    public function anAdvancedPasswordLeavesALevelForItsConfirmation(): void
    {
        $page = static fn (string $identifier): array => ['renderables' => [['type' => 'Page', 'identifier' => 'page-1', 'renderables' => [['type' => 'AdvancedPassword', 'identifier' => $identifier]]]]];
        (new FormSupport())->assertSupported($page('a.b.c.d.e.f.g'), self::PROTOTYPE);

        $this->expectException(UnsupportedFormConfiguration::class);
        $this->expectExceptionCode(1796050007);

        (new FormSupport())->assertSupported($page('a.b.c.d.e.f.g.h'), self::PROTOTYPE);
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
        yield 'a summary page' => [[$page('page-1', 'name'), ['type' => 'SummaryPage', 'identifier' => 'summary']], null];
        yield 'a summary page with elements' => [[$page('page-1', 'name'), $page('summary', 'city', 'SummaryPage')], 1796050020];
        yield 'another page type' => [[$page('page-1', 'name'), $page('custom', 'city', 'CustomPage')], 1796050012];
        yield 'an element instead of a page' => [[['type' => 'Text', 'identifier' => 'name']], 1796050012];
        yield 'an unsupported element on a later page' => [[$page('page-1', 'name'), ['type' => 'Page', 'identifier' => 'page-2', 'renderables' => [['type' => 'FileUpload', 'identifier' => 'note']]]], 1796050006];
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

    /**
     * @return iterable<string, array{string, mixed, int|null}>
     */
    public static function variants(): iterable
    {
        $label = ['identifier' => 'other-label', 'condition' => 'true', 'label' => 'Other'];
        yield 'a label of an element' => ['element', [$label], null];
        yield 'a page enabled by a condition' => ['page', [['identifier' => 'on', 'condition' => 'true', 'renderingOptions' => ['enabled' => true]]], null];
        yield 'a known validator' => ['element', [['identifier' => 'required', 'condition' => 'true', 'validators' => [['identifier' => 'NotEmpty']]]], null];
        yield 'a variant of a type the form does not use' => ['Checkbox', [['identifier' => 'other', 'condition' => 'true', 'type' => 'Text']], null];
        yield 'variants that are no list' => ['element', 'other-label', 1796050017];
        yield 'no identifier' => ['element', [['condition' => 'true', 'label' => 'Other']], 1796050014];
        yield 'an identifier that is no string' => ['element', [['identifier' => true, 'condition' => 'true', 'label' => 'Other']], 1796050014];
        yield 'a condition that is no string and never matches' => ['element', [['identifier' => 'other-label', 'condition' => true, 'label' => 'Other']], null];
        yield 'another type' => ['element', [['identifier' => 'other', 'condition' => 'true', 'type' => 'Checkbox']], 1796050015];
        yield 'finishers of an element' => ['element', [['identifier' => 'other', 'condition' => 'true', 'finishers' => []]], 1796050015];
        yield 'another renderer' => ['form', [['identifier' => 'other', 'condition' => 'true', 'rendererClassName' => 'Other']], 1796050015];
        yield 'no finishers' => ['form', [['identifier' => 'other', 'condition' => 'true', 'finishers' => []]], null];
        yield 'supported finishers' => ['form', [['identifier' => 'other', 'condition' => 'true', 'finishers' => [['identifier' => 'SaveToDatabase', 'options' => []]]]], null];
        yield 'an unsupported finisher' => ['form', [['identifier' => 'other', 'condition' => 'true', 'finishers' => [['identifier' => 'SaveToDatabase'], ['identifier' => 'DeleteUploads']]]], 1796050003];
        yield 'an unknown finisher' => ['form', [['identifier' => 'other', 'condition' => 'true', 'finishers' => [['identifier' => 'Unknown']]]], 1796050003];
        yield 'a finisher without identifier' => ['form', [['identifier' => 'other', 'condition' => 'true', 'finishers' => [['options' => []]]]], 1796050003];
        yield 'finishers that are no list' => ['form', [['identifier' => 'other', 'condition' => 'true', 'finishers' => 'SaveToDatabase']], 1796050021];
        yield 'an unsupported finisher of a nested variant' => ['form', [['identifier' => 'outer', 'condition' => 'true', 'variants' => [['identifier' => 'inner', 'condition' => 'true', 'finishers' => [['identifier' => 'DeleteUploads']]]]]], 1796050003];
        yield 'an unknown option of a nested variant' => ['element', [['identifier' => 'outer', 'condition' => 'true', 'variants' => [['identifier' => 'inner', 'condition' => 'true', 'type' => 'Checkbox']]]], 1796050015];
        yield 'an unknown validator' => ['element', [['identifier' => 'required', 'condition' => 'true', 'validators' => [['identifier' => 'Unknown']]]], 1796050016];
        yield 'another type by the type of the element' => ['Text', [['identifier' => 'other', 'condition' => 'true', 'type' => 'Checkbox']], 1796050015];
        yield 'supported finishers by the prototype of the form' => ['Form', [['identifier' => 'other', 'condition' => 'true', 'finishers' => [['identifier' => 'SaveToDatabase']]]], null];
        yield 'an unsupported finisher by the prototype of the form' => ['Form', [['identifier' => 'other', 'condition' => 'true', 'finishers' => [['identifier' => 'DeleteUploads']]]], 1796050003];
    }

    /**
     * Every variant is checked before anything is bound, wherever it is defined.
     *
     * @param string $owner "form", "page", "element" or a type of the prototype
     */
    #[Test]
    #[DataProvider('variants')]
    public function variantsSetWhatEXTFormAllows(string $owner, mixed $variants, ?int $code): void
    {
        $definition = self::DEFINITION;
        $prototype = self::PROTOTYPE + ['validatorsDefinition' => ['NotEmpty' => ['implementationClassName' => 'NotEmpty']]];
        $prototype['finishersDefinition']['DeleteUploads'] = ['implementationClassName' => DeleteUploadsFinisher::class];
        match ($owner) {
            'form' => $definition['variants'] = $variants,
            'page' => $definition['renderables'][0]['variants'] = $variants,
            'element' => $definition['renderables'][0]['renderables'][0]['variants'] = $variants,
            default => $prototype['formElementsDefinition'][$owner]['variants'] = $variants,
        };
        if ($code === null) {
            $this->expectNotToPerformAssertions();
        } else {
            $this->expectException(UnsupportedFormConfiguration::class);
            $this->expectExceptionCode($code);
        }

        (new FormSupport())->assertSupported($definition, $prototype);
    }
}
