<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Form;

use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;

/**
 * Forms of more than one page: the application form 1620 asks for a name,
 * a city and a message on the pages "step-person", "step-place" and
 * "step-message"; the page "step-skipped" between the last two is disabled.
 */
final class FormStepsTest extends AbstractFormTestCase
{
    private const FORM = 1620;

    #[Test]
    public function aFormBeginsAtItsFirstPageAndOffersTheNextOne(): void
    {
        $begin = $this->begin(self::FORM);

        self::assertSame(['id' => 'step-person', 'type' => 'Page', 'position' => 0, 'label' => 'About you'], $begin['definition']['step']);
        self::assertSame(['name'], array_column($begin['definition']['elements'], 'id'));
        self::assertSame(['name' => null], $begin['values']);
        self::assertSame([['action' => 'next', 'label' => 'Continue']], $begin['actions']);
        self::assertIsString($begin['definition']['honeypot']);
    }

    #[Test]
    public function anInvalidNextStaysOnThePageWithoutAnyEffect(): void
    {
        $rejected = $this->uncached($this->next($this->begin(self::FORM), ['name' => '']), 422);

        self::assertSame('step-person', $rejected['definition']['step']['id']);
        self::assertSame(2, $rejected['revision']);
        self::assertSame([['name']], array_column($rejected['fieldErrors'], 'path'));
        self::assertSame([['action' => 'next', 'label' => 'Continue']], $rejected['actions']);
        $this->assertNothingRan();
    }

    #[Test]
    public function aValidNextLeadsToTheNextEnabledPage(): void
    {
        $place = $this->uncached($this->next($this->begin(self::FORM), ['name' => 'Jane']), 200);

        self::assertSame('active', $place['status']);
        self::assertSame(2, $place['revision']);
        self::assertSame(['id' => 'step-place', 'type' => 'Page', 'position' => 1, 'label' => 'Where you live'], $place['definition']['step']);
        self::assertSame(['city'], array_column($place['definition']['elements'], 'id'));
        self::assertSame(['city' => null], $place['values']);
        self::assertSame([], $place['fieldErrors']);
        self::assertSame([['action' => 'back', 'label' => 'Go back'], ['action' => 'next', 'label' => 'Continue']], $place['actions']);

        $last = $this->uncached($this->next($place + ['uid' => self::FORM], ['city' => 'Dresden']), 200);
        self::assertSame(['id' => 'step-message', 'type' => 'Page', 'position' => 3, 'label' => 'Your message'], $last['definition']['step']);
        self::assertSame([['action' => 'back', 'label' => 'Go back'], ['action' => 'submit', 'label' => 'Apply']], $last['actions']);
        $this->assertNothingRan();
    }

    #[Test]
    public function backNeedsNoValidValuesAndKeepsTheValuesOfEveryPage(): void
    {
        $place = $this->uncached($this->next($this->begin(self::FORM), ['name' => 'Jane']), 200) + ['uid' => self::FORM];
        $person = $this->uncached($this->submit($place, ['city' => ''], action: 'back'), 200) + ['uid' => self::FORM];

        self::assertSame('step-person', $person['definition']['step']['id']);
        self::assertSame(['name' => 'Jane'], $person['values']);
        self::assertSame([], $person['fieldErrors']);

        $place = $this->uncached($this->next($person, ['name' => 'Janet']), 200) + ['uid' => self::FORM];
        self::assertSame(['city' => ''], $place['values'], 'The value sent with back is kept, not validated.');
        $last = $this->uncached($this->next($place, ['city' => 'Dresden']), 200) + ['uid' => self::FORM];
        $place = $this->uncached($this->submit($last, ['message' => 'Hi'], action: 'back'), 200);
        self::assertSame('step-place', $place['definition']['step']['id'], 'Back skips the disabled page.');
        self::assertSame(['city' => 'Dresden'], $place['values']);
        $this->assertNothingRan();
    }

    #[Test]
    public function onlyTheFinalSubmitRunsTheFinishersWithTheValuesOfAllPages(): void
    {
        $last = $this->walkToTheLastPage();
        $this->assertNothingRan();

        $rejected = $this->uncached($this->submit($last, ['message' => 'Hi']), 422) + ['uid' => self::FORM];
        self::assertSame('step-message', $rejected['definition']['step']['id']);
        $this->assertNothingRan();

        $completed = $this->uncached($this->submit($rejected, ['message' => 'Hello there']), 200);
        self::assertSame('completed', $completed['status']);
        self::assertSame('Application received.', self::plain($completed['completion']['message']));
        $row = $this->connection(self::SUBMISSIONS)->select(['name', 'topic', 'message'], self::SUBMISSIONS)->fetchAllAssociative();
        self::assertSame([['name' => 'Jane', 'topic' => 'Dresden', 'message' => 'Hello there']], $row);
    }

