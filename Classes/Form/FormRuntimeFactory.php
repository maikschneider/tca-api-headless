<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Form;

use MaikSchneider\TcaApiHeadless\Form\Finisher\ApiConfirmationFinisher;
use MaikSchneider\TcaApiHeadless\Form\Finisher\ApiFlashMessageFinisher;
use MaikSchneider\TcaApiHeadless\Form\Finisher\ApiRedirectFinisher;
use MaikSchneider\TcaApiHeadless\Form\Finisher\FinisherObservation;
use MaikSchneider\TcaApiHeadless\Form\Finisher\ObservedFinisher;
use MaikSchneider\TcaApiHeadless\Form\Renderer\InteractionRenderer;
use MaikSchneider\TcaApiHeadless\Form\Upload\FormUploads;
use MaikSchneider\TcaApiHeadless\Form\Upload\QuarantineUploadConverter;
use MaikSchneider\TcaApiHeadless\Form\Upload\Uploads;
use Psr\Http\Message\ServerRequestInterface;
use Symfony\Component\ExpressionLanguage\SyntaxError;
use TYPO3\CMS\Core\Configuration\FlexForm\FlexFormTools;
use TYPO3\CMS\Core\Crypto\HashAlgo;
use TYPO3\CMS\Core\Crypto\HashService;
use TYPO3\CMS\Core\Http\Stream;
use TYPO3\CMS\Core\Information\Typo3Version;
use TYPO3\CMS\Core\Service\FlexFormService;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\TypoScript\AST\Node\RootNode;
use TYPO3\CMS\Core\TypoScript\FrontendTypoScript;
use TYPO3\CMS\Core\Utility\ArrayUtility;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Configuration\ConfigurationManagerInterface;
use TYPO3\CMS\Extbase\Mvc\ExtbaseRequestParameters;
use TYPO3\CMS\Extbase\Mvc\Request;
use TYPO3\CMS\Extbase\Validation\ValidatorResolver;
use TYPO3\CMS\Form\Domain\Configuration\ArrayProcessing\ArrayProcessing;
use TYPO3\CMS\Form\Domain\Configuration\ArrayProcessing\ArrayProcessor;
use TYPO3\CMS\Form\Domain\Configuration\ConfigurationService;
use TYPO3\CMS\Form\Domain\Configuration\FormDefinition\Converters\FinisherOptionsFlexFormOverridesConverter;
use TYPO3\CMS\Form\Domain\Configuration\FormDefinition\Converters\FlexFormFinisherOverridesConverterDto;
use TYPO3\CMS\Form\Domain\Factory\ArrayFormFactory;
use TYPO3\CMS\Form\Domain\Finishers\ConfirmationFinisher;
use TYPO3\CMS\Form\Domain\Finishers\FlashMessageFinisher;
use TYPO3\CMS\Form\Domain\Finishers\RedirectFinisher;
use TYPO3\CMS\Form\Domain\Model\FormDefinition;
use TYPO3\CMS\Form\Domain\Model\FormElements\FileUpload;
use TYPO3\CMS\Form\Domain\Model\FormElements\Page;
use TYPO3\CMS\Form\Domain\Runtime\FormRuntime;
use TYPO3\CMS\Form\Domain\Runtime\FormState;
use TYPO3\CMS\Form\Exception as FormException;
use TYPO3\CMS\Form\Mvc\Configuration\ConfigurationManagerInterface as FormConfigurationManagerInterface;
use TYPO3\CMS\Form\Mvc\Persistence\FormPersistenceManagerInterface;
use TYPO3\CMS\Form\Mvc\Validation\EmptyValidator;
use TYPO3\CMS\Form\Security\HashScope;
use TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer;

