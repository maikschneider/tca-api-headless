<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Form;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Core\Http\Stream;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;

/**
 * Telephone, Url, Number and Hidden fields of the callback form (tt_content
 * 1651): their values are strings as sent, their validators are EXT:form's,
 * and the API answers like the form rendered and submitted in the frontend.
 */
final class FormScalarFieldsTest extends AbstractFormTestCase
{
    private const VALID = ['phone' => '+49 351 123456', 'website' => 'https://example.com', 'amount' => '1.50', 'source' => 'newsletter'];

    private const FIELD_NAME = 'tx_form_formframework[probe-scalars-1651][%s]';

    #[Test]
    public function theFieldsAreTypedElementsWithTheDefaultOfTheHiddenField(): void
    {
        $response = $this->request('http://localhost/_api/headless_forms/1651');
        $data = $this->uncached($response, 200);
        $this->assertMatchesSchema($this->openApiDocument('main'), 'HeadlessFormsInteraction', $response);

        self::assertSame([
            ['id' => 'phone', 'type' => 'Telephone', 'label' => 'Phone', 'description' => null, 'required' => true, 'valuePath' => ['phone'], 'placeholder' => '+49 351 123456', 'minLength' => null, 'maxLength' => null],
            ['id' => 'website', 'type' => 'Url', 'label' => 'Website', 'description' => null, 'required' => false, 'valuePath' => ['website'], 'placeholder' => null, 'minLength' => null, 'maxLength' => 200],
            ['id' => 'amount', 'type' => 'Number', 'label' => 'Amount', 'description' => null, 'required' => false, 'valuePath' => ['amount'], 'placeholder' => null, 'minimum' => 0, 'maximum' => 99.5, 'step' => '0.5'],
            ['id' => 'source', 'type' => 'Hidden', 'label' => 'Source', 'description' => null, 'required' => false, 'valuePath' => ['source']],
        ], $data['definition']['elements']);
        self::assertSame(['phone' => null, 'website' => null, 'amount' => null, 'source' => 'newsletter'], $data['values']);
    }

