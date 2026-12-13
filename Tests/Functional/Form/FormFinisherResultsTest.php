<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Form;

use MaikSchneider\TcaApiHeadless\Tests\Functional\Form\Fixture\ClosureProbe;
use PHPUnit\Framework\Attributes\Test;

/**
 * What the completion answers of each core finisher: the finishers that ran
 * in their order, the message of FlashMessage finishers (1720), the rich
 * messages of Confirmation finishers (1721) and Closure finishers (1722,
 * whose closure ClosureProbe sets; 1723 without closure, a no-op, before a
 * failing finisher), which count as an effect of unknown kind. The message
 * of 1725 resolves to a number.
 */
final class FormFinisherResultsTest extends AbstractFormTestCase
{
    protected const NATIVE_TYPOSCRIPT = 'EXT:tca_api_headless/Tests/Functional/Fixtures/TypoScript/form-finisher-results.typoscript';

    protected function setUp(): void
    {
        parent::setUp();
        ClosureProbe::$names = [];
    }

    #[Test]
    public function theFinishersThatRanAreListedInTheirOrder(): void
    {
        $response = $this->submit($this->begin(1600), self::CONTACT_VALUES);
        $this->assertMatchesSchema($this->openApiDocument('main'), 'HeadlessFormsCompleted', $response);

        self::assertSame(
            [['finisher' => 'SaveToDatabase'], ['finisher' => 'EmailToReceiver'], ['finisher' => 'Confirmation']],
            $this->uncached($response, 200)['completion']['results'],
        );
    }

    #[Test]
    public function aFlashMessageIsAnsweredInsteadOfStoredInTheSession(): void
    {
        $response = $this->submit($this->begin(1720), ['name' => 'Jane', 'pin' => '4711']);
        $this->assertMatchesSchema($this->openApiDocument('main'), 'HeadlessFormsCompleted', $response);
        $completed = $this->uncached($response, 200);

        self::assertSame([
            ['finisher' => 'FlashMessage', 'result' => ['title' => 'Saved for Jane', 'message' => 'Thanks, Jane.', 'severity' => 'warning']],
            ['finisher' => 'Confirmation'],
        ], $completed['completion']['results'], 'a password never reaches the message');
        self::assertSame([], $response->getHeader('Set-Cookie'));
        self::assertSame(0, $this->rows('fe_sessions'), 'the message never reaches a session');
    }

    #[Test]
    public function theFlashMessageIsTheOneTheFrontendShows(): void
    {
        $result = $this->uncached($this->submit($this->begin(1720), ['name' => 'Jane']), 200)['completion']['results'][0]['result'];
        $native = $this->nativeSubmit('probe-flash-message-1720', ['name' => 'Jane']);
        $text = (string)preg_replace('/\s+/', ' ', (string)self::element($native, '//body')->textContent);

        self::assertStringContainsString($result['title'], $text);
        self::assertStringContainsString($result['message'], $text);
    }

    #[Test]
    public function aConfirmationMessageIsPortableTextOfTheFormContentMarkup(): void
    {
        $response = $this->submit($this->begin(1721), ['name' => 'Jane']);
        $this->assertMatchesSchema($this->openApiDocument('main'), 'HeadlessFormsCompleted', $response);
        $message = $this->uncached($response, 200)['completion']['message'];

        self::assertSame(self::byVersion(
            [
                "<p>Thanks, <strong>Jane</strong>.</p>\n<ul><li>We reply within a day</li></ul>\nBack to <a href=\"t3://page?uid=1600\">contact</a><script>window.injected = 1</script>",
                "See you\nsoon.",
            ],
            // TYPO3 14 encodes markup of no RTE preset when it builds the form: the script is text.
            ['Thanks, **Jane**.', '- We reply within a day', 'Back to [contact](http://localhost/contact)<script>window.injected = 1</script>', 'See you soon.'],
        ), self::outline($message));
    }

    #[Test]
    public function theConfirmationMessagesAreThoseTheFrontendShows(): void
    {
        $message = $this->uncached($this->submit($this->begin(1721), ['name' => 'Jane']), 200)['completion']['message'];
        $native = $this->nativeSubmit('probe-confirmation-rich-1721', ['name' => 'Jane']);
        $text = static fn (string $text): string => (string)preg_replace('/\s+/', '', $text);
        $confirmations = self::nodes($native, '//div[@id="probe-confirmation-rich-1721"]');
        self::assertCount(2, $confirmations);
        $nativeText = implode('', array_map(static fn (\DOMNode|\DOMNameSpaceNode $node): string => (string)$node->nodeValue, $confirmations));

        self::assertSame($text($nativeText), $text(implode('', self::outline($message, false))));
    }

    #[Test]
    public function aMessageThatResolvesToANumberIsItsText(): void
    {
        $message = $this->uncached($this->submit($this->begin(1725), ['name' => 'Jane']), 200)['completion']['message'];

        self::assertMatchesRegularExpression('/^\d{10}$/', self::plain($message));
    }

    #[Test]
    public function aClosureRunsAsAFinisher(): void
    {
        $response = $this->submit($this->begin(1722), ['name' => 'Jane']);
        $this->assertMatchesSchema($this->openApiDocument('main'), 'HeadlessFormsCompleted', $response);

        self::assertSame([['finisher' => 'Closure'], ['finisher' => 'Confirmation']], $this->uncached($response, 200)['completion']['results']);
        self::assertSame(['Jane'], ClosureProbe::$names);
    }

    #[Test]
    public function aFailingClosureMayHaveTakenEffect(): void
    {
        $failed = $this->uncached($this->submit($this->begin(1722), ['name' => 'fail']), 500);

        self::assertSame(['finisher_error', 'unknown'], [$failed['code'], $failed['outcome']]);
    }

    #[Test]
    public function aClosureThatRanIsAnEffectOfALaterFailure(): void
    {
        $failed = $this->uncached($this->submit($this->begin(1723), ['name' => 'Jane']), 500);

        self::assertSame(['finisher_error', 'partial'], [$failed['code'], $failed['outcome']]);
    }

    #[Test]
    public function theOpenApiDocumentTypesTheResultOfEveryCoreFinisher(): void
    {
        $schemas = $this->openApiDocument('main')['components']['schemas'];
        $results = $schemas['HeadlessFormsCompleted']['properties']['completion']['properties']['results']['items']['oneOf'];

        foreach (['SaveToDatabase', 'EmailToReceiver', 'EmailToSender', 'Confirmation', 'Redirect', 'DeleteUploads', 'FlashMessage', 'Closure'] as $finisher) {
            self::assertContains(['$ref' => '#/components/schemas/HeadlessForms' . $finisher . 'FinisherResult'], $results);
            self::assertSame(['const' => $finisher], $schemas['HeadlessForms' . $finisher . 'FinisherResult']['properties']['finisher']);
            self::assertFalse($schemas['HeadlessForms' . $finisher . 'FinisherResult']['additionalProperties']);
        }
        self::assertSame(['finisher', 'result'], $schemas['HeadlessFormsFlashMessageFinisherResult']['required']);
        self::assertSame(['finisher'], $schemas['HeadlessFormsSaveToDatabaseFinisherResult']['required']);
        self::assertSame(['$ref' => '#/components/schemas/PortableText'], array_diff_key($schemas['HeadlessFormsCompleted']['properties']['completion']['properties']['message'], ['description' => true]));
    }
}
