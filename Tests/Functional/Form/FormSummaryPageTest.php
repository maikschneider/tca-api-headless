<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Form;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;

/**
 * The registration form (tt_content 1628, German 1629): the pages "About
 * you" and "Details", then a SummaryPage. The phone field on "Details" is
 * enabled only for visitors who chose to be contacted by phone.
 */
final class FormSummaryPageTest extends AbstractFormTestCase
{
    private const FORM = 1628;

    private const FORM_ID = 'probe-summary-page-1628';

    private const PIN = 'Secret-Pin-1';

    protected const NATIVE_TYPOSCRIPT = 'EXT:tca_api_headless/Tests/Functional/Fixtures/TypoScript/form-summary.typoscript';

    private const PERSON = [
        'name' => 'Jane',
        'contact' => 'phone',
        'interests' => ['news', 'events'],
        'country' => 'DE',
        'visit' => '2027-03-28',
        'newsletter' => 'yes',
        'pin' => self::PIN,
        'source' => 'summary',
        'address' => ['city' => 'Dresden'],
    ];

    private const DETAILS = ['phone' => '+49 351 123456', 'message' => 'Hello there'];

    #[Test]
    public function theSummaryPageListsTheDisplayedValuesOfAllPages(): void
    {
        $response = $this->walk(self::PERSON, self::DETAILS);
        $this->assertMatchesSchema($this->openApiDocument('main'), 'HeadlessFormsInteraction', $response);
        $summary = $this->uncached($response, 200);

        self::assertSame(['id' => 'summary', 'type' => 'SummaryPage', 'position' => 2, 'label' => 'Check your entries'], $summary['definition']['step']);
        self::assertSame([], $summary['definition']['elements']);
        self::assertSame([], $summary['values']);
        self::assertSame([['action' => 'back', 'label' => 'Edit'], ['action' => 'submit', 'label' => 'Send']], $summary['actions']);
        self::assertSame([
            self::field('name', 'Text', 'Name', 'Jane'),
            self::field('contact', 'RadioButton', 'Contact me', 'By phone'),
            self::field('interests', 'MultiCheckbox', 'Interests', ['News', 'Events']),
            self::field('country', 'CountrySelect', 'Country', 'Germany'),
            self::field('visit', 'Date', 'Visit', '28.03.2027'),
            self::field('newsletter', 'Checkbox', 'Send me the newsletter', 'yes'),
            ['kind' => 'section', 'id' => 'address', 'type' => 'Fieldset', 'label' => 'Address', 'section' => null],
            self::field('address.city', 'Text', 'City', 'Dresden', 'address'),
            self::field('phone', 'Text', 'Phone', '+49 351 123456'),
            self::field('message', 'Textarea', 'Message', 'Hello there'),
        ], $summary['definition']['summary']);
        self::assertNull($this->begin(self::FORM)['definition']['summary'], 'only a SummaryPage has a summary');
        $this->assertNothingRan();
    }

    #[Test]
    public function secretsAndHiddenValuesAreNeverListed(): void
    {
        $response = $this->walk(self::PERSON, self::DETAILS);
        $body = (string)$response->getBody();
        $summary = $this->uncached($response, 200);

        self::assertNotContains('pin', array_column($summary['definition']['summary'], 'id'));
        self::assertNotContains('source', array_column($summary['definition']['summary'], 'id'));
        self::assertStringNotContainsString(self::PIN, $body);
        self::assertStringNotContainsString(self::PIN, (string)$this->resume(self::FORM, $summary['state'])->getBody());
    }

    /**
     * @return iterable<string, array{array<string, mixed>, array<string, string>, string}>
     */
    public static function nativeCases(): iterable
    {
        yield 'every value' => [self::PERSON, self::DETAILS, 'http://localhost'];
        yield 'optional fields left empty' => [['interests' => [], 'country' => '', 'visit' => '', 'newsletter' => '', 'address' => ['city' => '']] + self::PERSON, ['phone' => ''] + self::DETAILS, 'http://localhost'];
        yield 'contact by email, in German' => [['contact' => 'email'] + self::PERSON, ['message' => 'Hallo'], 'http://localhost/de'];
    }

