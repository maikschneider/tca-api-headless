<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Form;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Information\Typo3Version;

/**
 * Checkbox, RadioButton, MultiCheckbox and MultiSelect fields of the
 * preferences form (tt_content 1652): a checkbox sends its value or an empty
 * string, the others the values of their options, lists for several choices;
 * the API answers like the form rendered and submitted in the frontend.
 */
final class FormChoiceFieldsTest extends AbstractFormTestCase
{
    private const VALID = ['newsletter' => 'yes', 'terms' => '1', 'contact' => 'email', 'interests' => ['news', 'jobs'], 'channels' => ['web', '10']];

    private const FORM_ID = 'probe-choices-1652';

    #[Test]
    public function theFieldsAreTypedElementsWithTheirOptions(): void
    {
        $response = $this->request('http://localhost/_api/headless_forms/1652');
        $data = $this->uncached($response, 200);
        $this->assertMatchesSchema($this->openApiDocument('main'), 'HeadlessFormsInteraction', $response);

        $options = static fn (array $options): array => array_map(static fn (string|int $value, string $label): array => ['value' => (string)$value, 'label' => $label], array_keys($options), $options);
        self::assertSame([
            ['id' => 'newsletter', 'type' => 'Checkbox', 'label' => 'Send me the newsletter', 'description' => null, 'required' => false, 'valuePath' => ['newsletter'], 'value' => 'yes'],
            ['id' => 'terms', 'type' => 'Checkbox', 'label' => self::richLabel('I accept the <strong>terms</strong>', 'I accept the terms'), 'description' => null, 'required' => true, 'valuePath' => ['terms'], 'value' => '1'],
            ['id' => 'contact', 'type' => 'RadioButton', 'label' => 'Contact me', 'description' => null, 'required' => true, 'valuePath' => ['contact'], 'options' => $options(['email' => 'By email', 'phone' => 'By phone'])],
            ['id' => 'interests', 'type' => 'MultiCheckbox', 'label' => 'Interests', 'description' => null, 'required' => false, 'valuePath' => ['interests'], 'options' => $options(['news' => 'News', 'events' => 'Events', 'jobs' => 'Jobs'])],
            ['id' => 'channels', 'type' => 'MultiSelect', 'label' => 'Channels', 'description' => null, 'required' => true, 'valuePath' => ['channels'], 'options' => $options(['web' => 'Web', 'print' => 'Print', 10 => 'Radio'])],
        ], array_map(static fn (array $element): array => array_diff_key($element, ['richLabel' => true]), $data['definition']['elements']));
        // The rich labels of the checkboxes, see FormStaticTextTest.
        self::assertSame(
            [['Send me the newsletter'], (new Typo3Version())->getMajorVersion() >= 14 ? ['I accept the ', 'terms'] : ['I accept the <strong>terms</strong>']],
            array_map(static fn (array $element): array => array_column($element['richLabel'][0]['children'], 'text'), \array_slice($data['definition']['elements'], 0, 2)),
        );
        self::assertSame(['newsletter' => null, 'terms' => null, 'contact' => null, 'interests' => null, 'channels' => null], $data['values']);
    }

    #[Test]
    public function theLabelsOfTheOptionsAreLocalized(): void
    {
        $response = $this->request('http://localhost/de/_api/headless_forms/1652');
        $elements = array_column($this->uncached($response, 200)['definition']['elements'], null, 'id');

        self::assertSame(self::richLabel('Ich akzeptiere die <strong>AGB</strong>', 'Ich akzeptiere die AGB'), $elements['terms']['label']);
        self::assertSame([['value' => 'email', 'label' => 'Per E-Mail'], ['value' => 'phone', 'label' => 'By phone']], $elements['contact']['options']);
        self::assertSame(['Web', 'Print', 'Hörfunk'], array_column($elements['channels']['options'], 'label'));
    }

