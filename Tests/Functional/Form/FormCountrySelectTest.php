<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Form;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/**
 * CountrySelect fields of the shipping form (tt_content 1654): the countries
 * of the native select, by localized name, with their alpha-2 codes as
 * values; the API answers like the form rendered and submitted in the
 * frontend. The fixture translates a type-level prompt that only fields with
 * a prependOptionLabel show.
 */
final class FormCountrySelectTest extends AbstractFormTestCase
{
    private const VALID = ['country' => 'DE', 'origin' => 'FR'];

    private const FORM_ID = 'probe-countries-1654';

    #[Test]
    public function theFieldsAreSelectsOfTheirCountries(): void
    {
        $response = $this->request('http://localhost/_api/headless_forms/1654');
        $data = $this->uncached($response, 200);
        $this->assertMatchesSchema($this->openApiDocument('main'), 'HeadlessFormsInteraction', $response);
        [$country, $origin] = $data['definition']['elements'];

        self::assertSame(['id' => 'country', 'type' => 'CountrySelect', 'label' => 'Country', 'description' => null, 'required' => true, 'valuePath' => ['country'], 'prompt' => 'Please choose'], array_diff_key($country, ['options' => true]));
        self::assertSame([['value' => 'CH', 'label' => 'Switzerland'], ['value' => 'AT', 'label' => 'Austria'], ['value' => 'DE', 'label' => 'Germany'], ['value' => 'AF', 'label' => 'Afghanistan']], \array_slice($country['options'], 0, 4), 'the prioritized countries first');
        self::assertNotContains('AQ', array_column($country['options'], 'value'), 'an excluded country');
        self::assertSame(['id' => 'origin', 'type' => 'CountrySelect', 'label' => 'Made in', 'description' => null, 'required' => false, 'valuePath' => ['origin'], 'prompt' => null, 'options' => [
            ['value' => 'AT', 'label' => 'Austria'],
            ['value' => 'FR', 'label' => 'France'],
            ['value' => 'DE', 'label' => 'Germany'],
            ['value' => 'IT', 'label' => 'Italy'],
            ['value' => 'ES', 'label' => 'Spain'],
        ]], $origin);
        self::assertSame(['country' => null, 'origin' => null], $data['values']);
    }

    #[Test]
    public function theCountriesAreLocalizedAndSortedInTheLanguage(): void
    {
        $elements = array_column($this->uncached($this->request('http://localhost/de/_api/headless_forms/1654'), 200)['definition']['elements'], null, 'id');

        self::assertSame('Bitte wählen', $elements['country']['prompt']);
        self::assertSame(['Schweiz', 'Österreich', 'Deutschland', 'Afghanistan'], array_column(\array_slice($elements['country']['options'], 0, 4), 'label'));
        // Sorted by label like the native select, in the collation of the system locale.
        $labels = array_column($elements['origin']['options'], 'label', 'value');
        ksort($labels);
        self::assertSame(['AT' => 'Österreich', 'DE' => 'Deutschland', 'ES' => 'Spanien', 'FR' => 'Frankreich', 'IT' => 'Italien'], $labels);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function languages(): iterable
    {
        yield 'English' => ['http://localhost/_api/headless_forms/1654', 'http://localhost/form-probes'];
        yield 'German' => ['http://localhost/de/_api/headless_forms/1654', 'http://localhost/de/formularproben'];
    }

    #[Test]
    #[DataProvider('languages')]
    public function theNativeFormOffersTheSameCountries(string $api, string $page): void
    {
        $elements = array_column($this->uncached($this->request($api), 200)['definition']['elements'], null, 'id');
        [$xpath, $form] = $this->nativePage(self::FORM_ID, $page);

        foreach ($elements as $identifier => $element) {
            $native = array_map(static function (\DOMNode|\DOMNameSpaceNode $option): array {
                self::assertInstanceOf(\DOMElement::class, $option);

                return ['value' => $option->getAttribute('value'), 'label' => $option->textContent];
            }, self::nodes($xpath, sprintf('.//select[@name="tx_form_formframework[%s][%s]"]/option', self::FORM_ID, $identifier), $form));
            $prompt = $element['prompt'] === null ? [] : [['value' => '', 'label' => $element['prompt']]];

            self::assertSame([...$prompt, ...$element['options']], $native, $identifier);
        }
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function nativeCases(): iterable
    {
        yield 'valid values' => [[]];
        yield 'a prioritized country' => [['country' => 'CH']];
        yield 'no country of a required select' => [['country' => '']];
        yield 'no country of an optional select' => [['origin' => '']];
    }

    /**
     * @param array<string, string> $change
     */
    #[Test]
    #[DataProvider('nativeCases')]
    public function theApiAnswersLikeTheNativeForm(array $change): void
    {
        $values = $change + self::VALID;
        $native = $this->nativeSubmit(self::FORM_ID, $values);
        $nativeRows = $this->submissions();
        $this->connection(self::SUBMISSIONS)->truncate(self::SUBMISSIONS);

        $response = $this->submit($this->begin(1654), $values);

        $completed = str_contains((string)$native->document->textContent, 'We ship there.');
        self::assertSame($completed ? 200 : 422, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame($nativeRows, $this->submissions(), 'the finishers get the same values');
        if ($completed) {
            self::assertNotSame([], $nativeRows);

            return;
        }
        $data = $this->json($response);
        self::assertSame([[['country'], '1221560718']], array_map(static fn (array $fieldError): array => [$fieldError['path'], $fieldError['code']], $data['fieldErrors']));
        self::assertSame($values, $data['values']);
        $alert = sprintf('//form[@id="%s"]//*[@role="alert"]', self::FORM_ID);
        self::assertCount(1, self::nodes($native, $alert));
        self::assertSame($data['fieldErrors'][0]['message'], trim(self::element($native, $alert)->textContent));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function invalidValues(): iterable
    {
        yield 'an unknown code' => [['country' => 'XX'] + self::VALID];
        yield 'an excluded country' => [['country' => 'AQ'] + self::VALID];
        yield 'a country outside onlyCountries' => [['origin' => 'GB'] + self::VALID];
        yield 'a name instead of a code' => [['country' => 'Germany'] + self::VALID];
        yield 'a lowercase code' => [['country' => 'de'] + self::VALID];
        yield 'an alpha-3 code' => [['country' => 'DEU'] + self::VALID];
        yield 'a list' => [['country' => ['DE']] + self::VALID];
    }

    /**
     * @param array<string, mixed> $values
     */
    #[Test]
    #[DataProvider('invalidValues')]
    public function valuesThatAreNoCountryOfTheSelectAreRejected(array $values): void
    {
        $begin = $this->begin(1654);

        self::assertSame('invalid_values', $this->uncached($this->submit($begin, $values), 400)['code']);
        self::assertSame(0, $this->rows(self::SUBMISSIONS));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function submissions(): array
    {
        return $this->connection(self::SUBMISSIONS)->select(['name', 'email'], self::SUBMISSIONS)->fetchAllAssociative();
    }
}