    #[Test]
    public function theNativeFormRendersTheSameInputs(): void
    {
        $api = $this->begin(1651);
        [$xpath] = $this->nativePage();

        $input = static function (string $identifier) use ($xpath): \DOMElement {
            return self::element($xpath, sprintf('//input[@name="%s"]', sprintf(self::FIELD_NAME, $identifier)));
        };
        self::assertSame(['tel', 'url', 'number', 'hidden'], array_map(static fn (string $identifier): string => $input($identifier)->getAttribute('type'), ['phone', 'website', 'amount', 'source']));
        self::assertSame($api['definition']['elements'][0]['placeholder'], $input('phone')->getAttribute('placeholder'));
        self::assertSame($api['definition']['elements'][2]['step'], $input('amount')->getAttribute('step'));
        self::assertSame($api['values']['source'], $input('source')->getAttribute('value'), 'the default of the hidden field');
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function nativeCases(): iterable
    {
        yield 'valid values' => [[]];
        yield 'a zero' => [['amount' => '0']];
        yield 'an empty number' => [['amount' => '']];
        yield 'a decimal comma' => [['amount' => '1,5']];
        yield 'a number out of range' => [['amount' => '-0.5']];
        yield 'an invalid phone number' => [['phone' => 'call me']];
        yield 'an empty phone number' => [['phone' => '']];
        yield 'a URL that is too long' => [['website' => 'https://example.com/' . str_repeat('a', 200)]];
        yield 'no URL' => [['website' => 'example dot com']];
        yield 'another hidden value' => [['source' => 'flyer']];
        yield 'an invalid hidden value' => [['source' => 'Not a source!']];
    }

    /**
     * @param array<string, string> $change
     */
    #[Test]
    #[DataProvider('nativeCases')]
    public function theApiAnswersLikeTheNativeForm(array $change): void
    {
        $values = $change + self::VALID;
        $native = $this->nativeSubmit($values);
        $nativeRows = $this->submissions();
        $this->connection(self::SUBMISSIONS)->truncate(self::SUBMISSIONS);

        $response = $this->submit($this->begin(1651), $values);

        $completed = str_contains((string)$native->document->textContent, 'We will call you back.');
        self::assertSame($completed ? 200 : 422, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame($nativeRows, $this->submissions(), 'the finishers get the same values');
        if ($completed) {
            return;
        }
        $messages = [];
        foreach ($this->json($response)['fieldErrors'] as $fieldError) {
            $messages[implode('.', $fieldError['path'])][] = $fieldError['message'];
        }
        // The native Hidden partial shows no errors: the page is rendered again with the value sent.
        $hidden = self::element($native, sprintf('//input[@name="%s"]', sprintf(self::FIELD_NAME, 'source')));
        self::assertSame($values['source'], $hidden->getAttribute('value'));
        self::assertSame($this->nativeErrors($native), array_diff_key($messages, ['source' => true]));
    }

    #[Test]
    public function theValuesReachTheFinishersAsTheyWereSent(): void
    {
        $data = $this->uncached($this->submit($this->begin(1651), self::VALID), 200);

        self::assertSame('We will call you back.', $data['completion']['message']['text']);
        self::assertSame([['name' => '+49 351 123456', 'email' => 'https://example.com', 'topic' => '1.50', 'message' => 'newsletter']], $this->submissions());
    }

    /**
     * @return iterable<string, array{string, ?list<string>}>
     */
    public static function amounts(): iterable
    {
        yield 'zero' => ['0', null];
        yield 'empty, as the field is optional' => ['', null];
        yield 'trailing zeros' => ['10.00', null];
        yield 'an exponent' => ['1e1', null];
        // Both the Number validator of the element type and NumberRange reject what is no number.
        yield 'a decimal comma' => ['1,5', ['1221563685', '1221563685']];
        yield 'a word' => ['ten', ['1221563685', '1221563685']];
        yield 'below the range' => ['-0.5', ['1221561046']];
        yield 'above the range' => ['99.6', ['1221561046']];
    }

    /**
     * @param ?list<string> $errors
     */
    #[Test]
    #[DataProvider('amounts')]
    public function numbersAreValidatedNativelyAndKeptAsStrings(string $amount, ?array $errors): void
    {
        $response = $this->submit($this->begin(1651), ['amount' => $amount] + self::VALID);

        if ($errors === null) {
            $this->uncached($response, 200);
            self::assertSame($amount, $this->submissions()[0]['topic']);
            return;
        }
        $data = $this->uncached($response, 422);
        self::assertSame(array_fill(0, \count($errors), ['amount']), array_column($data['fieldErrors'], 'path'));
        self::assertSame($errors, array_column($data['fieldErrors'], 'code'));
        self::assertSame($amount, $data['values']['amount'], 'the value is answered as it was sent');
        self::assertSame(0, $this->rows(self::SUBMISSIONS));
    }

    #[Test]
    public function aNumberMustBeSentAsAString(): void
    {
        self::assertSame('invalid_values', $this->uncached($this->submit($this->begin(1651), ['amount' => 1.5] + self::VALID), 400)['code']);
    }

    #[Test]
    public function theValidatorsOfTelephoneAndUrlFieldsApply(): void
    {
        $data = $this->uncached($this->submit($this->begin(1651), ['phone' => 'call me', 'website' => 'https://example.com/' . str_repeat('a', 200)] + self::VALID), 422);

        self::assertSame([[['phone'], '1221565130'], [['website'], '1238108069']], array_map(static fn (array $fieldError): array => [$fieldError['path'], $fieldError['code']], $data['fieldErrors']));
    }

    #[Test]
    public function aUrlIsNotCheckedBeyondItsValidators(): void
    {
        // The Url element of EXT:form validates nothing by itself: its prototype's expression matches anything.
        $this->uncached($this->submit($this->begin(1651), ['website' => 'example dot com'] + self::VALID), 200);
    }

    #[Test]
    public function theHiddenValueIsClientInputWithItsValidators(): void
    {
        $begin = $this->begin(1651);

        $rejected = $this->uncached($this->submit($begin, ['source' => 'Not a source!'] + self::VALID), 422);
        self::assertSame([[['source'], '1221565130']], array_map(static fn (array $fieldError): array => [$fieldError['path'], $fieldError['code']], $rejected['fieldErrors']));
        self::assertSame('Not a source!', $rejected['values']['source']);

        $this->uncached($this->submit($rejected + ['uid' => 1651], ['source' => 'flyer'] + self::VALID), 200);
        self::assertSame('flyer', $this->submissions()[0]['message'], 'another valid value replaces the default');
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function submissions(): array
    {
        return $this->connection(self::SUBMISSIONS)->select(['name', 'email', 'topic', 'message'], self::SUBMISSIONS)->fetchAllAssociative();
    }

    /**
     * The form rendered in the frontend, with the cookies of the response.
     *
     * @return array{\DOMXPath, \DOMElement, list<string>}
     */
    private function nativePage(): array
    {
        $this->setUpFrontendRootPage(1, ['EXT:form/Configuration/Sets/Form/setup.typoscript', 'EXT:tca_api_headless/Tests/Functional/Fixtures/TypoScript/form.typoscript']);
        $response = $this->executeFrontendSubRequest(new InternalRequest('http://localhost/form-probes'));
        $xpath = $this->html($response);
        $form = self::element($xpath, '//form[@id="probe-scalars-1651"]');
        $cookies = array_map(static fn (string $cookie): string => explode(';', $cookie)[0], $response->getHeader('Set-Cookie'));

        return [$xpath, $form, array_values($cookies)];
    }

    /**
     * Submits the native form with the values like a browser: with its hidden
     * inputs and an empty honeypot.
     *
     * @param array<string, string> $values
     */
    private function nativeSubmit(array $values): \DOMXPath
    {
        [$xpath, $form, $cookies] = $this->nativePage();
        $fields = [];
        foreach (self::nodes($xpath, './/input|.//button', $form) as $input) {
            \assert($input instanceof \DOMElement);
            $fields[$input->getAttribute('name')] = $input->getAttribute('value');
        }
        foreach ($values as $identifier => $value) {
            $fields[sprintf(self::FIELD_NAME, $identifier)] = $value;
        }
        $body = new Stream('php://temp', 'rw');
        $body->write(http_build_query($fields));
        $body->rewind();
        $request = (new InternalRequest('http://localhost' . $form->getAttribute('action')))
            ->withMethod('POST')
            ->withHeader('Content-Type', 'application/x-www-form-urlencoded')
            ->withBody($body);
        if ($cookies !== []) {
            $request = $request->withHeader('Cookie', implode('; ', $cookies));
        }

        return $this->html($this->executeFrontendSubRequest($request));
    }

    /**
     * The messages the native form shows for its fields, by identifier: an
     * alert next to the input on TYPO3 13 and 14.
     *
     * @return array<string, list<string>>
     */
    private function nativeErrors(\DOMXPath $xpath): array
    {
        $errors = [];
        foreach (self::nodes($xpath, '//*[@role="alert"]') as $alert) {
            self::assertInstanceOf(\DOMElement::class, $alert);
            $input = self::nodes($xpath, 'preceding-sibling::input[1]', $alert)[0] ?? null;
            self::assertInstanceOf(\DOMElement::class, $input);
            $identifier = preg_match('/\[([^\[\]]+)\]$/', $input->getAttribute('name'), $match) === 1 ? $match[1] : '';
            foreach (self::nodes($xpath, 'text()', $alert) as $text) {
                if (trim((string)$text->nodeValue) !== '') {
                    $errors[$identifier][] = trim((string)$text->nodeValue);
                }
            }
        }

        return $errors;
    }

    private function html(ResponseInterface $response): \DOMXPath
    {
        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        $document = new \DOMDocument();
        $document->loadHTML((string)$response->getBody(), LIBXML_NOERROR);

        return new \DOMXPath($document);
    }

    /**
     * @return list<\DOMNode|\DOMNameSpaceNode>
     */
    private static function nodes(\DOMXPath $xpath, string $expression, ?\DOMNode $context = null): array
    {
        $nodes = $xpath->query($expression, $context);
        self::assertInstanceOf(\DOMNodeList::class, $nodes, $expression);

        return iterator_to_array($nodes, false);
    }

    private static function element(\DOMXPath $xpath, string $expression): \DOMElement
    {
        $element = self::nodes($xpath, $expression)[0] ?? null;
        self::assertInstanceOf(\DOMElement::class, $element, $expression);

        return $element;
    }
}