    /**
     * @param array<string, mixed> $person
     * @param array<string, string> $details
     */
    #[Test]
    #[DataProvider('nativeCases')]
    public function theNativeSummaryPageShowsTheSameValues(array $person, array $details, string $base): void
    {
        $native = $this->nativeSubmit(
            self::FORM_ID,
            self::nativeValues($person),
            $base === 'http://localhost' ? 'http://localhost/form-probes' : 'http://localhost/de/formularproben',
            [$details],
        );
        $nativeEntries = self::nativeSummary($native);

        $summary = $this->uncached($this->walk($person, $details, $base), 200)['definition']['summary'];

        $listed = array_map(static fn (array $entry): array => [$entry['label'], $entry['value'] ?? null], $summary);
        // The native page lists the password too, in plain text.
        self::assertContains(['PIN', self::PIN], $nativeEntries);
        self::assertSame(array_values(array_filter($nativeEntries, static fn (array $entry): bool => $entry[0] !== 'PIN')), $listed);
    }

    #[Test]
    public function theSummaryIsLocalized(): void
    {
        $summary = $this->uncached($this->walk(['contact' => 'email'] + self::PERSON, ['message' => 'Hallo'], 'http://localhost/de'), 200);

        self::assertSame('Prüfen Sie Ihre Angaben', $summary['definition']['step']['label']);
        $values = array_column($summary['definition']['summary'], null, 'id');
        self::assertSame(['Kontakt', 'Per E-Mail'], [$values['contact']['label'], $values['contact']['value']]);
        self::assertSame(['News', 'Veranstaltungen'], $values['interests']['value']);
        self::assertSame('Deutschland', $values['country']['value']);
        self::assertSame('Adresse', $values['address']['label']);
    }

    #[Test]
    public function anAnswerDisabledAfterABackIsNeverListedNorSaved(): void
    {
        $summary = $this->uncached($this->walk(self::PERSON, self::DETAILS), 200) + ['uid' => self::FORM];
        self::assertContains('phone', array_column($summary['definition']['summary'], 'id'));

        $details = $this->uncached($this->submit($summary, [], action: 'back'), 200) + ['uid' => self::FORM];
        $person = $this->uncached($this->submit($details, self::DETAILS, action: 'back'), 200) + ['uid' => self::FORM];
        $details = $this->uncached($this->submit($person, ['contact' => 'email'] + self::PERSON, action: 'next'), 200) + ['uid' => self::FORM];
        self::assertSame(['message'], array_column($details['definition']['elements'], 'id'), 'the phone field is disabled');
        $summary = $this->uncached($this->submit($details, ['message' => 'Hello there'], action: 'next'), 200) + ['uid' => self::FORM];

        $entries = array_column($summary['definition']['summary'], 'value', 'id');
        self::assertArrayNotHasKey('phone', $entries);
        self::assertSame('By email', $entries['contact']);
        self::assertStringNotContainsString('351', json_encode([$summary['definition'], $summary['values']], JSON_THROW_ON_ERROR));

        self::assertSame('completed', $this->uncached($this->submit($summary, []), 200)['status']);
        self::assertSame([['name' => 'Jane', 'email' => 'email', 'topic' => '', 'message' => 'Hello there']], $this->submissions());
    }

    #[Test]
    public function anEditIsValidatedAgainAndListedBeforeTheSubmit(): void
    {
        $summary = $this->uncached($this->walk(self::PERSON, self::DETAILS), 200) + ['uid' => self::FORM];
        self::assertSame($summary, $this->uncached($this->resume(self::FORM, $summary['state']), 200) + ['uid' => self::FORM]);

        $details = $this->uncached($this->submit($summary, [], action: 'back'), 200) + ['uid' => self::FORM];
        self::assertSame('page-details', $details['definition']['step']['id']);
        self::assertSame(self::DETAILS, $details['values']);
        // Like in the frontend, the summary page has no honeypot, the pages before it have theirs again.
        self::assertNull($summary['definition']['honeypot']);
        self::assertIsString($details['definition']['honeypot']);
        $spam = $this->uncached($this->submit($details, [$details['definition']['honeypot'] => 'spam'] + self::DETAILS, action: 'next'), 422) + ['uid' => self::FORM];
        self::assertCount(1, $spam['formErrors']);
        $person = $this->uncached($this->submit($spam, self::DETAILS, action: 'back'), 200) + ['uid' => self::FORM];

        $rejected = $this->uncached($this->submit($person, ['name' => ''] + self::PERSON, action: 'next'), 422) + ['uid' => self::FORM];
        self::assertSame('page-person', $rejected['definition']['step']['id']);
        self::assertSame([['name']], array_column($rejected['fieldErrors'], 'path'));
        self::assertNull($rejected['definition']['summary']);

        $details = $this->uncached($this->submit($rejected, ['name' => 'Janet'] + self::PERSON, action: 'next'), 200) + ['uid' => self::FORM];
        $summary = $this->uncached($this->submit($details, self::DETAILS, action: 'next'), 200) + ['uid' => self::FORM];
        self::assertSame('Janet', array_column($summary['definition']['summary'], 'value', 'id')['name']);
        $this->assertNothingRan();

        $completed = $this->uncached($this->submit($summary, []), 200);
        self::assertSame('Registration received.', self::plain($completed['completion']['message']));
        self::assertSame([['name' => 'Janet', 'email' => 'phone', 'topic' => '+49 351 123456', 'message' => 'Hello there']], $this->submissions());
    }

