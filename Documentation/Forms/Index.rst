..  _forms:

===============================
Enable forms on a headless site
===============================

..  code-block:: yaml
    :caption: config/sites/main/settings.yaml

    tca_api_headless.forms.enabled: true
    tca_api_headless.fallbackCTypes:
      - form_formframework

Your editors select an EXT:form definition in a :guilabel:`Form` content
element. The API uses that definition, its editor-overridden finisher options
and EXT:form's validation and finishers. Page responses contain only the
content entry, never an interaction. They remain cacheable.

Set up the site
===============

#.  Install ``typo3/cms-form`` and enable PHP's ``sodium`` extension.
#.  Add the site sets ``typo3/form`` and ``maikschneider/tca-api-headless``.
#.  Apply the settings above. Preserve any other entries in ``fallbackCTypes``.
#.  For another frontend origin, add it to
    ``tca_api_headless.forms.allowedOrigins`` and allow it in TCA API's CORS
    configuration. The site origin and the origin of ``frontendBase`` are
    already accepted. Cross-site browser POSTs without ``Origin`` are rejected.
#.  Schedule ``vendor/bin/typo3 tca-api-headless:forms:clean-up`` every five
    minutes. It ends abandoned runs and removes expired interactions and uploads.
#.  Monitor ``vendor/bin/typo3 tca-api-headless:forms:health``. It reports
    orphaned runs and overdue clean-up. See :doc:`../Deployment/Index` for options.

Use :doc:`Protocol` to connect your frontend and :doc:`Fields` to render elements.
Interaction responses always send ``Cache-Control: no-store``. Add rate limits
at your proxy or web server.

Supported definitions
=====================

..  list-table::
    :header-rows: 1
    :widths: 20 80

    *   - Kind
        - Supported types
    *   - Pages
        - Page; SummaryPage without elements
    *   - Text and dates
        - Text, Email, Telephone, Url, Number, Textarea, Hidden, Date, DatePicker
    *   - Passwords
        - Password, AdvancedPassword
    *   - Choices
        - Checkbox, RadioButton, SingleSelect, CountrySelect, MultiCheckbox, MultiSelect
    *   - Structure and display
        - Fieldset, GridRow, GridColumn, StaticText, ContentElement, Honeypot
    *   - Uploads
        - FileUpload, ImageUpload
    *   - Finishers
        - SaveToDatabase, EmailToReceiver, EmailToSender, Confirmation, Redirect,
          DeleteUploads, FlashMessage, Closure

Other elements and finishers need adapters. Validators registered in the
prototype need no adapter. See :doc:`../Extending/MediaAndForms`.

An unsupported definition answers ``501 unsupported_form_configuration`` on
GET and POST, before finishers run. This includes other page types, unsupported
variants or hook-added elements, overlapping field paths, self-embedding forms
and upload fields without valid storage. See :doc:`Protocol` for variant rules.

..  _forms-typoscript:

Configure definitions without TypoScript
========================================

..  code-block:: php
    :caption: EXT:my_sitepackage/Classes/EventListener/ContactFormOverrides.php

    namespace MyVendor\MySitepackage\EventListener;

    use TYPO3\CMS\Core\Attribute\AsEventListener;
    use TYPO3\CMS\Form\Mvc\Persistence\Event\AfterFormDefinitionLoadedEvent;

    #[AsEventListener('my-sitepackage/contact-form-overrides')]
    final readonly class ContactFormOverrides
    {
        public function __invoke(AfterFormDefinitionLoadedEvent $event): void
        {
            if ($event->getPersistenceIdentifier() !== 'EXT:my_sitepackage/Resources/Private/Forms/contact.form.yaml') {
                return;
            }
            $definition = $event->getFormDefinition();
            $definition['renderables'][0]['renderables'][1]['label'] = 'Your email';
            $event->setFormDefinition($definition);
        }
    }

..  versionchanged:: 1.0.0
    On TYPO3 14.3, forms no longer get frontend TypoScript. Up to 0.8,
    the TypoScript overrides below applied on both cores.

On TYPO3 14.3, EXT:form discovers YAML in ``Configuration/Form/<Set>/``.
The API loads no frontend TypoScript. ``formDefinitionOverrides``,
``yamlSettingsOverrides`` and ``_LOCAL_LANG`` under ``plugin.tx_form`` do not
apply. Put prototype settings in extension form YAML instead.

On TYPO3 13.4, forms receive their page's frontend TypoScript to discover
``plugin.tx_form.settings.yamlConfigurations``. Its conditions see the API
request. The overrides apply; ``formDefinitionOverrides`` run after the event.

For labels, use ``LANG.resourceOverrides`` in ``TYPO3_CONF_VARS`` on 14.3 or
``SYS.locallangXMLOverride`` on 13.4. These overrides are installation-wide.
For site-specific labels, use a separate translation file in
``renderingOptions.translation.translationFiles``.

..  _forms-uploads:

Prepare upload storage
======================

..  code-block:: yaml
    :caption: config/sites/main/settings.yaml

    tca_api_headless.forms.uploads.quarantineFolder: '2:/form-quarantine/'
    tca_api_headless.forms.uploads.maxFileSize: 10485760
    tca_api_headless.forms.uploads.maxFiles: 10

Create the folder in an online, writable, non-public FAL storage. Replace
``2`` with its storage uid. Neither quarantine nor the final upload folder
may retain deleted files in a recycler. Set each field's ``saveToFileMount``
outside quarantine. The limits cap bytes per file and uploads per interaction.
Also configure PHP and proxy upload limits.

Files wait in quarantine until submission. Each enabled field's files pass
``BeforeUploadLeavesQuarantineEvent`` before moving to their final folder.
A scanner rejection returns the field's page with errors. Finishers then see
the moved files, including ``attachUploads`` in mail finishers and
DeleteUploads. Clean-up removes expired and unowned quarantine folders.
See :doc:`Fields` for multipart requests and :doc:`../Extending/MediaAndForms`
for scanners.

..  _forms-preview:

Preview without submitting
==========================

..  code-block:: http

    GET /_api/headless_forms/42?page=1
    X-TCA-API-Preview: 1
    Cookie: be_typo_user=<backend-session>

Administrators can inspect any page, including disabled ones, with default
values and their workspace changes. ``page`` is zero-based; it defaults to
``0`` and is ignored for live requests. The answer has ``status: preview``,
``pageCount``, ``definition``, ``values`` and ``actions``, but no ``state``.
It starts no interaction or frontend session, keeps no files and runs no
finishers. Hooks and events receive ``previewMode``.

An invalid index answers ``400 invalid_request``; a missing page answers
``404 page_not_found``. Unsupported forms still answer ``501``. Other backend
users receive ``403``. See :doc:`../Preview/Index` for cookie forwarding.

..  toctree::
    :hidden:

    Fields
    Protocol