    #[Test]
    public function onlyTheActionsOfThePageAreAccepted(): void
    {
        $begin = $this->begin(self::FORM);
        foreach (['submit', 'back'] as $action) {
            self::assertSame(
                ['protocolVersion' => 1, 'status' => 'error', 'code' => 'action_not_allowed'],
                $this->uncached($this->submit($begin, ['name' => 'Jane'], action: $action), 409),
            );
        }
        $last = $this->walkToTheLastPage();
        self::assertSame('action_not_allowed', $this->uncached($this->next($last, ['message' => 'Hello there']), 409)['code']);

        self::assertSame(1, (int)$this->interactionRow($begin['state'])['revision']);
        $this->assertNothingRan();
    }

    #[Test]
    public function valuesOfAnotherPageAreUnknown(): void
    {
        self::assertSame('unknown_values', $this->uncached($this->next($this->begin(self::FORM), ['name' => 'Jane', 'city' => 'Dresden']), 400)['code']);
        $this->assertNothingRan();
    }

    #[Test]
    public function resumeAndRetriesAnswerWithTheStoredPage(): void
    {
        $begin = $this->begin(self::FORM);
        $place = $this->uncached($this->next($begin, ['name' => 'Jane'], 'attempt-0001'), 200);

        self::assertSame($place, $this->uncached($this->resume(self::FORM, $begin['state']), 200));
        self::assertSame($place, $this->uncached($this->next($begin, ['name' => 'Jane'], 'attempt-0001'), 200));
        self::assertSame('request_id_conflict', $this->uncached($this->next($begin, ['name' => 'Janet'], 'attempt-0001'), 409)['code']);
        self::assertSame('revision_conflict', $this->uncached($this->next($begin, ['name' => 'Jane']), 409)['code']);
        self::assertSame(2, (int)$this->interactionRow($begin['state'])['revision']);
        $this->assertNothingRan();
    }

    #[Test]
    public function everyPageHasAHoneypotThatRejectsItsSubmission(): void
    {
        $place = $this->uncached($this->next($this->begin(self::FORM), ['name' => 'Jane']), 200) + ['uid' => self::FORM];
        $honeypot = $place['definition']['honeypot'];
        self::assertIsString($honeypot);
        self::assertArrayNotHasKey($honeypot, $place['values']);

        $rejected = $this->uncached($this->next($place, ['city' => 'Dresden', $honeypot => 'spam']), 422);
        self::assertSame('step-place', $rejected['definition']['step']['id']);
        self::assertSame([], $rejected['fieldErrors']);
        self::assertCount(1, $rejected['formErrors']);
        $this->assertNothingRan();
    }

    #[Test]
    public function aNextThatWouldEndTheFormStaysOnThePage(): void
    {
        $begin = $this->begin(1627);
        $again = $this->uncached($this->next($begin, ['name' => 'Jane']), 200);

        self::assertSame('page-1', $again['definition']['step']['id']);
        self::assertSame(['name' => 'Jane'], $again['values']);
        self::assertSame('active', $this->interactionRow($begin['state'])['status']);
        $this->assertNothingRan();
    }

    #[Test]
    public function aFormThatLostThePageOfTheInteractionConflicts(): void
    {
        $place = $this->uncached($this->next($this->begin(self::FORM), ['name' => 'Jane']), 200) + ['uid' => self::FORM];
        $flexForm = (string)$this->connection('tt_content')->select(['pi_flexform'], 'tt_content', ['uid' => self::FORM])->fetchOne();
        $this->connection('tt_content')->update('tt_content', ['pi_flexform' => str_replace('probe-steps.form.yaml', 'contact.form.yaml', $flexForm)], ['uid' => self::FORM]);

        self::assertSame('definition_changed', $this->uncached($this->next($place, ['city' => 'Dresden']), 409)['code']);
        $this->assertNothingRan();
    }

    /**
     * @param array<string, mixed> $interaction
     * @param array<string, mixed> $values
     */
    private function next(array $interaction, array $values, ?string $requestId = null): ResponseInterface
    {
        return $this->submit($interaction + ['uid' => self::FORM], $values, $requestId, action: 'next');
    }

    /**
     * @return array<string, mixed>
     */
    private function walkToTheLastPage(): array
    {
        $place = $this->uncached($this->next($this->begin(self::FORM), ['name' => 'Jane']), 200);

        return $this->uncached($this->next($place, ['city' => 'Dresden']), 200) + ['uid' => self::FORM];
    }

    private function assertNothingRan(): void
    {
        self::assertSame(0, $this->rows(self::SUBMISSIONS));
        self::assertSame([], $this->mails());
    }
}
