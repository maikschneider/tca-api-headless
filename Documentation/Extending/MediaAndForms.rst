..  _extending-media-and-forms:

==================================
Extend media and form delivery
==================================

Register your interface implementations as services with
``autoconfigure: true``. The interfaces add their own tags; no changes to
this extension are needed.

Add an online media provider
============================

..  code-block:: php

    use MaikSchneider\TcaApiHeadless\Media\OnlineMediaProvider;
    use TYPO3\CMS\Core\Resource\FileReference;

    final class DailymotionProvider implements OnlineMediaProvider
    {
        public function extension(): string
        {
            return 'dailymotion';
        }

        public function embedUrl(FileReference $media, string $id): string
        {
            return 'https://geo.dailymotion.com/player.html?video=' . rawurlencode($id)
                . ($media->getProperty('autoplay') ? '&autoplay=1' : '');
        }
    }

Register the corresponding TYPO3 online media helper in
``$GLOBALS['TYPO3_CONF_VARS']['SYS']['fal']['onlineMediaHelpers']``. Its file
extension identifies your provider; the helper supplies the id and public
URL, and ``embedUrl()`` supplies the player URL, never iframe markup.
YouTube and Vimeo already have providers. The service tag is
``tca_api_headless.online_media_provider``.

Without a provider, the file is left out and an error is logged. Only one
provider may claim an extension: a duplicate empties the file columns and logs
an error. In both cases TCA API's debug mode fails the response. Your
frontend controls consent and its ``frame-src`` CSP.

Supply local video posters
==========================

..  code-block:: php

    use MaikSchneider\TcaApiHeadless\Media\VideoPoster;
    use TYPO3\CMS\Core\Resource\File;
    use TYPO3\CMS\Core\Resource\FileReference;

    final class SameNamePoster implements VideoPoster
    {
        public function poster(FileReference $video): File|FileReference|null
        {
            $file = $video->getOriginalFile();
            $name = $file->getNameWithoutExtension() . '.jpg';
            $folder = $file->getParentFolder();
            $poster = $folder->hasFile($name) ? $folder->getFile($name) : null;

            return $poster instanceof File ? $poster : null;
        }
    }

The first provider returning an image wins; without one, ``poster`` is
``null``. The tag is ``tca_api_headless.video_poster``. The image is scaled
to ``tca_api_headless.images.maxWidth`` and sent as an absolute URL. A scaling
failure returns ``null`` and logs an error. Metadata edits invalidate cached
responses containing the video.

Adapt a form field
==================

..  code-block:: php

    use MaikSchneider\TcaApiHeadless\Form\FormElementAdapter;
    use TYPO3\CMS\Form\Domain\Model\FormElements\FormElementInterface;
    use TYPO3\CMS\Form\Domain\Runtime\FormRuntime;

    final class ReferenceAdapter implements FormElementAdapter
    {
        public function type(): string { return 'ProjectReference'; }

        public function describe(FormElementInterface $element, FormRuntime $runtime): array
        {
            return [];
        }

        public function schema(): array { return []; }

        public function valueSchema(): array
        {
            return ['type' => ['string', 'null']];
        }

        public function value(mixed $value): mixed
        {
            return is_string($value) ? $value : null;
        }

        public function argument(mixed $value, array $element): mixed
        {
            return is_string($value) ? $value : null;
        }
    }

Register ``ProjectReference`` as a field in your EXT:form prototype.
The adapter describes an unsupported field type, not a section. Its tag is
``tca_api_headless.form_element_adapter``. EXT:form still maps and validates
submitted values.

..  list-table:: Element adapter methods
    :header-rows: 1

    *   -   Method
        -   Contract
    *   -   ``type(): string``
        -   The prototype's element type.
    *   -   ``describe(FormElementInterface $element, FormRuntime $runtime): array``
        -   Properties beyond ``id``, ``type``, ``label``, ``description``,
            ``required`` and ``valuePath``.
    *   -   ``schema(): array``
        -   A map of those extra properties to their JSON Schemas.
    *   -   ``valueSchema(): array``
        -   JSON Schema for the answered and submitted value.
    *   -   ``value(mixed $value): mixed``
        -   EXT:form's value converted for ``values``; ``null`` means no value.
    *   -   ``argument(mixed $value, array $element): mixed``
        -   Decoded input (objects are ``\stdClass``) and the element as last
            shown. Return the value to bind; ``null`` rejects it with ``400``
            ``invalid_values`` before binding.

