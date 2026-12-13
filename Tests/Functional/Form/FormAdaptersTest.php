<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Form;

use MaikSchneider\TcaApiHeadless\Tests\Functional\Form\Fixture\AuditConfirmationFinisher;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;

/**
 * Adapters of the forms_fixture extension: the element "AcmeAddress" with
 * its validator and the finisher "AcmeCrm". The delivery form (tt_content
 * 1684) asks for a name and a shipping address at delivery.address, then
 * shows a SummaryPage; on submit AcmeCrm files a case for the city and a
 * Confirmation names it. The failure probe (1685) runs AcmeCrm, then a
 * finisher that throws. The pickup probe (1686) disables the address when
 * the delivery method of its second page is "pickup". The adapter of the
 * finisher of 1687 fails to read its result. The adapted finisher of 1724
 * extends the ConfirmationFinisher of EXT:form.
 */
final class FormAdaptersTest extends AbstractFormTestCase
{
    private const FORM = 1684;

    private const ADDRESS = ['street' => 'Hauptstraße 1', 'postalCode' => '01099', 'city' => 'Dresden', 'country' => 'DE'];

    #[Test]
    public function anElementAdapterDescribesItsFieldAndValue(): void
    {
        $response = $this->request('http://localhost/_api/headless_forms/' . self::FORM);
        $this->assertMatchesSchema($this->openApiDocument('main'), 'HeadlessFormsInteraction', $response);
        $begun = $this->uncached($response, 200);

        self::assertSame([
            'id' => 'delivery.address',
            'type' => 'AcmeAddress',
            'label' => 'Shipping address',
            'description' => null,
            'required' => false,
            'valuePath' => ['delivery', 'address'],
            'countries' => ['DE', 'AT'],
        ], $begun['definition']['elements'][1]);
        self::assertSame(['name' => null, 'delivery' => ['address' => null]], $begun['values']);
    }

    #[Test]
    public function customValidationAnswersAtThePartsOfTheValue(): void
    {
        $begun = $this->begin(self::FORM);
        $response = $this->submit($begun, ['name' => 'Jane', 'delivery' => ['address' => array_merge(self::ADDRESS, ['postalCode' => '1099', 'city' => ' '])]], action: 'next');
        $this->assertMatchesSchema($this->openApiDocument('main'), 'HeadlessFormsInteraction', $response, 422);
        $page = $this->uncached($response, 422);

        self::assertSame([
            ['path' => ['delivery', 'address', 'postalCode'], 'code' => '1796059002', 'message' => 'Enter a postal code of five digits.'],
            ['path' => ['delivery', 'address', 'city'], 'code' => '1796059003', 'message' => 'Enter a city.'],
        ], $page['fieldErrors']);
        self::assertSame([], $page['formErrors']);
        self::assertSame(array_merge(self::ADDRESS, ['postalCode' => '1099', 'city' => ' ']), $page['values']['delivery']['address'], 'the value as sent');
    }

    #[Test]
    public function aValueTheAdapterRejectsNeverReachesTheForm(): void
    {
        $begun = $this->begin(self::FORM);
        foreach ([
            'another country' => ['country' => 'FR'] + self::ADDRESS,
            'a part missing' => array_diff_key(self::ADDRESS, ['street' => true]),
            'a part more' => self::ADDRESS + ['floor' => '3'],
            'a number' => ['postalCode' => 1099] + self::ADDRESS,
            'a string' => 'Hauptstraße 1, Dresden',
        ] as $case => $address) {
            $error = $this->uncached($this->submit($begun, ['name' => 'Jane', 'delivery' => ['address' => $address]], action: 'next'), 400);
            self::assertSame('invalid_values', $error['code'], $case);
        }
    }

    #[Test]
    public function theSummaryListsTheValueOfAnAdaptedField(): void
    {
        $summary = $this->uncached($this->walk(), 200);

        self::assertSame(
            ['kind' => 'field', 'id' => 'delivery.address', 'type' => 'AcmeAddress', 'label' => 'Shipping address', 'section' => null, 'valuePath' => ['delivery', 'address'], 'value' => array_values(self::ADDRESS)],
            $summary['definition']['summary'][1],
        );
    }

    #[Test]
    public function aFinisherAdapterAnswersTheResultOfItsFinisher(): void
    {
        $summary = $this->uncached($this->walk(), 200);
        $response = $this->submit($summary + ['uid' => self::FORM], []);
        $this->assertMatchesSchema($this->openApiDocument('main'), 'HeadlessFormsCompleted', $response);
        $completed = $this->uncached($response, 200);

        self::assertSame([['finisher' => 'AcmeCrm', 'result' => ['reference' => 'ACME-DRESDEN']], ['finisher' => 'Confirmation']], $completed['completion']['results']);
        self::assertSame('Shipping to Dresden', self::plain($completed['completion']['message']), 'the value reaches finisher placeholders');
    }

