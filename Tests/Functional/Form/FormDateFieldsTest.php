<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Form;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Information\Typo3Version;

/**
 * Date and DatePicker fields of the appointment form (tt_content 1656): a
 * Date is YYYY-MM-DD like the native date input sends it, a DatePicker a
 * string in its dateFormat (plus " H:i" with time selectors), and the API
 * answers like the form rendered and submitted in the frontend. No value is
 * converted between time zones.
 */
// EXT:form deprecates the DatePicker element and its view helpers in TYPO3 14.
#[IgnoreDeprecations]
final class FormDateFieldsTest extends AbstractFormTestCase
{
    private const VALID = ['birthday' => '1990-05-17', 'visit' => '2027-03-28', 'pickup' => '15.06.2027', 'delivery' => '2027-02-03 04:05'];

    private const FORM_ID = 'probe-dates-1656';

    protected const NATIVE_TYPOSCRIPT = 'EXT:tca_api_headless/Tests/Functional/Fixtures/TypoScript/form-dates.typoscript';

    private const FIELD_NAME = 'tx_form_formframework[' . self::FORM_ID . '][%s]';

    private string $timeZone;

    protected function setUp(): void
    {
        parent::setUp();
        $this->timeZone = date_default_timezone_get();
    }

    protected function tearDown(): void
    {
        date_default_timezone_set($this->timeZone);
        parent::tearDown();
    }

    #[Test]
    public function theFieldsAreTypedElementsWithTheirDefaults(): void
    {
        $response = $this->request('http://localhost/_api/headless_forms/1656');
        $data = $this->uncached($response, 200);
        $this->assertMatchesSchema($this->openApiDocument('main'), 'HeadlessFormsInteraction', $response);

        // TYPO3 14 resolves a relative min attribute before rendering; for TYPO3 13 it is no date.
        $today = (new Typo3Version())->getMajorVersion() >= 14 ? date('Y-m-d') : null;
        self::assertSame([
            ['id' => 'birthday', 'type' => 'Date', 'label' => 'Birthday', 'description' => null, 'required' => true, 'valuePath' => ['birthday'], 'minimum' => '1900-01-01', 'maximum' => '2026-12-31', 'step' => '1'],
            ['id' => 'visit', 'type' => 'Date', 'label' => 'Visit', 'description' => null, 'required' => true, 'valuePath' => ['visit'], 'minimum' => $today, 'maximum' => null, 'step' => null],
            ['id' => 'pickup', 'type' => 'DatePicker', 'label' => 'Pick-up', 'description' => null, 'required' => true, 'valuePath' => ['pickup'], 'format' => 'd.m.Y', 'placeholder' => 'd.m.Y'],
            ['id' => 'delivery', 'type' => 'DatePicker', 'label' => 'Delivery', 'description' => null, 'required' => false, 'valuePath' => ['delivery'], 'format' => 'Y-m-d H:i', 'placeholder' => 'YYYY-MM-DD'],
        ], $data['definition']['elements']);
        self::assertSame(['birthday' => null, 'visit' => '2027-03-28', 'pickup' => null, 'delivery' => '2027-01-15 10:30'], $data['values'], 'the default value and the initial date');
    }

