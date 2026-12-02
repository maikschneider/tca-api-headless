<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Unit\Form;

use MaikSchneider\TcaApiHeadless\Form\FormSupport;
use MaikSchneider\TcaApiHeadless\Form\UnsupportedFormConfiguration;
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
}
