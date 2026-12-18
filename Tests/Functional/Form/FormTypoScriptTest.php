<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Form;

use MaikSchneider\TcaApiHeadless\Tests\Functional\Form\Fixture\ContactFormOverrides;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Information\Typo3Version;

/**
 * The frontend TypoScript a form gets: on TYPO3 13 the page's, the only way
 * to register form YAML there; on TYPO3 14 none, so plugin.tx_form overrides
 * are ignored and AfterFormDefinitionLoadedEvent or core's label overrides
 * take their place.
 */
final class FormTypoScriptTest extends AbstractFormTestCase
{
    protected function setUp(): void
    {
        // TYPO3 14 renamed SYS/locallangXMLOverride to LANG/resourceOverrides.
        $labelOverrides = ['EXT:forms_fixture/Resources/Private/Language/forms.xlf' => ['EXT:forms_fixture/Resources/Private/Language/forms.override.xlf']];
        $this->configurationToUseInTestInstance['SYS']['locallangXMLOverride'] = $labelOverrides;
        $this->configurationToUseInTestInstance['LANG']['resourceOverrides'] = $labelOverrides;
        parent::setUp();
        $this->setUpFrontendRootPage(1, ['EXT:form/Configuration/Sets/Form/setup.typoscript', 'EXT:tca_api_headless/Tests/Functional/Fixtures/TypoScript/form-overrides.typoscript']);
    }

    protected function tearDown(): void
    {
        ContactFormOverrides::$enabled = false;
        parent::tearDown();
    }

    #[Test]
    public function typoScriptOverridesApplyOnTypo3ThirteenOnly(): void
    {
        $interaction = $this->begin(1600);
        $afterSubmission = $this->uncached($this->submit($interaction, ['name' => 'Jane', 'email' => 'jane@example.com', 'topic' => 'support', 'message' => 'Hi']), 422);

        $applied = (new Typo3Version())->getMajorVersion() < 14;
        foreach ([$interaction, $afterSubmission] as $data) {
            $elements = array_column($data['definition']['elements'], null, 'id');
            self::assertSame($applied ? 'Email address' : 'Email', $elements['email']['label'], 'formDefinitionOverrides');
            self::assertSame($applied ? 'We never share it' : null, $elements['email']['description'], 'yamlSettingsOverrides');
            self::assertSame($applied ? 'Full name' : 'Your name', $elements['name']['label'], '_LOCAL_LANG');
        }
    }

    #[Test]
    public function definitionsAreOverriddenByAfterFormDefinitionLoadedEvent(): void
    {
        ContactFormOverrides::$enabled = true;

        $elements = array_column($this->begin(1600)['definition']['elements'], null, 'id');

        self::assertSame('Your message', $elements['details']['children'][0]['label']);
    }

    #[Test]
    public function labelsAreOverriddenByCoreLabelOverrides(): void
    {
        $elements = array_column($this->begin(1600)['definition']['elements'], null, 'id');

        self::assertSame([['value' => 'sales', 'label' => 'Sales'], ['value' => 'support', 'label' => 'Customer care']], $elements['topic']['options']);
    }
}