    #[Test]
    public function theNativeFormRendersTheSameInputs(): void
    {
        $api = $this->begin(1656);
        $elements = array_column($api['definition']['elements'], null, 'id');
        [$xpath] = $this->nativePage(self::FORM_ID);
        $input = static fn (string $name): \DOMElement => self::element($xpath, sprintf('//*[@name="%s"]', sprintf(self::FIELD_NAME, $name)));

        $birthday = $input('birthday');
        self::assertSame(['date', '1900-01-01', '2026-12-31', '1'], [$birthday->getAttribute('type'), $birthday->getAttribute('min'), $birthday->getAttribute('max'), $birthday->getAttribute('step')]);
        self::assertSame($api['values']['visit'], $input('visit')->getAttribute('value'));
        self::assertSame($elements['pickup']['placeholder'], $input('pickup][date')->getAttribute('placeholder'));
        self::assertSame('d.m.Y', $input('pickup][dateFormat')->getAttribute('value'));
        self::assertSame($elements['delivery']['placeholder'], $input('delivery][date')->getAttribute('placeholder'));
        $selected = static fn (string $name): string => self::element($xpath, sprintf('//select[@name="%s"]/option[@selected]', sprintf(self::FIELD_NAME, $name)))->getAttribute('value');
        self::assertSame($api['values']['delivery'], sprintf('%s %s:%s', $input('delivery][date')->getAttribute('value'), $selected('delivery][hour'), $selected('delivery][minute')));
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function nativeCases(): iterable
    {
        yield 'valid values' => [[]];
        yield 'the last day of the range' => [['birthday' => '2026-12-31']];
        yield 'a birthday after the range' => [['birthday' => '2027-01-01']];
        yield 'a birthday before the range' => [['birthday' => '1899-12-31']];
        yield 'no birthday' => [['birthday' => '']];
        yield 'no visit' => [['visit' => '']];
        yield 'a pick-up out of range' => [['pickup' => '31.12.2026']];
        yield 'no pick-up' => [['pickup' => '']];
        yield 'no delivery' => [['delivery' => '']];
    }

    /**
     * @param array<string, string> $change
     */
    #[Test]
    #[DataProvider('nativeCases')]
    public function theApiAnswersLikeTheNativeForm(array $change): void
    {
        $values = array_replace(self::VALID, $change);
        $native = $this->nativeSubmit(self::FORM_ID, self::nativeValues($values));
        $nativeRows = $this->submissions();
        $this->connection(self::SUBMISSIONS)->truncate(self::SUBMISSIONS);

        $response = $this->submit($this->begin(1656), $values);

        $completed = str_contains((string)$native->document->textContent, 'See you then.');
        self::assertSame($completed ? 200 : 422, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame($nativeRows, $this->submissions(), 'the finishers get the same values');
        if ($completed) {
            self::assertNotSame([], $nativeRows);

            return;
        }
        $data = $this->json($response);
        self::assertSame(self::nativeErrors($native), array_column($data['fieldErrors'], 'message'));
        self::assertSame(self::nativeValuesShown($native), $data['values'], 'the values the native inputs show');
        self::assertSame(array_filter($values), array_filter($data['values']), 'the dates are answered as they were sent');
    }

    #[Test]
    public function theValuesReachTheFinishersAsTheyWereSent(): void
    {
        $data = $this->uncached($this->submit($this->begin(1656), self::VALID), 200);

        self::assertSame('See you then.', self::plain($data['completion']['message']));
        self::assertSame([['name' => '1990-05-17', 'email' => '2027-03-28', 'topic' => '2027-06-15', 'message' => '2027-02-03 04:05']], $this->submissions());
    }

    /**
     * Days around daylight saving time changes in time zones far from UTC,
     * one of them changing at midnight.
     *
     * @return iterable<string, array{string, string}>
     */
    public static function timeZones(): iterable
    {
        foreach (['Pacific/Kiritimati', 'Pacific/Pago_Pago', 'Europe/Berlin', 'America/Santiago'] as $timeZone) {
            foreach (['2026-03-29', '2026-10-25', '2026-04-05', '2026-09-06'] as $date) {
                yield $timeZone . ' ' . $date => [$timeZone, $date];
            }
        }
    }

    #[Test]
    #[DataProvider('timeZones')]
    public function aDateNeverShiftsADay(string $timeZone, string $date): void
    {
        date_default_timezone_set($timeZone);
        $pickup = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        self::assertInstanceOf(\DateTimeImmutable::class, $pickup);
        $values = ['birthday' => $date, 'visit' => $date, 'pickup' => $pickup->modify('+1 year')->format('d.m.Y'), 'delivery' => $date . ' 12:00'];

        $rejected = $this->uncached($this->submit($this->begin(1656), ['birthday' => '1899-12-31'] + $values), 422);
        self::assertSame(['birthday' => '1899-12-31'] + $values, $rejected['values'], 'the values are rendered again as they were sent');

        $this->uncached($this->submit($rejected + ['uid' => 1656], $values), 200);
        self::assertSame([['name' => $date, 'email' => $date, 'topic' => $pickup->modify('+1 year')->format('Y-m-d'), 'message' => $date . ' 12:00']], $this->submissions());
    }

    #[Test]
    public function theLabelsAndMessagesAreLocalizedButNotTheValues(): void
    {
        $values = ['birthday' => '2027-01-01'] + self::VALID;
        $native = $this->nativeSubmit(self::FORM_ID, self::nativeValues($values), 'http://localhost/de/formularproben');

        $data = $this->uncached($this->submit($this->begin(1656, 'http://localhost/de'), $values, base: 'http://localhost/de'), 422);

        $elements = array_column($data['definition']['elements'], null, 'id');
        self::assertSame('Geburtstag', $elements['birthday']['label']);
        self::assertSame('JJJJ-MM-TT', $elements['delivery']['placeholder']);
        self::assertSame('Y-m-d H:i', $elements['delivery']['format']);
        self::assertSame([['path' => ['birthday'], 'code' => '1521293686', 'message' => 'Geboren spätestens am 2026-12-31']], $data['fieldErrors']);
        self::assertSame(self::nativeErrors($native), array_column($data['fieldErrors'], 'message'));
        self::assertSame($values, $data['values']);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function invalidValues(): iterable
    {
        yield 'a day that does not exist' => [['birthday' => '2026-02-30']];
        yield 'no leading zeros' => [['birthday' => '2026-2-3']];
        yield 'a date and time' => [['visit' => '2027-03-28T00:00:00Z']];
        yield 'a date in another format' => [['visit' => '28.03.2027']];
        yield 'a word' => [['visit' => 'today']];
        yield 'a list' => [['visit' => ['2027-03-28']]];
        yield 'a DatePicker date that does not exist' => [['pickup' => '31.06.2027']];
        yield 'a DatePicker date in another format' => [['pickup' => '2027-06-15']];
        yield 'a DatePicker date without its time' => [['delivery' => '2027-02-03']];
        yield 'a time that does not exist' => [['delivery' => '2027-02-03 25:00']];
        yield 'the parts of the native inputs' => [['delivery' => ['date' => '2027-02-03', 'dateFormat' => 'Y-m-d']]];
        yield 'a NUL byte' => [['visit' => "2027-03-28\0"]];
    }

    /**
     * @param array<string, mixed> $change
     */
    #[Test]
    #[DataProvider('invalidValues')]
    public function valuesThatAreNoDateInTheFormatAreRejected(array $change): void
    {
        $values = $change + self::VALID;
        if (\is_array($values['delivery'])) {
            $values['delivery'] = (object)$values['delivery'];
        }

        self::assertSame('invalid_values', $this->uncached($this->submit($this->begin(1656), $values), 400)['code']);
        self::assertSame(0, $this->rows(self::SUBMISSIONS));
    }

    /**
     * The values as the native inputs send them: a DatePicker's date and
     * format apart, its time in selects of their own.
     *
     * @param array<string, string> $values
     * @return array<string, string>
     */
    private static function nativeValues(array $values): array
    {
        [$date, $time] = explode(' ', $values['delivery'] . ' ');
        [$hour, $minute] = explode(':', $time . ':');

        return [
            'birthday' => $values['birthday'],
            'visit' => $values['visit'],
            'pickup][date' => $values['pickup'],
            'delivery][date' => $date,
            'delivery][hour' => $hour,
            'delivery][minute' => $minute,
        ];
    }

    /**
     * The values the native inputs show, null for an input without value: a
     * DatePicker's time comes from its selects.
     *
     * @return array<string, ?string>
     */
    private static function nativeValuesShown(\DOMXPath $xpath): array
    {
        $value = static function (string $name) use ($xpath): ?string {
            $input = self::element($xpath, sprintf('//input[@name="%s"]', sprintf(self::FIELD_NAME, $name)));

            return $input->hasAttribute('value') ? $input->getAttribute('value') : null;
        };
        $selected = static fn (string $name): string => self::element($xpath, sprintf('//select[@name="%s"]/option[@selected]', sprintf(self::FIELD_NAME, $name)))->getAttribute('value');
        $delivery = $value('delivery][date');

        return [
            'birthday' => $value('birthday'),
            'visit' => $value('visit'),
            'pickup' => $value('pickup][date'),
            'delivery' => $delivery === null ? null : sprintf('%s %s:%s', $delivery, $selected('delivery][hour'), $selected('delivery][minute')),
        ];
    }

    /**
     * The messages of the native form's alerts, in their order.
     *
     * @return list<string>
     */
    private static function nativeErrors(\DOMXPath $xpath): array
    {
        $messages = [];
        foreach (self::nodes($xpath, '//*[@role="alert"]/text()') as $text) {
            if (trim((string)$text->nodeValue) !== '') {
                $messages[] = trim((string)$text->nodeValue);
            }
        }

        return $messages;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function submissions(): array
    {
        return $this->connection(self::SUBMISSIONS)->select(['name', 'email', 'topic', 'message'], self::SUBMISSIONS)->fetchAllAssociative();
    }
}
