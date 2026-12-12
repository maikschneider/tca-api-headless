<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Form;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Information\Typo3Version;

/**
 * Variants and their conditions, evaluated natively, and what the API adds
 * before the finishers run: earlier pages are validated again, values of
 * disabled fields are left out and conditions must not depend on them.
 *
 * Form 1632 has a field per condition variable and function, labelled "yes"
 * by a variant if its condition matches. Form 1633 asks for a kind (private
 * or company) and a VAT ID that is required for the country "DE" of the last
 * page; the company page is enabled for companies only, the nickname and the
 * private details (hobby) on the last page for private persons only.
 */
final class FormVariantsTest extends AbstractFormTestCase
{
    private const CONDITIONS = 1632;

    private const CONDITIONAL = 1633;

    #[Test]
    public function everyConditionVariableAndFunctionIsEvaluatedNatively(): void
    {
        $begin = $this->begin(self::CONDITIONS);

        $labels = array_column($begin['definition']['elements'], 'label', 'id');
        unset($labels['toggle']);
        self::assertSame(['c-false' => 'no'], array_diff($labels, ['yes']), 'Every condition but the false one matches.');
        self::assertCount(15, $labels);

        $second = $this->uncached($this->submit($begin, ['toggle' => 'on'] + array_fill_keys(array_keys($labels), ''), action: 'next'), 200);
        self::assertSame(
            ['c-form-values' => 'yes', 'c-get-form-value' => 'yes', 'c-step-identifier' => 'yes', 'c-step-type' => 'yes', 'secret' => 'Secret'],
            array_column($second['definition']['elements'], 'label', 'id'),
        );
    }

    #[Test]
    public function theConditionFunctionsOfTheTypo3VersionAreEvaluated(): void
    {
        $version = (new Typo3Version())->getMajorVersion();
        // TYPO3 13 offers getTSFE() (null: the API has no TypoScript frontend), TYPO3 14 locale();
        // the other version rejects the function.
        $own = $this->begin($version >= 14 ? 1644 : 1643);
        self::assertSame('yes', $own['definition']['elements'][0]['label']);

        $other = $this->request('http://localhost/_api/headless_forms/' . ($version >= 14 ? 1643 : 1644));
        self::assertSame('unsupported_form_configuration', $this->uncached($other, 501)['code']);
    }

    #[Test]
    public function aFinisherIdentifierConditionAppliesWhileThatFinisherRuns(): void
    {
        $begin = $this->begin(self::CONDITIONS);
        $fields = array_fill_keys(array_column($begin['definition']['elements'], 'id'), '');
        $second = $this->uncached($this->submit($begin, ['toggle' => 'on'] + $fields, action: 'next'), 200) + ['uid' => self::CONDITIONS];
        $completed = $this->uncached($this->submit($second, ['secret' => 'S3cretValue'] + array_fill_keys(['c-form-values', 'c-get-form-value', 'c-step-identifier', 'c-step-type'], '')), 200);

        self::assertSame('completed', $completed['status']);
        self::assertSame([['name' => 'on', 'message' => 'S3cretValue']], $this->submissions(['name', 'message']));
        $mail = (string)file_get_contents(self::MAILBOX);
        self::assertStringContainsString('Toggle', $mail);
        self::assertStringNotContainsString('S3cretValue', $mail, 'The field is disabled for the mail finisher.');
    }

    #[Test]
    public function valuesOfADisabledPageNeverReachTheFinishers(): void
    {
        $company = $this->next($this->begin(self::CONDITIONAL), ['kind' => 'company', 'vat' => '']);
        self::assertSame('page-company', $company['definition']['step']['id']);
        $details = $this->next($company, ['company' => 'ACME']);
        $company = $this->back($details, ['country' => '']);
        $kind = $this->back($company, ['company' => 'ACME']);
        self::assertSame(['kind' => 'company', 'vat' => ''], $kind['values']);

        $details = $this->next($kind, ['kind' => 'private', 'vat' => '']);
        self::assertSame('page-details', $details['definition']['step']['id'], 'The company page is skipped.');
        $completed = $this->uncached($this->submit($details, ['country' => 'AT', 'nickname' => 'Nick', 'hobby' => ['name' => 'Chess']]), 200);

        self::assertSame('completed', $completed['status']);
        self::assertSame([['name' => 'private', 'topic' => '', 'message' => 'Nick']], $this->submissions(['name', 'topic', 'message']));
        self::assertSame(['Conditional probe [{company}|Nick|Chess]'], $this->mails());
    }

