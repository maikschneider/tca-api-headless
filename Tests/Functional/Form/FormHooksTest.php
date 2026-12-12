<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Form;

use MaikSchneider\TcaApiHeadless\Tests\Functional\Form\Fixture\HookProbe;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Information\Typo3Version;

/**
 * The frontend hooks of EXT:form 13 and its events of TYPO3 14 run as in the
 * native frontend. Form 1635 (HookProbe) asks for a name on its first page
 * and a city on its second: the hooks rename the form, label the submit
 * button, give the city a placeholder, write the name in capitals and, on
 * TYPO3 14, prefix the mail subject.
 */
final class FormHooksTest extends AbstractFormTestCase
{
    private const FORM = 1635;

    protected function setUp(): void
    {
        parent::setUp();
        HookProbe::$calls = [];
    }

    #[Test]
    public function everyHookOrEventRunsAndTakesEffect(): void
    {
        $begin = $this->begin(self::FORM);
        self::assertSame('Loaded', $begin['definition']['label']);

        $second = $this->uncached($this->submit($begin, ['hook-name' => 'jane'], action: 'next'), 200) + ['uid' => self::FORM];
        self::assertSame('Added', $second['definition']['elements'][0]['placeholder']);
        self::assertSame([['action' => 'back', 'label' => 'previous Page'], ['action' => 'submit', 'label' => 'Built']], $second['actions']);

        $back = $this->uncached($this->submit($second, ['hook-city' => ''], action: 'back'), 200);
        self::assertSame(['hook-name' => 'JANE'], $back['values']);

        $completed = $this->uncached($this->submit($this->walk(), ['hook-city' => 'Dresden']), 200);
        self::assertSame('completed', $completed['status']);
        self::assertSame([['name' => 'JANE', 'topic' => 'Dresden']], $this->connection(self::SUBMISSIONS)->select(['name', 'topic'], self::SUBMISSIONS, ['name' => 'JANE'])->fetchAllAssociative());

        $calls = array_keys(HookProbe::$calls);
        sort($calls);
        if ((new Typo3Version())->getMajorVersion() >= 14) {
            self::assertSame(['Hooked: Probe from JANE'], $this->mails());
            self::assertSame([
                'AfterCurrentPageIsResolved',
                'AfterFormDefinitionLoaded',
                'AfterFormIsBuilt',
                'BeforeEmailFinisherInitialized',
                'BeforeRenderableIsAddedToForm',
                'BeforeRenderableIsRemovedFromForm',
                'BeforeRenderableIsRendered',
                'BeforeRenderableIsValidated',
                'afterFormStateInitialized',
            ], $calls);
        } else {
            self::assertSame(['Probe from JANE'], $this->mails());
            self::assertSame([
                'AfterFormDefinitionLoaded',
                'afterBuildingFinished',
                'afterFormStateInitialized',
                'afterInitializeCurrentPage',
                'afterSubmit',
                'beforeRemoveFromParentRenderable',
                'beforeRendering',
                'initializeFormElement',
            ], $calls);
        }
    }

    #[Test]
    public function anElementAHookAddsMustBeSupported(): void
    {
        $response = $this->request('http://localhost/_api/headless_forms/1636');

        self::assertSame('unsupported_form_configuration', $this->uncached($response, 501)['code']);
    }

    #[Test]
    public function aSummaryPageAHookAddsAnElementToIsUnsupported(): void
    {
        $response = $this->request('http://localhost/_api/headless_forms/1661');

        self::assertSame('unsupported_form_configuration', $this->uncached($response, 501)['code']);
    }

    /**
     * A new interaction at its second page.
     *
     * @return array<string, mixed>
     */
    private function walk(): array
    {
        return $this->uncached($this->submit($this->begin(self::FORM), ['hook-name' => 'jane'], action: 'next'), 200) + ['uid' => self::FORM];
    }
}
