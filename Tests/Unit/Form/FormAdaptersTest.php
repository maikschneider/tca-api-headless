<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Unit\Form;

use MaikSchneider\TcaApiHeadless\Form\FormElementAdapter;
use MaikSchneider\TcaApiHeadless\Form\FormFinisherAdapter;
use MaikSchneider\TcaApiHeadless\Form\FormSupport;
use MaikSchneider\TcaApiHeadless\Form\UnsupportedFormConfiguration;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Form\Domain\Finishers\FinisherContext;
use TYPO3\CMS\Form\Domain\Finishers\SaveToDatabaseFinisher;
use TYPO3\CMS\Form\Domain\Model\FormElements\FormElementInterface;
use TYPO3\CMS\Form\Domain\Model\FormElements\GenericFormElement;
use TYPO3\CMS\Form\Domain\Model\FormElements\Section;
use TYPO3\CMS\Form\Domain\Runtime\FormRuntime;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class FormAdaptersTest extends UnitTestCase
{
    #[Test]
    public function anElementTypeOfAnAdapterIsSupported(): void
    {
        $this->expectNotToPerformAssertions();

        (new FormSupport([self::elementAdapter('AcmeAddress')]))->assertSupported(self::form('AcmeAddress'), self::prototype(GenericFormElement::class));
    }

    #[Test]
    public function anElementTypeWithoutAdapterIsUnsupported(): void
    {
        $this->expectException(UnsupportedFormConfiguration::class);
        $this->expectExceptionCode(1796050006);

        (new FormSupport([self::elementAdapter('AcmeOther')]))->assertSupported(self::form('AcmeAddress'), self::prototype(GenericFormElement::class));
    }

    #[Test]
    public function anElementAdapterServesFieldsOnly(): void
    {
        $this->expectException(UnsupportedFormConfiguration::class);
        $this->expectExceptionCode(1796050025);

        (new FormSupport([self::elementAdapter('AcmeAddress')]))->assertSupported(self::form('AcmeAddress'), self::prototype(Section::class));
    }

    #[Test]
    public function theValueOfAnAdaptedFieldHoldsObjects(): void
    {
        $definition = self::form('AcmeAddress');
        $definition['renderables'][0]['renderables'][0]['identifier'] = 'a.b.c.d.e.f.g.h';

        $this->expectExceptionCode(1796050007);

        (new FormSupport([self::elementAdapter('AcmeAddress')]))->assertSupported($definition, self::prototype(GenericFormElement::class));
    }

    /**
     * @return iterable<string, array{list<FormElementAdapter>, int}>
     */
    public static function misconfiguredElementAdapters(): iterable
    {
        yield 'a name of other characters' => [[self::elementAdapter('Acme-Address')], 1796050901];
        yield 'a type the API supports' => [[self::elementAdapter('Text')], 1796050902];
        yield 'the type of a page' => [[self::elementAdapter('SummaryPage')], 1796050902];
        yield 'one type twice' => [[self::elementAdapter('AcmeAddress'), self::elementAdapter('AcmeAddress')], 1796050902];
    }

    /**
     * @param list<FormElementAdapter> $adapters
     */
    #[Test]
    #[DataProvider('misconfiguredElementAdapters')]
    public function aMisconfiguredElementAdapterFails(array $adapters, int $code): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionCode($code);

        (new FormSupport($adapters))->elementAdapters();
    }

    /**
     * @return iterable<string, array{list<FormFinisherAdapter>, int}>
     */
    public static function misconfiguredFinisherAdapters(): iterable
    {
        yield 'a name of other characters' => [[self::finisherAdapter('Acme Crm')], 1796050901];
        yield 'a finisher the API supports' => [[self::finisherAdapter('SaveToDatabase')], 1796050902];
        yield 'one identifier twice' => [[self::finisherAdapter('AcmeCrm'), self::finisherAdapter('AcmeCrm')], 1796050902];
    }

    /**
     * @param list<FormFinisherAdapter> $adapters
     */
    #[Test]
    #[DataProvider('misconfiguredFinisherAdapters')]
    public function aMisconfiguredFinisherAdapterFails(array $adapters, int $code): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionCode($code);

        (new FormSupport([], $adapters))->finisherAdapters();
    }

    #[Test]
    public function aFinisherOfAnAdapterIsJudgedByIt(): void
    {
        $formSupport = new FormSupport([], [self::finisherAdapter('AcmeCrm')]);
        $formSupport->assertSupported(
            ['finishers' => [['identifier' => 'AcmeCrm']], 'renderables' => [['type' => 'Page', 'identifier' => 'page-1', 'renderables' => []]]],
            ['finishersDefinition' => ['AcmeCrm' => ['implementationClassName' => SaveToDatabaseFinisher::class]]],
        );

        self::assertSame(['implementation' => SaveToDatabaseFinisher::class, 'effect' => true], array_slice((array)$formSupport->finisher('AcmeCrm'), 0, 2));
    }

    /**
     * @return array<string, mixed>
     */
    private static function form(string $type): array
    {
        return ['renderables' => [['type' => 'Page', 'identifier' => 'page-1', 'renderables' => [['type' => $type, 'identifier' => 'address']]]]];
    }

    /**
     * @return array<string, mixed>
     */
    private static function prototype(string $implementation): array
    {
        return ['formElementsDefinition' => ['AcmeAddress' => ['implementationClassName' => $implementation]]];
    }

    private static function elementAdapter(string $type): FormElementAdapter
    {
        return new class($type) implements FormElementAdapter {
            public function __construct(private readonly string $type)
            {
            }

            public function type(): string
            {
                return $this->type;
            }

            public function describe(FormElementInterface $element, FormRuntime $runtime): array
            {
                return [];
            }

            public function schema(): array
            {
                return [];
            }

            public function valueSchema(): array
            {
                return ['type' => 'object'];
            }

            public function value(mixed $value): mixed
            {
                return $value;
            }

            public function argument(mixed $value, array $element): mixed
            {
                return $value;
            }
        };
    }

    private static function finisherAdapter(string $identifier): FormFinisherAdapter
    {
        return new class($identifier) implements FormFinisherAdapter {
            public function __construct(private readonly string $identifier)
            {
            }

            public function identifier(): string
            {
                return $this->identifier;
            }

            public function implementation(): string
            {
                return SaveToDatabaseFinisher::class;
            }

            public function hasEffect(): bool
            {
                return true;
            }

            public function result(FinisherContext $finisherContext): ?array
            {
                return null;
            }

            public function resultSchema(): ?array
            {
                return null;
            }
        };
    }
}