    #[Test]
    public function valuesOfDisabledFieldsAndSectionsNeverReachTheFinishers(): void
    {
        $details = $this->next($this->begin(self::CONDITIONAL), ['kind' => 'private', 'vat' => '']);
        $kind = $this->back($details, ['country' => 'AT', 'nickname' => 'Nick', 'hobby' => ['name' => 'Chess']]);
        $company = $this->next($kind, ['kind' => 'company', 'vat' => '']);
        $details = $this->next($company, ['company' => 'ACME']);
        self::assertSame(['country', 'phone'], array_column($details['definition']['elements'], 'id'));

        $completed = $this->uncached($this->submit($details, ['country' => 'AT']), 200);

        self::assertSame('completed', $completed['status']);
        self::assertSame([['name' => 'company', 'topic' => 'ACME', 'message' => null]], $this->submissions(['name', 'topic', 'message']));
        self::assertSame(['Conditional probe [ACME|{nickname}|{hobby.name}]'], $this->mails());
    }

    #[Test]
    public function aLaterAnswerThatInvalidatesAnEarlierPageOpensItAgain(): void
    {
        $details = $this->next($this->begin(self::CONDITIONAL), ['kind' => 'private', 'vat' => '']);
        $reopened = $this->uncached($this->submit($details, ['country' => 'DE', 'nickname' => '', 'hobby' => ['name' => '']]), 422) + ['uid' => self::CONDITIONAL];

        self::assertSame('page-kind', $reopened['definition']['step']['id']);
        self::assertSame(['kind' => 'private', 'vat' => ''], $reopened['values']);
        self::assertSame([['vat']], array_column($reopened['fieldErrors'], 'path'));
        self::assertTrue($reopened['definition']['elements'][1]['required']);
        self::assertSame([['action' => 'next', 'label' => 'next Page']], $reopened['actions']);
        self::assertIsString($reopened['definition']['honeypot']);
        self::assertSame('active', $this->interactionRow($reopened['state'])['status']);
        self::assertSame(0, $this->rows(self::SUBMISSIONS));
        self::assertSame([], $this->mails());

        $details = $this->next($reopened, ['kind' => 'private', 'vat' => 'DE123']);
        self::assertSame(['country' => 'DE', 'phone' => null, 'nickname' => '', 'hobby' => ['name' => '']], $details['values']);
        $completed = $this->uncached($this->submit($details, ['country' => 'DE', 'phone' => '0351', 'nickname' => '', 'hobby' => ['name' => '']]), 200);
        self::assertSame('completed', $completed['status']);
        self::assertSame([['name' => 'private', 'email' => 'DE123']], $this->submissions(['name', 'email']));
    }

    #[Test]
    public function aConditionOnAValueOfTheSubmittedPageAppliesToItsOwnFields(): void
    {
        $details = $this->next($this->begin(self::CONDITIONAL), ['kind' => 'private', 'vat' => 'DE123']);
        $rejected = $this->uncached($this->submit($details, ['country' => 'DE']), 422) + ['uid' => self::CONDITIONAL];

        self::assertSame('page-details', $rejected['definition']['step']['id']);
        self::assertSame([['phone']], array_column($rejected['fieldErrors'], 'path'));
        self::assertTrue($rejected['definition']['elements'][1]['required']);
        self::assertSame(0, $this->rows(self::SUBMISSIONS));

        self::assertSame('completed', $this->uncached($this->submit($rejected, ['country' => 'DE', 'phone' => '0351']), 200)['status']);
    }

    #[Test]
    public function valuesOfFieldsThePageDoesNotShowAreUnknown(): void
    {
        $details = $this->next($this->begin(self::CONDITIONAL), ['kind' => 'company', 'vat' => '']);
        $details = $this->next($details, ['company' => 'ACME']);

        self::assertSame('unknown_values', $this->uncached($this->submit($details, ['country' => 'AT', 'nickname' => 'Nick']), 400)['code']);
        self::assertSame(0, $this->rows(self::SUBMISSIONS));
    }

    #[Test]
    public function aConditionOnAValueThatIsLeftOutFailsBeforeAnyEffect(): void
    {
        $second = $this->uncached($this->submit($this->begin(1634), ['a' => 'A'], action: 'next'), 200) + ['uid' => 1634];
        self::assertSame(['c'], array_column($second['definition']['elements'], 'id'));

        self::assertSame(
            ['protocolVersion' => 1, 'status' => 'error', 'code' => 'unsupported_form_configuration'],
            $this->uncached($this->submit($second, ['c' => 'C']), 501),
        );
        self::assertSame('active', $this->interactionRow($second['state'])['status']);
        self::assertSame(0, $this->rows(self::SUBMISSIONS));
    }