A value may be an object one level deep; its field identifier may therefore
have at most seven segments. Summary pages use
``StringableFormElementInterface`` when available, otherwise a list of the
value's strings. Custom validators need no adapter: register them in
``validatorsDefinition``. Property errors appear below the field's
``valuePath``, such as ``["delivery", "address", "postalCode"]``.

Adapt a finisher
================

..  code-block:: php

    use MaikSchneider\TcaApiHeadless\Form\FormFinisherAdapter;
    use TYPO3\CMS\Form\Domain\Finishers\FinisherContext;

    final class CrmAdapter implements FormFinisherAdapter
    {
        public function identifier(): string { return 'ProjectCrm'; }
        public function implementation(): string { return ProjectCrmFinisher::class; }
        public function hasEffect(): bool { return true; }

        public function result(FinisherContext $finisherContext): ?array
        {
            return ['reference' => (string)$finisherContext->getFinisherVariableProvider()
                ->get('ProjectCrm', 'reference')];
        }

        public function resultSchema(): ?array
        {
            return [
                'type' => 'object',
                'properties' => ['reference' => ['type' => 'string']],
                'required' => ['reference'],
                'additionalProperties' => false,
            ];
        }
    }

Register your existing ``ProjectCrmFinisher`` in the prototype's
``finishersDefinition`` under ``ProjectCrm``. The service tag is
``tca_api_headless.form_finisher_adapter``. ``implementation(): string`` must
return its exact implementation class (a ``FinisherInterface`` class name).
``hasEffect(): bool`` declares whether a successful run leaves an effect;
a later failure is then ``partial``.

``result(FinisherContext $finisherContext): ?array`` returns safe result data,
not secrets or raw third-party responses. Return ``null`` for no result;
the run remains listed. ``resultSchema(): ?array`` describes it, or returns
``null`` when there is never a result. A cancellation completes the form and
keeps the result. A finisher exception fails the interaction; an exception
from ``result()`` gives ``internal_error`` with the effect still counted.

..  list-table:: Adapter registration and client contract
    :header-rows: 1

    *   -   Situation
        -   Result
    *   -   Adapted field or finisher
        -   ``<type>Element`` joins ``Element`` with a constant ``type``;
            its value schema joins ``Values`` and ``SubmittedValues``, its
            type joins ``SummaryField``. ``<identifier>FinisherResult`` joins
            ``completion.results`` with a constant ``finisher``.
    *   -   Name not starting with a letter, non-alphanumeric name,
            duplicate adapter, or replacement of a built-in type/finisher
        -   Forms and OpenAPI generation fail.
    *   -   Unsupported field/finisher or mismatched implementation class
        -   ``501`` before finishers run.
    *   -   Client encounters an unknown element type
        -   Show an unsupported-form message, not a partly usable form.

Scan quarantined uploads
========================

..  code-block:: php

    use MaikSchneider\TcaApiHeadless\Form\Upload\BeforeUploadLeavesQuarantineEvent;
    use TYPO3\CMS\Core\Attribute\AsEventListener;

    #[AsEventListener('my-scanner/scan-upload')]
    final readonly class ScanUpload
    {
        public function __construct(private VirusScanner $scanner) {}

        public function __invoke(BeforeUploadLeavesQuarantineEvent $event): void
        {
            if (!$this->scanner->isClean($event->getFile()->getForLocalProcessing(false))) {
                $event->reject('The file contains malware.');
            }
        }
    }

Each file of an enabled field passes the event on submit, before leaving
quarantine and before finishers run. The first rejection stops propagation.
The field's page returns with an error; the file stays in quarantine until
interaction cleanup. Call ``reject()`` without a message for the localized
default.

The event's public API is:

..  code-block:: php

    public function __construct(
        FileInterface $file,
        string $formIdentifier,
        string $fieldIdentifier,
        ServerRequestInterface $request,
    );
    public function getFile(): FileInterface;
    public function getFormIdentifier(): string;
    public function getFieldIdentifier(): string;
    public function getRequest(): ServerRequestInterface;
    public function reject(string $message = ''): void;
    public function isRejected(): bool;
    public function getRejection(): ?string;
    public function isPropagationStopped(): bool;

``FileInterface`` is TYPO3's FAL interface; ``ServerRequestInterface`` is
PSR-7. ``getRejection()`` is ``null`` until rejection and may then be an empty
string for the default message.