    #[Test]
    public function theNativeFormOffersTheSameChoices(): void
    {
        $api = array_column($this->begin(1652)['definition']['elements'], null, 'id');
        [$xpath, $form] = $this->nativePage(self::FORM_ID);
        $values = static function (string $expression) use ($xpath, $form): array {
            return array_map(static fn (\DOMNode|\DOMNameSpaceNode $node): string => $node instanceof \DOMElement ? $node->getAttribute('value') : '', self::nodes($xpath, $expression, $form));
        };
        $name = static fn (string $identifier): string => sprintf('tx_form_formframework[%s][%s]', self::FORM_ID, $identifier);

        self::assertSame([$api['newsletter']['value']], $values(sprintf('.//input[@type="checkbox"][@name="%s"]', $name('newsletter'))));
        self::assertSame([$api['terms']['value']], $values(sprintf('.//input[@type="checkbox"][@name="%s"]', $name('terms'))));
        self::assertSame($api['terms']['label'], trim(self::element($xpath, sprintf('//label[@for="%s-terms"]', self::FORM_ID))->textContent, " \n*"));
        self::assertSame(array_column($api['contact']['options'], 'value'), $values(sprintf('.//input[@type="radio"][@name="%s"]', $name('contact'))));
        self::assertSame(array_column($api['interests']['options'], 'value'), $values(sprintf('.//input[@type="checkbox"][@name="%s[]"]', $name('interests'))));
        self::assertSame(array_column($api['channels']['options'], 'value'), $values(sprintf('.//select[@name="%s[]"]/option', $name('channels'))));
    }

    /**
     * @return iterable<string, array{array<string, string|list<string>|null>}>
     */
    public static function nativeCases(): iterable
    {
        yield 'valid values' => [[]];
        yield 'an unchecked checkbox' => [['newsletter' => '']];
        yield 'an unchecked required checkbox' => [['terms' => '']];
        yield 'no radio button chosen' => [['contact' => null]];
        yield 'another radio button' => [['contact' => 'phone']];
        yield 'no checkbox of several' => [['interests' => []]];
        yield 'too many checkboxes' => [['interests' => ['news', 'events', 'jobs']]];
        yield 'one option' => [['channels' => ['10']]];
        yield 'no option of a required list' => [['channels' => []]];
        yield 'nothing chosen' => [['newsletter' => '', 'terms' => '', 'contact' => null, 'interests' => [], 'channels' => []]];
    }