    #[Test]
    public function anAdaptedFieldDisabledLaterGivesTheFinishersNoValue(): void
    {
        $begun = $this->begin(1686);
        $method = $this->uncached($this->submit($begun, ['delivery' => ['address' => self::ADDRESS]], action: 'next'), 200) + ['uid' => 1686];

        $completed = $this->uncached($this->submit($method, ['method' => 'pickup']), 200);

        // Like a field without value in the frontend: the placeholder stays.
        self::assertSame([['finisher' => 'AcmeCrm', 'result' => ['reference' => 'ACME-{DELIVERY.ADDRESS.CITY}']]], $completed['completion']['results']);
    }

    #[Test]
    public function aFailingFinisherAdapterKeepsTheEffectOfItsFinisher(): void
    {
        $begun = $this->begin(1686);
        $method = $this->uncached($this->submit($begun, ['delivery' => ['address' => ['city' => 'Fail'] + self::ADDRESS]], action: 'next'), 200) + ['uid' => 1686];

        $failed = $this->uncached($this->submit($method, ['method' => 'post']), 500);

        self::assertSame(['internal_error', 'partial'], [$failed['code'], $failed['outcome']]);
    }

    #[Test]
    public function aFailingAdapterOfAFinisherWithoutEffectTookNoEffect(): void
    {
        $failed = $this->uncached($this->submit($this->begin(1687), ['name' => 'Jane']), 500);

        self::assertSame(['internal_error', 'none'], [$failed['code'], $failed['outcome']]);
    }

    #[Test]
    public function aFinisherAdapterJudgesItsRunAsAnEffect(): void
    {
        $begun = $this->begin(1685);
        $response = $this->submit($begun, ['city' => 'Dresden']);
        $this->assertMatchesSchema($this->openApiDocument('main'), 'HeadlessFormsFailed', $response, 500);
        $failed = $this->uncached($response, 500);

        self::assertSame(['finisher_error', 'partial'], [$failed['code'], $failed['outcome']]);
        self::assertArrayNotHasKey('completion', $failed);
    }

    #[Test]
    public function aFinisherAdapterWithoutResultIsListedWithoutOne(): void
    {
        $response = $this->submit($this->begin(1664), ['name' => 'Jane', 'mode' => 'none']);
        $this->assertMatchesSchema($this->openApiDocument('main'), 'HeadlessFormsCompleted', $response);

        self::assertSame(
            [['finisher' => 'SaveToDatabase'], ['finisher' => 'Probe'], ['finisher' => 'EmailToReceiver']],
            $this->uncached($response, 200)['completion']['results'],
        );
    }

    #[Test]
    public function anAdaptedSubclassOfACoreFinisherRunsAsItIs(): void
    {
        AuditConfirmationFinisher::$names = [];

        $completed = $this->uncached($this->submit($this->begin(1724), ['name' => 'Jane']), 200);

        self::assertSame(['Jane'], AuditConfirmationFinisher::$names);
        self::assertSame([['finisher' => 'AuditConfirmation'], ['finisher' => 'Confirmation']], $completed['completion']['results']);
        self::assertSame('Audited Jane.', self::plain($completed['completion']['message']), 'only the Confirmation answers a message');
    }

    #[Test]
    public function theOpenApiDocumentTypesTheAdapters(): void
    {
        $schemas = $this->openApiDocument('main')['components']['schemas'];

        self::assertContains(['$ref' => '#/components/schemas/HeadlessFormsAcmeAddressElement'], $schemas['HeadlessFormsElement']['oneOf']);
        self::assertSame(['id', 'type', 'label', 'description', 'required', 'valuePath', 'countries'], $schemas['HeadlessFormsAcmeAddressElement']['required']);
        self::assertSame(['const' => 'AcmeAddress'], $schemas['HeadlessFormsAcmeAddressElement']['properties']['type']);
        self::assertContains('AcmeAddress', $schemas['HeadlessFormsSummaryField']['properties']['type']['enum']);
        self::assertSame(['street', 'postalCode', 'city', 'country'], end($schemas['HeadlessFormsSubmittedValues']['additionalProperties']['anyOf'])['required']);
        $results = $schemas['HeadlessFormsCompleted']['properties']['completion']['properties']['results']['items']['oneOf'];
        self::assertContains(['$ref' => '#/components/schemas/HeadlessFormsAcmeCrmFinisherResult'], $results);
        self::assertContains(['$ref' => '#/components/schemas/HeadlessFormsProbeFinisherResult'], $results);
        self::assertSame(['const' => 'AcmeCrm'], $schemas['HeadlessFormsAcmeCrmFinisherResult']['properties']['finisher']);
        self::assertSame(['finisher'], $schemas['HeadlessFormsAcmeCrmFinisherResult']['required'], 'an adapter may answer no result of a run');
        self::assertSame(['finisher'], array_keys($schemas['HeadlessFormsProbeFinisherResult']['properties']), 'an adapter without result types none');
    }

    /**
     * The delivery form at its SummaryPage.
     */
    private function walk(): ResponseInterface
    {
        $begun = $this->begin(self::FORM);

        return $this->submit($begun, ['name' => 'Jane', 'delivery' => ['address' => self::ADDRESS]], action: 'next');
    }
}