/**
 * Builds the FormRuntime of a form content element the way the form plugin
 * does (definition, FlexForm finisher overrides, uncached content object),
 * with five differences for the API:
 *
 * - the definition is checked against FormSupport before anything is bound,
 *   and the form again once it is built,
 * - upload fields store their files in the quarantine (FormUploads),
 * - every finisher runs wrapped in an ObservedFinisher, in its native order,
 * - the definition renders with the InteractionRenderer,
 * - a submission of the last page is prepared by FormCompletion.
 *
 * TYPO3 13 keeps the names of honeypot fields in the frontend session, which
 * API clients don't have: there the native honeypot is replaced by one whose
 * name the interaction store keeps. TYPO3 14 keeps it in the form state.
 *
 * @internal
 */
final readonly class FormRuntimeFactory
{
    public function __construct(
        private PageTypoScript $pageTypoScript,
        private ConfigurationManagerInterface $extbaseConfigurationManager,
        private FormPersistenceManagerInterface $formPersistenceManager,
        private FormSupport $formSupport,
        private FormCompletion $formCompletion,
        private HashService $hashService,
        private FormUploads $formUploads,
    ) {
    }

    /**
     * The form of a content element, bound to a request without submission
     * (the first page) or with one: the values of the page at index $page
     * and the action the visitor chose there. Only "submit" can lead past the
     * last page, to the finishers; any other action that would (a hook ending
     * the form early) stays on the page.
     *
     * @param array<string, mixed> $contentElement the overlaid tt_content row
     * @param array{definition: string, formState: string, values: \stdClass, fields: array<string, FieldShape>, page: int, action: 'next'|'back'|'submit'}|null $submission
     *        with the hash of the definition the interaction began with and the fields the page showed, as they were shown
     * @param Uploads $uploads where the files of upload fields wait, and those the submission sent
     * @throws UnsupportedFormConfiguration before anything is bound
     * @throws FormDefinitionChanged before anything is bound
     * @throws InvalidFormValues before anything is bound
     */
    public function create(array $contentElement, ServerRequestInterface $request, string $honeypot, ?array $submission, FinisherObservation $observation, Uploads $uploads): BoundForm
    {
        $frontendRequest = $this->frontendRequest($contentElement, $request);

        return $this->withRequest($frontendRequest, function () use ($contentElement, $frontendRequest, $honeypot, $submission, $observation, $uploads): BoundForm {
            $definition = $this->definition($contentElement, $frontendRequest);
            $prototype = GeneralUtility::makeInstance(ConfigurationService::class)->getPrototypeConfiguration((string)($definition['prototypeName'] ?? 'standard'));
            $this->formSupport->assertSupported($definition, $prototype);
            FormSupport::assertNoSelfEmbedding($definition, $prototype, EmbeddedContent::identities($contentElement));
            // What the finishers run with: the definition and the prototype it inherits from.
            $definitionHash = hash('sha256', serialize([$definition, $prototype]));
            $arguments = [];
            $page = $submission['page'] ?? 0;
            if ($submission !== null) {
                if (!hash_equals($submission['definition'], $definitionHash)) {
                    throw new FormDefinitionChanged('The form definition changed since the interaction began.', 1796050013);
                }
                // EXT:form maps the values of the page the visitor submitted only; values of fields
                // it didn't show would still reach the conditions.
                $values = $this->formUploads->arguments(FormValues::arguments($submission['values'], $submission['fields']), $submission['fields'], $uploads);
                // The server's arguments win over values of the same name.
                // The page indexes the native navigation buttons send.
                $arguments = ['__state' => $submission['formState'], '__currentPage' => match ($submission['action']) {
                    'next' => $page + 1,
                    'back' => $page - 1,
                    'submit' => \count((array)$definition['renderables']),
                }] + $values;
            }
            $form = GeneralUtility::makeInstance(ArrayFormFactory::class)->build($definition, null, $frontendRequest);
            $this->formSupport->assertBuilt($form);
            $this->quarantineUploads($form, $uploads);
            $form->setRendererClassName(InteractionRenderer::class);
            $emptyValidator = null;
            $honeypotElement = null;
            if ((new Typo3Version())->getMajorVersion() < 14) {
                $emptyValidator = GeneralUtility::makeInstance(ValidatorResolver::class)->createValidator(EmptyValidator::class, [], $frontendRequest);
                if ($emptyValidator === null) {
                    throw new \LogicException('The honeypot validator could not be created.', 1796050009);
                }
                $form->setRenderingOption('honeypot', ['enable' => false]);
                $honeypotElement = $form->getPageByIndex($page)->createElement($honeypot, 'Honeypot');
                $honeypotElement->addValidator($emptyValidator);
            }

            $runtime = self::bind($form, $frontendRequest, $arguments);
            if ($runtime->getCurrentPage() === null && $submission !== null) {
                if ($submission['action'] === 'submit') {
                    $this->formCompletion->prepare($runtime);
                } else {
                    $runtime->overrideCurrentPage($page);
                }
            }
            if ($runtime->getCurrentPage() === null) {
                $this->observe($form, $observation);
            }
            $currentPage = $runtime->getCurrentPage();
            if ($currentPage !== null && $currentPage->getIndex() !== $page) {
                if ($honeypotElement !== null) {
                    // Validated on the submitted page, rendered on the current one, like TYPO3 14 does it.
                    $form->getPageByIndex($page)->removeElement($honeypotElement);
                    $currentPage->createElement($honeypot, 'Honeypot')->addValidator($emptyValidator);
                } elseif ($submission !== null && $submission['action'] === 'submit') {
                    self::renderHoneypotOf($runtime, $currentPage);
                }
            }

            return new BoundForm($runtime, $definitionHash);
        });
    }

    /**
     * The form of a content element at the page of index $page, as the form
     * editor previews it: in previewMode, bound to a request without
     * submission and without honeypot. It fails like the live form, upload
     * fields included, but holds no files and never reaches the finishers.
     * Null if the form has no such page.
     *
     * @param array<string, mixed> $contentElement the overlaid tt_content row
     * @throws UnsupportedFormConfiguration
     */
    public function preview(array $contentElement, ServerRequestInterface $request, int $page): ?FormRuntime
    {
        $frontendRequest = $this->frontendRequest($contentElement, $request);
        $site = $request->getAttribute('site');
        $uploads = new Uploads($site instanceof Site ? $this->formUploads->quarantine($site) : null, '');

        return $this->withRequest($frontendRequest, function () use ($contentElement, $frontendRequest, $page, $uploads): ?FormRuntime {
            $definition = $this->definition($contentElement, $frontendRequest);
            $prototype = GeneralUtility::makeInstance(ConfigurationService::class)->getPrototypeConfiguration((string)($definition['prototypeName'] ?? 'standard'));
            $this->formSupport->assertSupported($definition, $prototype);
            FormSupport::assertNoSelfEmbedding($definition, $prototype, EmbeddedContent::identities($contentElement));
            $definition['renderingOptions']['previewMode'] = true;

            $form = GeneralUtility::makeInstance(ArrayFormFactory::class)->build($definition, null, $frontendRequest);
            $this->formSupport->assertBuilt($form);
            if (!$form->hasPageWithIndex($page)) {
                return null;
            }
            $this->quarantineUploads($form, $uploads);
            $form->setRendererClassName(InteractionRenderer::class);
            $form->setRenderingOption('honeypot', ['enable' => false]);
            $runtime = self::bind($form, $frontendRequest, []);
            $runtime->overrideCurrentPage($page);

            return $runtime;
        });
    }

    /**
     * Binds the form to the request of the form plugin with the arguments.
     *
     * @param array<string, mixed> $arguments
     * @throws UnsupportedFormConfiguration
     */
    private static function bind(FormDefinition $form, ServerRequestInterface $frontendRequest, array $arguments): FormRuntime
    {
        $parameters = (new ExtbaseRequestParameters())
            ->setPluginName('Formframework')
            ->setControllerExtensionName('Form')
            ->setControllerName('FormFrontend')
            ->setControllerActionName('perform')
            ->setArguments($arguments);
        try {
            return $form->bind(new Request($frontendRequest->withAttribute('extbase', $parameters)));
        } catch (SyntaxError $exception) {
            // Conditions are evaluated whenever a form is bound, so this fails on GET already.
            throw new UnsupportedFormConfiguration('A condition of a variant is invalid: ' . $exception->getMessage(), 1796050018, $exception);
        } catch (FormException $exception) {
            if (!\in_array($exception->getCode(), [1527186844, 1527186845], true)) {
                throw $exception;
            }
            throw new UnsupportedFormConfiguration('A variant disables the first page.', 1796050019, $exception);
        }
    }

    /**
     * Upload fields store their files in the quarantine: a form with one
     * needs a quarantine folder.
     *
     * @throws UnsupportedFormConfiguration
     */
    private function quarantineUploads(FormDefinition $form, Uploads $uploads): void
    {
        foreach ($form->getRenderablesRecursively() as $renderable) {
            if (!$renderable instanceof FileUpload) {
                continue;
            }
            if ($uploads->quarantine === null) {
                throw new UnsupportedFormConfiguration('Upload fields need the quarantine folder of a storage that is not public.', 1796050023);
            }
            if (!$this->formUploads->canRelease($renderable, $uploads->quarantine)) {
                throw new UnsupportedFormConfiguration('Upload fields need an upload folder outside the quarantine, which no recycler may keep files of.', 1796050024);
            }
            $converter = GeneralUtility::makeInstance(QuarantineUploadConverter::class);
            $converter->setUploads($uploads);
            $form->getProcessingRule($renderable->getIdentifier())->getPropertyMappingConfiguration()->setTypeConverter($converter);
        }
    }

    /**
     * Wraps the finishers FormRuntime runs next, in their order, each in an
     * ObservedFinisher: those of the definition or of the variants that
     * replaced them while the form was bound.
     *
     * @throws UnsupportedFormConfiguration before any finisher runs
     */
    private function observe(FormDefinition $form, FinisherObservation $observation): void
    {
        $finishers = $form->getFinishers();
        $this->formSupport->assertFinishers($finishers);
        $form->setOptions(['finishers' => []], true);
        foreach ($finishers as $finisher) {
            $identifier = FormSupport::finisherIdentifier($finisher);
            if ($finisher instanceof RedirectFinisher && (new Typo3Version())->getMajorVersion() < 14) {
                $finisher = ApiRedirectFinisher::of($finisher);
            }
            // Only EXT:form's own: an adapter's subclass runs as it is.
            if ($finisher::class === ConfirmationFinisher::class) {
                $finisher = ApiConfirmationFinisher::of($finisher);
            }
            if ($finisher::class === FlashMessageFinisher::class) {
                $finisher = ApiFlashMessageFinisher::of($finisher);
            }
            $form->addFinisher(new ObservedFinisher($finisher, $identifier, $observation));
        }
    }

    /**
     * TYPO3 14 adds the honeypot to the current page while binding; a page the
     * completion opens again gets the honeypot it was shown with before.
     */
    private static function renderHoneypotOf(FormRuntime $runtime, Page $page): void
    {
        $form = $runtime->getFormDefinition();
        $honeypot = (array)($form->getRenderingOptions()['honeypot'] ?? []);
        // @phpstan-ignore method.notFound (TYPO3 14 keeps the honeypot names in the form state)
        $name = $runtime->getFormState()?->getHoneypotName($page->getIndex());
        if (($honeypot['enable'] ?? false) === true && \is_string($name) && $form->getElementByIdentifier($name) === null) {
            $page->createElement($name, (string)($honeypot['formElementToUse'] ?? 'Honeypot'));
        }
    }

    /**
     * The native render(): the JSON of the current page, or the finishers
     * after the last page.
     */
    public function render(FormRuntime $runtime): string
    {
        return $this->withRequest($runtime->getRequest(), static fn (): string => (string)$runtime->render());
    }

    /**
     * The form state as the native form submits it in its hidden field.
     */
    public function signState(FormState $state): string
    {
        $serialized = base64_encode(serialize($state));
        if ((new Typo3Version())->getMajorVersion() >= 14) {
            // @phpstan-ignore class.notFound, arguments.count (TYPO3 14 signs the form state with SHA3-256)
            return $this->hashService->appendHmac($serialized, HashScope::FormState->prefix(), HashAlgo::SHA3_256);
        }

        return $this->hashService->appendHmac($serialized, HashScope::FormState->prefix());
    }

    /**
     * Like FormFrontendController::renderAction() of both TYPO3 versions.
     *
     * @param array<string, mixed> $contentElement
     * @return array<string, mixed>
     */
    private function definition(array $contentElement, ServerRequestInterface $request): array
    {
        $flexForm = self::flexFormArray((string)($contentElement['pi_flexform'] ?? ''));
        $settings = (array)($flexForm['settings'] ?? []);
        $persistenceIdentifier = (string)($settings['persistenceIdentifier'] ?? '');
        if ($persistenceIdentifier === '') {
            throw new UnsupportedFormConfiguration('The content element selects no form.', 1796050008);
        }

        $typoScriptSettings = $this->extbaseConfigurationManager->getConfiguration(ConfigurationManagerInterface::CONFIGURATION_TYPE_SETTINGS, 'form');
        if ((new Typo3Version())->getMajorVersion() >= 14) {
            // @phpstan-ignore argument.type (the signature of TYPO3 14: load($identifier, $typoScriptSettings, $request))
            $definition = $this->formPersistenceManager->load($persistenceIdentifier, $typoScriptSettings, $request);
        } else {
            $formSettings = GeneralUtility::makeInstance(FormConfigurationManagerInterface::class)->getYamlConfiguration($typoScriptSettings, true);
            // @phpstan-ignore argument.type (the signature of TYPO3 13: load($identifier, $formSettings, $typoScriptSettings))
            $definition = $this->formPersistenceManager->load($persistenceIdentifier, $formSettings, $typoScriptSettings);
        }
        $definition['persistenceIdentifier'] = $persistenceIdentifier;
        if ((bool)($settings['overrideFinishers'] ?? false)) {
            $definition = $this->overrideFinishers($definition, (string)$contentElement['pi_flexform']);
        }
        $definition = ArrayUtility::setValueByPath($definition, 'renderingOptions._originalIdentifier', $definition['identifier'], '.');
        $definition['identifier'] .= '-' . (int)$contentElement['uid'];

        return $definition;
    }

    /**
     * The finisher options an editor overrides in the content element, like
     * FormFrontendController::overrideByFlexFormSettings().
     *
     * @param array<string, mixed> $definition
     * @return array<string, mixed>
     */
    private function overrideFinishers(array $definition, string $flexFormXml): array
    {
        $flexForm = GeneralUtility::xml2array($flexFormXml);
        if (!\is_array($flexForm) || !isset($definition['finishers'])) {
            return $definition;
        }
        $prototypeName = (string)($definition['prototypeName'] ?? 'standard');
        $prototype = GeneralUtility::makeInstance(ConfigurationService::class)->getPrototypeConfiguration($prototypeName);
        foreach ($definition['finishers'] as $index => $finisher) {
            $identifier = (string)$finisher['identifier'];
            $sheetIdentifier = md5($definition['persistenceIdentifier'] . $prototypeName . $definition['identifier'] . $identifier);
            $sheetSettings = $this->sheetSettings($flexForm, $sheetIdentifier);
            if (!isset($sheetSettings['finishers'][$identifier])) {
                continue;
            }
            $prototypeFinisher = $prototype['finishersDefinition'][$identifier] ?? [];
            $converterDto = GeneralUtility::makeInstance(FlexFormFinisherOverridesConverterDto::class, $prototypeFinisher, $finisher, $identifier, $sheetSettings);
            GeneralUtility::makeInstance(ArrayProcessor::class, $prototypeFinisher['FormEngine']['elements'] ?? [])->forEach(
                GeneralUtility::makeInstance(
                    ArrayProcessing::class,
                    'modifyFinisherOptionsFromFlexFormOverrides',
                    '^(.*)(?:\.config\.type|\.section)$',
                    GeneralUtility::makeInstance(FinisherOptionsFlexFormOverridesConverter::class, $converterDto),
                ),
            );
            $definition['finishers'][$index] = $converterDto->getFinisherDefinition();
        }

        return $definition;
    }

    /**
     * @param array<string, mixed> $flexForm
     * @return array<string, mixed>
     */
    private function sheetSettings(array $flexForm, string $sheetIdentifier): array
    {
        if (!isset($flexForm['data'][$sheetIdentifier])) {
            return [];
        }
        $xml = GeneralUtility::makeInstance(FlexFormTools::class)->flexArray2Xml(['data' => [$sheetIdentifier => $flexForm['data'][$sheetIdentifier]]]);

        return (array)(self::flexFormArray($xml)['settings'] ?? []);
    }

    /**
     * @return array<string, mixed>
     */
    private static function flexFormArray(string $xml): array
    {
        if ((new Typo3Version())->getMajorVersion() >= 14) {
            // @phpstan-ignore method.notFound (TYPO3 14 moved the conversion here)
            return GeneralUtility::makeInstance(FlexFormTools::class)->convertFlexFormContentToArray($xml);
        }

        // TYPO3 13 converts FlexForm data with this service only.
        return GeneralUtility::makeInstance(FlexFormService::class)->convertFlexFormContentToArray($xml);
    }

    /**
     * The request of the form plugin rendering the content element uncached
     * (EXT:form processes submissions of uncached plugins only).
     *
     * @param array<string, mixed> $contentElement
     */
    private function frontendRequest(array $contentElement, ServerRequestInterface $request): ServerRequestInterface
    {
        $site = $request->getAttribute('site');
        if (!$site instanceof Site) {
            throw new \LogicException('A form is rendered in a site only.', 1796050009);
        }
        $contentObject = GeneralUtility::makeInstance(ContentObjectRenderer::class);
        $contentObject->setRequest($request);
        $contentObject->start($contentElement, 'tt_content');
        $contentObject->setUserObjectType(ContentObjectRenderer::OBJECTTYPE_USER_INT);

        // The form gets the submitted values as arguments; the body of the API request, with
        // any password in it, stays out of reach of finisher placeholders, parsed or not.
        $frontendRequest = $request
            ->withBody(new Stream('php://temp', 'r'))
            ->withParsedBody(null)
            ->withAttribute('currentContentObject', $contentObject)
            ->withAttribute('frontend.typoscript', $this->frontendTypoScript((int)$contentElement['pid'], $site, $request));
        $contentObject->setRequest($frontendRequest);
        $this->extbaseConfigurationManager->setRequest($frontendRequest);

        return $frontendRequest;
    }

    /**
     * TYPO3 13 registers form YAML only through plugin.tx_form, so the form
     * gets the TypoScript of its page there. TYPO3 14 discovers form YAML
     * itself; the form gets no TypoScript and plugin.tx_form is ignored.
     */
    private function frontendTypoScript(int $pageId, Site $site, ServerRequestInterface $request): FrontendTypoScript
    {
        if ((new Typo3Version())->getMajorVersion() < 14) {
            return $this->pageTypoScript->of($pageId, $site, $request);
        }
        $typoScript = new FrontendTypoScript(new RootNode(), [], [], []);
        $typoScript->setSetupArray([]);
        $typoScript->setConfigArray([]);

        return $typoScript;
    }

    /**
     * EXT:form reads parts of its configuration from $GLOBALS['TYPO3_REQUEST'].
     *
     * @template T
     * @param \Closure(): T $callback
     * @return T
     */
    private function withRequest(ServerRequestInterface $request, \Closure $callback): mixed
    {
        $previous = $GLOBALS['TYPO3_REQUEST'] ?? null;
        $GLOBALS['TYPO3_REQUEST'] = $request;
        try {
            return $callback();
        } finally {
            $GLOBALS['TYPO3_REQUEST'] = $previous;
        }
    }
}