    #[Test]
    public function theSummaryPageTakesNoValues(): void
    {
        $person = $this->begin(self::FORM);
        $details = $this->uncached($this->submit($person, self::PERSON, action: 'next'), 200) + ['uid' => self::FORM];
        $summary = $this->uncached($this->submit($details, self::DETAILS, action: 'next'), 200) + ['uid' => self::FORM];

        self::assertSame('unknown_values', $this->uncached($this->submit($summary, ['name' => 'Mallory']), 400)['code']);
        // Neither the honeypot of an earlier page.
        foreach ([$person, $details] as $page) {
            self::assertSame('unknown_values', $this->uncached($this->submit($summary, [$page['definition']['honeypot'] => '']), 400)['code']);
        }
        $this->assertNothingRan();
    }

    /**
     * Begins an interaction and sends the values of both pages with next.
     *
     * @param array<string, mixed> $person
     * @param array<string, string> $details
     */
    private function walk(array $person, array $details, string $base = 'http://localhost'): ResponseInterface
    {
        $begin = $this->begin(self::FORM, $base);
        $next = $this->uncached($this->submit($begin, $person, base: $base, action: 'next'), 200) + ['uid' => self::FORM];
        // The phone field is shown only to those who chose to be contacted by phone.
        if (!\in_array('phone', array_column($next['definition']['elements'], 'id'), true)) {
            unset($details['phone']);
        }

        return $this->submit($next, $details, base: $base, action: 'next');
    }

    /**
     * @param string|list<string>|null $value
     * @return array<string, mixed>
     */
    private static function field(string $id, string $type, string $label, string|array|null $value, ?string $section = null): array
    {
        return ['kind' => 'field', 'id' => $id, 'type' => $type, 'label' => $label, 'section' => $section, 'valuePath' => explode('.', $id), 'value' => $value];
    }

    /**
     * The values as the native inputs send them.
     *
     * @param array<string, mixed> $values
     * @return array<string, string|list<string>|null>
     */
    private static function nativeValues(array $values): array
    {
        $values['address][city'] = $values['address']['city'];
        unset($values['address']);
        $values['interests'] = $values['interests'] === [] ? '' : $values['interests'];

        return $values;
    }

    /**
     * The rows of the native summary page as [label, value]: a list for a
     * field of several values, null for "-" and for the label of a section.
     * TYPO3 13 renders them as a table, TYPO3 14 as description lists.
     *
     * @return list<array{string, string|list<string>|null}>
     */
    private static function nativeSummary(\DOMXPath $xpath): array
    {
        $rows = [];
        foreach (self::nodes($xpath, '//div[@class="summary-list"]/*|//table[@class="table"]/tr') as $row) {
            \assert($row instanceof \DOMElement);
            $path = $row->getNodePath();
            if ($row->tagName === 'p' || self::nodes($xpath, $path . '/td[@colspan]') !== []) {
                $rows[] = [trim($row->textContent), null];
                continue;
            }
            $label = trim(self::element($xpath, $path . '/*[1]')->textContent);
            $items = self::nodes($xpath, $path . '/*[2]//li');
            $value = trim(self::element($xpath, $path . '/*[2]')->textContent);
            $rows[] = [$label, $items !== [] ? array_map(static fn (\DOMNode|\DOMNameSpaceNode $item): string => trim((string)$item->nodeValue), $items) : ($value === '-' ? null : $value)];
        }

        return $rows;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function submissions(): array
    {
        return $this->connection(self::SUBMISSIONS)->select(['name', 'email', 'topic', 'message'], self::SUBMISSIONS)->fetchAllAssociative();
    }

    private function assertNothingRan(): void
    {
        self::assertSame(0, $this->rows(self::SUBMISSIONS));
        self::assertSame([], $this->mails());
    }
}