    /**
     * @param array<string, string|list<string>|null> $change values as the API takes them; null leaves a field out
     */
    #[Test]
    #[DataProvider('nativeCases')]
    public function theApiAnswersLikeTheNativeForm(array $change): void
    {
        $values = $change + self::VALID;
        // A browser sends the empty hidden input of a list without choice.
        $native = $this->nativeSubmit(self::FORM_ID, array_map(static fn (string|array|null $value): string|array|null => $value === [] ? '' : $value, $values));
        $nativeRows = $this->submissions();
        $this->connection(self::SUBMISSIONS)->truncate(self::SUBMISSIONS);

        $response = $this->submit($this->begin(1652), array_filter($values, static fn (string|array|null $value): bool => $value !== null));

        $completed = str_contains((string)$native->document->textContent, 'Your preferences are saved.');
        self::assertSame($completed ? 200 : 422, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame($nativeRows, $this->submissions(), 'the finishers get the same values');
        if ($completed) {
            return;
        }
        $messages = [];
        foreach ($this->json($response)['fieldErrors'] as $fieldError) {
            $messages[implode('.', $fieldError['path'])][] = $fieldError['message'];
        }
        self::assertNotSame([], $messages);
        self::assertSame($this->nativeErrors($native), $messages);
    }

    #[Test]
    public function listsReachTheFinishersAsTheNativeFormSendsThem(): void
    {
        $data = $this->uncached($this->submit($this->begin(1652), self::VALID), 200);

        self::assertSame('Your preferences are saved.', self::plain($data['completion']['message']));
        self::assertSame([['name' => 'yes', 'email' => 'email', 'topic' => 'news,jobs', 'message' => 'web,10']], $this->submissions());
    }

    /**
     * @return iterable<string, array{int, array<string, mixed>}>
     */
    public static function invalidValues(): iterable
    {
        yield 'another value of a checkbox' => [1652, ['newsletter' => 'on'] + self::VALID];
        yield 'a list for a checkbox' => [1652, ['terms' => ['1']] + self::VALID];
        yield 'an unknown radio button' => [1652, ['contact' => 'fax'] + self::VALID];
        yield 'an unknown option in a list' => [1652, ['interests' => ['news', 'fax']] + self::VALID];
        yield 'a label instead of a value' => [1652, ['channels' => ['Radio']] + self::VALID];
        yield 'an option twice' => [1652, ['interests' => ['news', 'news']] + self::VALID];
        yield 'an option as a number' => [1652, ['channels' => [10]] + self::VALID];
        yield 'a string for a list' => [1652, ['channels' => 'web'] + self::VALID];
        yield 'an empty string in a list' => [1652, ['channels' => ['']] + self::VALID];
        yield 'an unknown option of a select' => [1600, ['topic' => 'billing'] + self::CONTACT_VALUES];
    }

    /**
     * @param array<string, mixed> $values
     */
    #[Test]
    #[DataProvider('invalidValues')]
    public function valuesThatAreNoOptionAreRejected(int $uid, array $values): void
    {
        $begin = $this->begin($uid);

        self::assertSame('invalid_values', $this->uncached($this->submit($begin, $values), 400)['code']);
        self::assertSame(0, $this->rows(self::SUBMISSIONS));
        self::assertSame($begin['revision'], $this->uncached($this->resume($uid, $begin['state']), 200)['revision'], 'the interaction stays where it was');
    }

    #[Test]
    public function uncheckedAndEmptyValuesClearEarlierAnswers(): void
    {
        $rejected = $this->uncached($this->submit($this->begin(1652), ['interests' => ['news', 'events', 'jobs']] + self::VALID), 422);
        self::assertSame([[['interests'], '1475002994']], array_map(static fn (array $fieldError): array => [$fieldError['path'], $fieldError['code']], $rejected['fieldErrors']));
        self::assertSame(['newsletter' => 'yes', 'terms' => '1', 'contact' => 'email', 'interests' => ['news', 'events', 'jobs'], 'channels' => ['web', '10']], $rejected['values'], 'the answers as they were sent');

        $this->uncached($this->submit($rejected + ['uid' => 1652], ['newsletter' => '', 'interests' => []] + self::VALID), 200);

        self::assertSame([['name' => '', 'email' => 'email', 'topic' => '', 'message' => 'web,10']], $this->submissions());
    }

    #[Test]
    public function emptyListsAreAnsweredAndReplayedAsLists(): void
    {
        $begin = $this->begin(1652);
        $response = $this->submit($begin, ['interests' => [], 'channels' => []] + self::VALID, 'attempt-lists-1');
        $body = (string)$response->getBody();
        $rejected = $this->uncached($response, 422);
        $this->assertMatchesSchema($this->openApiDocument('main'), 'HeadlessFormsInteraction', $response, 422);

        self::assertStringContainsString('"interests":[],"channels":[]', $body);
        self::assertSame([[['channels'], '1221560718']], array_map(static fn (array $fieldError): array => [$fieldError['path'], $fieldError['code']], $rejected['fieldErrors']));
        self::assertSame($body, (string)$this->submit($begin, ['interests' => [], 'channels' => []] + self::VALID, 'attempt-lists-1')->getBody(), 'a retry gets the stored answer');
        self::assertSame($body, (string)$this->resume(1652, $begin['state'])->getBody(), 'resume reads it');
    }

    /**
     * A Checkbox label with markup: the text as TYPO3 13 shows it, or the
     * text of the rich-text label of TYPO3 14.
     */
    private static function richLabel(string $typo3v13, string $typo3v14): string
    {
        return (new Typo3Version())->getMajorVersion() >= 14 ? $typo3v14 : $typo3v13;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function submissions(): array
    {
        return $this->connection(self::SUBMISSIONS)->select(['name', 'email', 'topic', 'message'], self::SUBMISSIONS)->fetchAllAssociative();
    }

    /**
     * The messages the native form shows for its fields, by identifier: an
     * alert in the markup of the field. On TYPO3 14 an invalid input refers
     * to it with aria-describedby; TYPO3 13 has no such reference.
     *
     * @return array<string, list<string>>
     */
    private function nativeErrors(\DOMXPath $xpath): array
    {
        $errors = [];
        foreach (self::nodes($xpath, sprintf('//form[@id="%s"]//*[@role="alert"]', self::FORM_ID)) as $alert) {
            self::assertInstanceOf(\DOMElement::class, $alert);
            $input = self::nodes($xpath, 'ancestor::*[.//*[@name]][1]//*[@name][1]', $alert)[0] ?? null;
            self::assertInstanceOf(\DOMElement::class, $input);
            $identifier = preg_match('/^tx_form_formframework\[[^\]]+\]\[([^\]]+)\]/', $input->getAttribute('name'), $match) === 1 ? $match[1] : '';
            if ($alert->getAttribute('id') !== '') {
                self::assertNotEmpty(self::nodes($xpath, sprintf('//*[@aria-invalid="true" and contains(concat(" ", @aria-describedby, " "), " %s ")]', $alert->getAttribute('id'))), 'an input refers to the errors');
            }
            foreach (self::nodes($xpath, 'text()', $alert) as $text) {
                if (trim((string)$text->nodeValue) !== '') {
                    $errors[$identifier][] = trim((string)$text->nodeValue);
                }
            }
        }

        return $errors;
    }
}