    #[Test]
    public function aConditionOnTheDefaultValueOfADisabledFieldFailsBeforeAnyEffect(): void
    {
        $begin = $this->begin(1645);

        self::assertSame(
            'unsupported_form_configuration',
            $this->uncached($this->submit($begin, ['toggle' => 'off']), 501)['code'],
        );
        self::assertSame(0, $this->rows(self::SUBMISSIONS));
    }

    #[Test]
    public function aConditionOnASubmittedValueOfAFieldItsPageDisabledFailsBeforeAnyEffect(): void
    {
        $begin = $this->begin(1646);
        self::assertSame(['toggle', 'x'], array_column($begin['definition']['elements'], 'id'));

        self::assertSame('unsupported_form_configuration', $this->uncached($this->submit($begin, ['toggle' => 'on', 'x' => 'X']), 501)['code']);
        self::assertSame(0, $this->rows(self::SUBMISSIONS));

        self::assertSame('completed', $this->uncached($this->submit($begin, ['toggle' => '', 'x' => 'X']), 200)['status'], 'X itself stays enabled.');
    }

    #[Test]
    public function aConditionOfAFinisherOnAValueThatIsLeftOutFailsBeforeAnyEffect(): void
    {
        $second = $this->uncached($this->submit($this->begin(1647), ['a' => 'A'], action: 'next'), 200) + ['uid' => 1647];

        self::assertSame('unsupported_form_configuration', $this->uncached($this->submit($second, ['toggle' => 'on', 'b' => 'B']), 501)['code']);
        self::assertSame(0, $this->rows(self::SUBMISSIONS));

        self::assertSame('completed', $this->uncached($this->submit($second, ['toggle' => '', 'b' => 'B']), 200)['status'], 'A stays enabled.');
    }

    #[Test]
    public function aVariantThatSetsTheDefaultValueOfADisabledFieldFailsBeforeAnyEffect(): void
    {
        $begin = $this->begin(1648);

        self::assertSame('unsupported_form_configuration', $this->uncached($this->submit($begin, ['toggle' => 'off']), 501)['code']);
        self::assertSame(0, $this->rows(self::SUBMISSIONS));

        self::assertSame('completed', $this->uncached($this->submit($begin, ['toggle' => 'on', 'a' => 'A']), 200)['status']);
    }

    #[Test]
    public function finisherVariantsApplyOnlyWhileTheirFinisherRuns(): void
    {
        self::assertSame('completed', $this->uncached($this->submit($this->begin(1649), []), 200)['status']);

        $mail = (string)file_get_contents(self::MAILBOX);
        self::assertStringContainsString('Receiver [BASE]', $mail);
        self::assertStringContainsString('Sender [SENDER]', $mail);
    }

    #[Test]
    public function aLaterAnswerThatMakesAnEarlierSectionInvalidOpensItsPageAgain(): void
    {
        $second = $this->next($this->begin(1650) + ['uid' => 1650], ['g' => '']);
        $rejected = $this->uncached($this->submit($second, ['country' => 'DE']), 422);

        self::assertSame('page-1', $rejected['definition']['step']['id']);
        self::assertSame(0, $this->rows(self::SUBMISSIONS));
    }

    /**
     * @return array<string, array{int}>
     */
    public static function invalidVariants(): array
    {
        return [
            'another renderer' => [1637],
            'an unknown validator' => [1638],
            'no identifier' => [1639],
            'an unknown function' => [1640],
            'a disabled first page' => [1641],
            'an option of no element' => [1642],
        ];
    }

    #[Test]
    #[DataProvider('invalidVariants')]
    public function invalidVariantsAreUnsupported(int $uid): void
    {
        $response = $this->request('http://localhost/_api/headless_forms/' . $uid);

        self::assertSame(['protocolVersion' => 1, 'status' => 'error', 'code' => 'unsupported_form_configuration'], $this->uncached($response, 501));
    }

    /**
     * A next with the values; asserts it leads on and returns the answer.
     *
     * @param array<string, mixed> $interaction
     * @param array<string, mixed> $values
     * @return array<string, mixed>
     */
    private function next(array $interaction, array $values): array
    {
        return $this->uncached($this->submit($interaction, $values, action: 'next'), 200) + ['uid' => $interaction['uid']];
    }

    /**
     * @param array<string, mixed> $interaction
     * @param array<string, mixed> $values
     * @return array<string, mixed>
     */
    private function back(array $interaction, array $values): array
    {
        return $this->uncached($this->submit($interaction, $values, action: 'back'), 200) + ['uid' => $interaction['uid']];
    }

    /**
     * @param list<string> $columns
     * @return list<array<string, mixed>>
     */
    private function submissions(array $columns): array
    {
        return $this->connection(self::SUBMISSIONS)->select($columns, self::SUBMISSIONS)->fetchAllAssociative();
    }
}
