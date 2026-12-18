..  _forms:

=====
Forms
=====

The resource ``headless_forms`` serves forms of EXT:form that editors place
with the content element :guilabel:`Form`. EXT:form stays in charge: the API
binds the form definition of the content element, with the finisher settings
the editor overrode, to EXT:form's own runtime. Validation, processing rules
and finishers are EXT:form's; the API only renders the current page as JSON
and keeps track of each interaction.

Setup
=====

#.  Require EXT:form: ``composer require typo3/cms-form``. The extension
    requires PHP's ``sodium`` extension (TYPO3 14 does too): it encrypts the
    stored state of form interactions.
#.  Add the site sets ``typo3/form`` and ``maikschneider/tca-api-headless``
    to the site.
#.  Set :confval:`tca_api_headless.forms.enabled <tca-api-headless-forms-enabled>`
    to ``true``.
#.  For a frontend on another origin, list it in
    :confval:`tca_api_headless.forms.allowedOrigins <tca-api-headless-forms-allowedorigins>`
    and enable TCA API's CORS settings for it.
#.  Schedule the clean-up, e.g. every five minutes:
    ``vendor/bin/typo3 tca-api-headless:forms:clean-up``. It ends abandoned
    submissions and deletes expired interactions, see
    :ref:`deployment`.
#.  Let a monitor run ``vendor/bin/typo3 tca-api-headless:forms:health``: it
    fails when runs are orphaned or the clean-up stopped, see
    :ref:`deployment`.

The form content element is a page region entry like any content type in
``fallbackCTypes`` (add ``form_formframework``). Pages never contain an
interaction, so they stay cacheable.

..  _forms-typoscript:

TypoScript
----------

The API reads no TypoScript, with one exception that ends with TYPO3 13
support:

TYPO3 14
    A form gets no frontend TypoScript. EXT:form discovers form YAML in
    ``Configuration/Form/<Set>/`` itself. ``plugin.tx_form.settings.formDefinitionOverrides``,
    ``plugin.tx_form.settings.yamlSettingsOverrides`` and
    ``plugin.tx_form._LOCAL_LANG`` are ignored.

TYPO3 13
    A form gets the frontend TypoScript of its page, because TYPO3 13
    registers form YAML only through ``plugin.tx_form.settings.yamlConfigurations``.
    Conditions see the API request (query, frontend user, language, page),
    and the overrides above apply like in the frontend. Building it costs one
    query and a few milliseconds per form request; it is cached in
    ``cache.typoscript`` and flushed with the pages.

Override form definitions with an ``AfterFormDefinitionLoadedEvent`` listener
instead, on both versions (on TYPO3 13, ``formDefinitionOverrides`` are
applied after it):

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

Override labels with core's label overrides instead of ``_LOCAL_LANG``:
``$GLOBALS['TYPO3_CONF_VARS']['LANG']['resourceOverrides']`` on TYPO3 14,
``$GLOBALS['TYPO3_CONF_VARS']['SYS']['locallangXMLOverride']`` on TYPO3 13,
keyed by the form's translation file. They apply to the whole installation;
labels that differ per page or site need a form definition with its own
translation file (``renderingOptions.translation.translationFiles``). Put
prototype settings into the form YAML of an extension instead of
``yamlSettingsOverrides``.

Interactions
============

``GET /_api/headless_forms/{uid}``
    Begins a new interaction with the form content element: the first page
    of the form with its elements, values, actions, the opaque ``state``
    handle and its ``revision``. Every call begins a new interaction. The
    content element must be visible to the visitor like any content of the
    page, including frontend user groups. With the preview header, it shows a
    page of the form instead and begins nothing, see `Preview`_.

``POST /_api/headless_forms``
    Sends the values of the current page with one of its ``actions``, or
    resumes an interaction after a lost answer (``"intent": "resume"``). A
    submission carries the ``expectedRevision`` and a ``requestId`` that is
    new for every attempt and the same for its retries.

Submissions must be JSON (``415`` otherwise) and come from the site's own
origin, the origin of ``frontendBase`` or an allowed origin. Cross-site
browser requests without an ``Origin`` header are rejected (``403``). No
answer is ever cached (``Cache-Control: no-store``).

Steps
=====

A form of several pages is answered one page at a time, the current one in
``definition.step`` (``id``, ``type``, ``position`` = index of the page,
``label``). ``actions`` lists the buttons of the native form navigation with
their labels, in this order:

``back``
    Back to the previous enabled page. The values sent along are kept but
    not validated, so ``back`` works with invalid values too.
``next``
    Validates the values of the page natively. Invalid values answer the
    same page with ``fieldErrors`` (``422``), valid ones the next enabled
    page (``200``).
``submit``
    Only on the last enabled page: validates its values and runs the
    finishers.

Every answer is the next revision of the interaction; disabled pages are
skipped like in the frontend. Nothing runs before ``submit``: if a ``next``
would end the form (a hook, or a variant disabling all later pages), the page
is answered again, offering ``submit`` once no later page is enabled. An
action the current revision doesn't offer is rejected with ``409``
``action_not_allowed``. ``values`` carries the fields of the current page
only, with what was sent on an earlier visit; values of fields the page
doesn't show (fields of other pages, disabled fields) are ``unknown_values``.
Clients follow ``actions``, not the number of pages.

Summary page
------------

A page of type ``SummaryPage`` (``definition.step.type``) has no fields: it
lists what was entered for review before ``submit``. Its
``definition.summary`` is a list of entries, in the order of the form; on
every other page it is ``null``.

``{"kind": "field"}``
    A field with its ``id``, ``type``, localized ``label``, ``valuePath`` and
    ``value`` as the native summary page displays it: options and countries
    by their localized label, a Date in its ``displayFormat``, a list for
    MultiCheckbox and MultiSelect, ``null`` for no value.
``{"kind": "section"}``
    A Fieldset by its ``label``, before the entries that are part of it.

Every entry names the Fieldset it is part of in ``section`` (its ``id``,
``null`` outside any): the list is flat like the native one, and a field
after a section is not necessarily part of it.

The summary is built on the server from the state of the interaction, like
the frontend builds it: only enabled fields on enabled pages and sections
are listed, so an answer that a later change disabled (a page, a section or
a field after ``back``) is not. Password and AdvancedPassword are never
listed, although the native summary page shows a Password in plain text.
Hidden fields are hidden by the prototype's variants, like in the frontend.
To edit a value, go ``back`` to its page; the page is validated again on
``next``, and ``submit`` on the summary page validates all enabled pages
again before the finishers run (see `Variants, conditions and hooks`_). A
summary page takes no values and has no honeypot (``definition.honeypot`` is
``null``, like in the frontend): anything sent with its actions is
``unknown_values``.

Variants, conditions and hooks
==============================

Variants and their conditions stay on the server and are evaluated by
EXT:form itself, with every variable and function of its expression
language (``formValues``, ``getFormValue()``, ``getRootFormProperty()``,
``stepIdentifier``, ``stepType``, ``finisherIdentifier``, ``site``,
``siteLanguage``, ``request``, ``contentObject``, ``applicationContext`` …).
Clients get the result only: the enabled pages and elements with their
labels, required flags and options. A field that a value on the same page
enables appears with the answer to the next action that sends that value:
``next`` validates it, so a required one answers ``422``.

The frontend hooks of EXT:form (TYPO3 13) and its events (TYPO3 14) run as in
the frontend, from loading and building the form to validating, rendering
and the mail finishers. Hooks and events of the form editor in the backend
don't apply.

Before the finishers run, the API applies the variants again on the values
the finishers get (EXT:form does so before each finisher; while binding, it
applies them before the submitted values enter the form state) and adds
three rules to EXT:form, which only validates the page that was submitted:

*   Every enabled page must still be valid, the submitted one included: a
    later answer can make a field of an earlier page required. The first page
    that no longer is answers ``submit`` with ``422`` and its
    ``fieldErrors``; nothing runs.
*   The finishers get the values of enabled fields only. Values of disabled
    pages, sections and fields stay out of the database, mails and finisher
    placeholders, even if they were sent before a ``back``; so do their
    default values.
*   A condition must not depend on such a value: leaving it out would change
    which fields are enabled while the finishers run. Such a form answers
    ``501`` ``unsupported_form_configuration`` and nothing runs, and so does
    a form whose variants give a disabled field a default value.

Forms are unsupported (``501`` before anything runs) when a variant replaces
the renderer, sets an option EXT:form doesn't know, adds an unknown validator
or has no identifier, when a condition doesn't parse (unknown variables or
functions too), when a variant disables the first page, and when a hook adds
an unsupported element or finisher. A condition that parses but fails while
it is evaluated is an error of the site, like in the frontend: the request
fails, and while the finishers run the run fails (``500`` ``failed``).

Variants of the form and of the prototype's ``Form`` type may replace the
finishers, like in the frontend: the finishers that run are those the
variants left when the form was bound with the submitted values. A variant
whose condition matches only later, while a finisher runs (a
``finisherIdentifier`` condition) or on values only the form state holds
(``formRuntime[…]`` of the last page), replaces nothing that runs. The
replacing finishers must be supported ones: a variant with others answers
``501`` before anything runs, on ``GET`` already when the definition or the
prototype holds it, on ``submit`` when a hook added it. Replacing finishers
run, fail and are owned like the others; their variables (such as
``{SaveToDatabase.insertedUids.0}``) reach the later ones.

Values
======

``values`` is one JSON object along the ``valuePath`` of each field: its
identifier split at the dots, the way EXT:form reads identifiers. A field
``address.city`` is ``{"address": {"city": "Dresden"}}``, a field
``address.line.0`` is ``{"address": {"line": {"0": "Main Street 1"}}}`` (an
object, never a list). The dotted key ``"address.city"`` is no field.

*   A field left out has no value, an empty string ``""`` (or ``[]`` for a
    list) clears it. Answers send ``null`` for a field without value;
    ``null`` is no value to submit.
*   Keys of no field are rejected with ``400`` ``unknown_values``, values of
    another shape than their field (``null``, a number, an object for a
    string) or no option of it with ``400`` ``invalid_values``. Nothing runs.
*   A submission nests objects eight levels deep and carries 100 properties
    and list items in total at most (``400`` ``invalid_request``).
*   ``fieldErrors`` name their field by its ``valuePath``, or a part of its
    value below it. Errors of no field, like a filled honeypot, are
    ``formErrors``.

Forms whose fields share a value path (``address`` and ``address.city``) or
whose identifiers are no value path (an empty or a quoted segment, more
than eight segments or seven for an AdvancedPassword, whose value is an
object, a first segment starting with ``__``) are unsupported.

Answers
=======

``200`` ``completed``
    The finishers ran. ``completion`` holds the messages of
    :guilabel:`Confirmation` finishers, the ``content`` elements
    Confirmation finishers show (see `Content elements`_), the
    ``navigation`` target of a :guilabel:`Redirect` finisher and the
    ``results`` of the finishers that ran, see `Finishers`_. A finisher
    that cancels the remaining ones (``FinisherContext::cancel()``, as a
    Redirect does) completes the form like in the frontend: the finishers
    after it don't run, and ``cancelled`` is ``true``.
``200`` ``active``
    The page a ``next`` or ``back`` led to. Resuming an interaction answers
    its latest revision: ``200`` ``active`` for a new interaction or after
    ``next`` and ``back``.
``422`` ``active``
    Invalid values: the next revision of the same page with ``fieldErrors``.
    Nothing ran. Resuming the interaction answers this again.
``202`` ``processing``
    Another request is running the finishers of this interaction. Resume it
    after ``pollAfterSeconds`` (also sent as ``Retry-After``).
``500`` ``failed``
    A finisher failed. ``outcome`` tells whether
    finishers with effects ran before (``partial``), the failing one may have
    taken effect (``unknown``) or none did (``none``). There is no automatic
    retry: a failed interaction is final. A ``FinisherException``, which
    TYPO3 14 catches and turns into a cancellation, fails with
    ``finisher_exception`` on both versions. A :guilabel:`Redirect` finisher to
    a page outside the site base and the language bases of the site fails
    with ``navigation_rejected``.
``409``, ``410``, ``4xx``, ``501`` ``error``
    A ``code`` such as ``revision_conflict``, ``action_not_allowed``,
    ``request_id_conflict``, ``interaction_terminal``, ``definition_changed``,
    ``interaction_expired``, ``unknown_values``, ``invalid_values`` or
    ``unsupported_form_configuration``.

The OpenAPI document types all of them as closed unions with a constant
``status`` and element ``type``, see :ref:`contract`.

Retries
-------

The API stores the answer of every attempt with its ``requestId``. A retry
with the same ``requestId`` and body gets the stored answer; nothing runs
twice. A finished interaction answers new attempts with ``409``. The run of
the finishers is owned by one request: when its lease runs out, the clean-up
command ends it as ``failed`` (``processing_orphaned``) and never runs it
again.

Requests that submit an interaction at the same time, with the same or other
``requestId`` values, never both run the finishers. One claims the run; the
others answer ``202`` (``processing``, with the owner's ``requestId``) until
it finished, then the stored answer for the owner's ``requestId`` and ``409``
``interaction_terminal`` for any other. A run checks its claim before every
finisher: once the clean-up ended it, it stops and answers the clean-up's
result. CI proves this with parallel requests against real PHP workers
(``Tests/Http/concurrency.test.ts``).

A browser client recovers a lost answer by resuming, never by sending the
values again: the demo's reference renderer shows the stored result, or a
"check again" button when the resume is lost too. CI checks it in Chromium
behind a proxy that loses submissions and answers
(``demo/tests/recovery.browser.ts``): the record and the mail exist once,
focus and notices work with the keyboard in English and German, and a page
of another origin can't submit.

This is no exactly-once guarantee. A mail server or another system outside
TYPO3 can take effect although the request that ran the finisher failed;
such a run is reported as ``partial`` or ``unknown``.

Supported forms
===============

Forms of one or more pages (type ``Page``, and ``SummaryPage`` without
elements) with these elements:

*   Text, Email, Telephone, Url, Number, Textarea, Hidden
*   Date, DatePicker
*   Password, AdvancedPassword
*   Checkbox, RadioButton, SingleSelect, CountrySelect, MultiCheckbox,
    MultiSelect
*   Fieldset, GridRow, GridColumn
*   StaticText, ContentElement
*   FileUpload, ImageUpload, see `Uploads`_
*   Honeypot (EXT:form's spam protection, sent as ``definition.honeypot``:
    a field to send empty and never show; its name can change with every
    revision, so take it from the latest answer)

And every finisher of EXT:form: SaveToDatabase, EmailToReceiver,
EmailToSender, Confirmation, Redirect, DeleteUploads, FlashMessage and
Closure, also where a variant replaces the finishers, see `Finishers`_.
Elements and finishers of other extensions are supported through adapters,
see `Custom elements, validators and finishers`_.

Every other form answers ``501`` ``unsupported_form_configuration`` before
anything runs, on ``GET`` and ``POST``: other page types, other elements,
other finishers, a form that shows its own content element, a form with
upload fields on a site without quarantine folder, and the variants and hooks
listed in `Variants, conditions and hooks`_.

Fields
------

Every field carries ``required`` and its ``valuePath``; the validators stay
on the server. Text, Email, Telephone, Url, Textarea, Password and
AdvancedPassword add ``placeholder``, ``minLength`` and ``maxLength`` (the
tightest StringLength validator).

Checkbox
    ``value`` is what the checked checkbox sends; send ``""`` when it is
    unchecked, like the hidden input of the frontend does. Any other value is
    ``invalid_values``. ``label`` is the plain text of the label,
    ``richLabel`` the label as Portable Text, see `Rich text`_.
RadioButton, SingleSelect
    ``options`` (``value`` and the localized ``label``); send one ``value``,
    or ``""`` for no choice. A SingleSelect adds its ``prompt`` (its
    ``prependOptionLabel``, the label of the empty first option). Labels are
    no values: an unknown value is ``invalid_values``.
CountrySelect
    Like a SingleSelect, with the countries of the native select as
    ``options``: the alpha-2 code (``DE``) as ``value``, the name in the
    request language as ``label``, filtered by ``onlyCountries`` and
    ``excludeCountries``, the ``prioritizedCountries`` first, the others
    sorted by name as the frontend sorts them (in the collation of the
    system locale of the site language). Names and other codes are
    ``invalid_values``. A ``prependOptionValue`` is not served: the prompt
    stands for ``""``.
MultiCheckbox, MultiSelect
    ``options`` too; the value is a list of option values, each at most once
    and kept in the order sent, ``[]`` for no choice. The finishers get what
    the frontend sends: the list, or ``""`` for no choice. Validators such as
    Count apply like in the frontend, which skips them for no choice.

Number
    Its value is a string, sent and answered as typed (``"1.50"`` stays
    ``"1.50"``, a JSON number is ``invalid_values``). EXT:form's Number
    validator of the element type and any NumberRange validator judge it:
    ``"0"`` is a number, ``""`` is no value (an error only for a required
    field), ``"1,5"`` is no number in any language. ``minimum`` and
    ``maximum`` are the tightest NumberRange (a NumberRange without a
    minimum allows nothing below 0), ``step`` is the step attribute the
    frontend renders; the server doesn't check it. A browser's
    ``<input type="number">`` sends ``""`` for input it can't parse, so
    such input would pass as empty: render a text input with
    ``inputmode="decimal"``, or check ``validity.badInput`` before sending.
Telephone, Url
    Only their validators apply. EXT:form's own Telephone and Url elements
    accept any text (their prototype's expression matches anything); a
    pattern is a RegularExpression validator of the form.
Hidden
    Its default value is in ``values``. Send the value back like the hidden
    input of the frontend does: it is client input, not trusted server state,
    and its validators apply like those of any field (``fieldErrors`` at its
    ``valuePath``; the frontend renders the page again without showing them).
Date
    Its value is an RFC 3339 full-date (``"2026-03-29"``), like a browser's
    ``<input type="date">`` sends it; ``""`` is no date. ``minimum``,
    ``maximum`` and ``step`` are the ``min``, ``max`` and ``step`` attributes
    the frontend renders (TYPO3 14 resolves relative ones such as ``today``
    first; on TYPO3 13 they are no date and answered as ``null``). EXT:form's
    DateRange validators judge on the server. After a submission the page
    shows the date as it was sent, like the frontend.
DatePicker
    Its value is a string in ``format``: the element's ``dateFormat`` (a PHP
    date format), with ``" H:i"`` when it shows time selectors (hour and
    minute join the value, ``"2027-02-03 04:05"``). The API sends the format
    along like the native hidden input; the client never chooses it.
    ``placeholder`` is the rendered one, else the ``dateFormat``. Before a
    submission the value is the date the frontend shows, such as the
    ``initialDate``. EXT:form deprecates the DatePicker in TYPO3 14 and
    removes it in 15: use Date. The API drops it with the TYPO3 version that
    removes it.

Dates are transported as written, never converted between time zones: the
server reads and writes them in its own time zone, so a date never moves to
another day. A value must be a date that exists, written exactly in the
field's format (``"2026-02-30"``, ``"2026-2-3"`` or a date with time zone
are ``invalid_values``), so check the format in the client.

Password
    Its value is a string.
AdvancedPassword
    Its value is the password with its confirmation, like its two native
    inputs send them: ``{"password": "…", "confirmation": "…"}``. EXT:form
    rejects a confirmation that differs (``fieldErrors`` at its
    ``valuePath``) and hands the password alone to validators and finishers.
    ``confirmationLabel`` labels the second input. Left out, it counts as
    two empty inputs.

Rich text
---------

A StaticText is no field: it carries its ``label`` (plain text, shown as a
heading in the frontend) and its ``text``. The ``text`` of a StaticText and
the ``richLabel`` of a Checkbox are Portable Text (``PortableText``, like
rich text columns), with the markup of the RTE preset TYPO3 14's form editor
edits them with:

*   ``form-label`` (Checkbox label): bold (``strong``), italic (``em``),
    links and line breaks.
*   ``form-content`` (StaticText): the same, paragraphs, and bulleted and
    numbered lists (``listItem`` with ``level``).

Any other markup keeps only its text: a heading, quote or ``div`` becomes a
paragraph, other inline markup plain text. What the HTML sanitizer of
TYPO3 14's EXT:form encodes, such as a ``<script>`` tag, is text, as in the
frontend.
Links resolve like those of rich text columns (pages in the request
language, absolute http(s), mailto and tel URLs); a link that doesn't
resolve, such as one to a page without translation, keeps its text. The
API never sends markup, so a client renders the text without inserting
editor HTML. TYPO3 13 renders both as plain text, its markup visible as
text, and so does the API: one paragraph, with the line breaks of a
StaticText.

Content elements
----------------

A ContentElement element and a :guilabel:`Confirmation` finisher with a
content element show it composed like page content, never rendered: the
same object a page shows in its ``regions`` (a content type the site
delivers with its columns, or a fallback type as ``uid``, ``CType`` and
``header``), with the records of a shortcut, the regions of a container and
the items of a menu. A ContentElement element carries it as ``content``; the
Confirmation finishers that show one answer it in ``completion.content``,
in their order, instead of a message (``completion.message`` holds the
messages of the others).

It is shown only if the visitor may see it as on a page of the site: in the
request language (its translation, or as it is in free mode), visible, for
their frontend user groups, on a page they may access, also through the
restrictions of its ancestors, and of a type the site delivers. Otherwise a
ContentElement answers ``content: null`` and a confirmation leaves it out.
Unlike the frontend, which renders whatever ``contentElementUid`` names, the
page of the content element counts too.

A form never shows itself: a ``contentElementUid`` of the form's own content
element, also in a variant or anywhere in the prototype (element types,
their variants, finisher definitions), answers ``501``, and nested content
leaves the form out. A content element counts as nested in a shortcut
already, so its own shortcuts get one level less of records than on a page.

Passwords
---------

A password never leaves the server again: ``values`` answers ``null`` for
both password fields, also after a rejected submission and on the way
``back`` (the frontend of TYPO3 13 fills them in again, that of TYPO3 14
doesn't). The finishers get the plain value, also from an earlier page:
like in the frontend, nobody enters a password twice. To change a password
after ``back``, send it again; a page sent without it has no password.

Unlike the frontend, which carries all values in a signed but readable
hidden field, the API keeps them on the server, in the form state of the
interaction:

*   Encrypted at rest with XChaCha20-Poly1305, with a key derived from the
    encryption key of the installation (TYPO3 14's ``CipherService``, the
    same primitives on TYPO3 13) and bound to its interaction.
*   Deleted when the finishers start, so after a completed or failed run, and
    deleted with the interaction when the clean-up command removes it after
    it expired.
*   Never in an answer, a stored answer for retries or a log entry. The
    fingerprint that recognises a retry is an HMAC with the encryption key,
    so a stored fingerprint reveals nothing about the values. Confirmation,
    Redirect and FlashMessage finishers, whose message or target the API
    answers, see no password: a placeholder such as ``{password}`` resolves
    empty there.

What the finishers do with a password is theirs: on TYPO3 14, map it with
``hashed: true`` in SaveToDatabase, and don't put it into mails.

..  _forms-uploads:

Uploads
-------

FileUpload and ImageUpload fields take files with every native property and
validator: ``allowedMimeTypes`` (checked against the content, not the name or
the media type the client claims), FileSize, Count (on all files of the
field), ``saveToFileMount``, and
on TYPO3 14 ``multiple`` and ``allowRemoval``. The element carries
``multiple``, ``allowRemoval`` and ``allowedMimeTypes``; TYPO3 13 takes one
file per field.

A page with new files is sent as ``multipart/form-data``: the submission as
JSON in the part ``payload``, each file as a part of its own. The value of an
upload field lists its files, ``{"id": "…"}`` for a file it holds and
``{"part": "…"}`` for a new one:

..  code-block:: json

    {"values": {"cv": [{"part": "cv-file"}], "photos": [{"id": "9f2c…"}, {"part": "photo-2"}]}}

``values`` answers each file with its ``id``, ``name``, ``size`` and
``mediaType``; there is no URL or preview. A field left out keeps its files.
A file it holds can only be left out where ``allowRemoval`` is on; a new file
replaces that of a field of one file. Parts no value names, ids of other
interactions and more files than the field takes are ``400``
``invalid_values``. A retry must repeat the bytes of its files as well.
The summary page lists a file by its name.

Files are stored in the site's quarantine folder
(:confval:`tca-api-headless-forms-uploads-quarantinefolder`), a folder of a
storage that is not public, one subfolder per interaction:

*   Before anything is stored, the site caps the size of a file and the number
    of files of an interaction
    (:confval:`tca-api-headless-forms-uploads-maxfilesize`,
    :confval:`tca-api-headless-forms-uploads-maxfiles`), then EXT:form checks
    the file name and the validators of the field like in the frontend.
*   On ``submit``, every file of an enabled field passes the
    ``BeforeUploadLeavesQuarantineEvent``, e.g. a virus scanner, see
    :ref:`extension-points-upload-scan`. The page of a rejected file is answered
    again with the error; its files stay in the quarantine.
*   Then the files move to the folder EXT:form stores uploads in
    (``saveToFileMount``), before the finishers run: SaveToDatabase,
    the mail finishers (``attachUploads``) and DeleteUploads, in their order,
    see the moved files. Files the fields no longer hold are deleted with the
    interaction's folder.
*   The clean-up command deletes the folder of an expired interaction, and
    folders in the quarantine that no interaction owns.

..  _forms-finishers:

Finishers
---------

The finishers run natively, in their order. ``completion.results`` lists
each finisher that ran, as ``finisher`` with its identifier, and its
``result`` if it answers one; a disabled finisher did not run and is not
listed. The OpenAPI document types each as ``<identifier>FinisherResult``.

SaveToDatabase, EmailToReceiver, EmailToSender, DeleteUploads
    Run with their effect (a record, a mail, deleted files) and answer no
    result. A later failure is ``partial``.
Confirmation
    Answers its message, as Portable Text, in ``completion.message``: the
    messages of all Confirmation finishers that ran, each in blocks of its
    own, with the markup of the RTE preset ``form-content`` (strong, em,
    links, paragraphs, lists); TYPO3 13 shows the message as plain text with
    line breaks, and so does the API. Placeholders resolve like in the
    frontend, links like those of rich text columns. Its template is not
    rendered, so a template the site overrides doesn't apply. One that shows
    a content element answers it in ``completion.content``, see
    `Content elements`_.
Redirect
    Ends the chain like in the frontend; its target is
    ``completion.navigation``.
FlashMessage
    Builds its message natively, but the message is its ``result`` instead
    of being stored in the session for the next plugin that shows flash
    messages: ``title`` (``null`` without one), ``message`` and
    ``severity`` (``notice``, ``info``, ``ok``, ``warning`` or ``error``),
    all plain text. The frontend shows it with the confirmation, or on the
    page a redirect leads to.
Closure
    Runs the closure a hook or listener gave it (YAML can't set one; without
    one it does nothing, with the empty string of the form editor it fails
    like in the frontend). What a closure does is unknown, so a run counts
    as an effect: a failing closure is ``unknown``, a later failure
    ``partial``.

..  code-block:: json
    :caption: completion of a form with a FlashMessage and a Confirmation finisher (shortened)

    {
        "message": [{"_type": "block", "style": "normal", "children": [{"_type": "span", "text": "Request received.", "marks": []}], "markDefs": []}],
        "content": [],
        "navigation": null,
        "results": [
            {"finisher": "FlashMessage", "result": {"title": "Saved for Jane", "message": "Thanks, Jane.", "severity": "warning"}},
            {"finisher": "Confirmation"}
        ],
        "cancelled": false
    }

..  _forms-custom:

Custom elements, validators and finishers
=========================================

Forms of supported elements and finishers need no code, whatever their
YAML. For an element type or a finisher of another extension, that extension
adds an adapter; everything else stays EXT:form: the prototype registers the
type, validator or finisher, and EXT:form maps, validates and runs them.
Without an adapter such a form answers ``501`` before anything runs. A
complete example is the address element, validator and CRM finisher of the
`forms_fixture <https://github.com/maikschneider/tca-api-headless/tree/main/Tests/Functional/Fixtures/Extensions/forms_fixture>`__
test extension.

Validators
    Need no adapter. A validator in the prototype's ``validatorsDefinition``
    runs on the server like in the frontend; its errors answer in
    ``fieldErrors`` at the field's ``valuePath``. Errors it adds to a
    property of the value (``addErrorForProperty('postalCode', …)``) answer at
    that path below it, e.g. ``["delivery", "address", "postalCode"]``.

Elements
    A class implementing ``MaikSchneider\TcaApiHeadless\Form\FormElementAdapter``
    (registered as a service automatically) serves one element type as a
    field: the type must be a field (no section) of a type the API doesn't
    support itself.

    ..  code-block:: php
        :caption: EXT:my_shop/Classes/Form/AddressAdapter.php

        use MaikSchneider\TcaApiHeadless\Form\FormElementAdapter;
        use TYPO3\CMS\Form\Domain\Model\FormElements\FormElementInterface;
        use TYPO3\CMS\Form\Domain\Runtime\FormRuntime;

        final class AddressAdapter implements FormElementAdapter
        {
            private const PARTS = ['street', 'postalCode', 'city', 'country'];

            public function type(): string
            {
                return 'AcmeAddress';
            }

            // Sent besides id, type, label, description, required and valuePath
            public function describe(FormElementInterface $element, FormRuntime $runtime): array
            {
                return ['countries' => (array)($element->getProperties()['countries'] ?? [])];
            }

            // Their JSON Schema, for the OpenAPI document
            public function schema(): array
            {
                return ['countries' => ['type' => 'array', 'items' => ['type' => 'string']]];
            }

            public function valueSchema(): array
            {
                return [
                    'type' => 'object',
                    'properties' => array_fill_keys(self::PARTS, ['type' => 'string']),
                    'required' => self::PARTS,
                    'additionalProperties' => false,
                ];
            }

            // The value EXT:form holds, as answered in values
            public function value(mixed $value): mixed
            {
                return is_array($value) ? $value : null;
            }

            // The submitted value as EXT:form maps it; null rejects it
            public function argument(mixed $value, array $element): mixed
            {
                $parts = $value instanceof \stdClass ? get_object_vars($value) : [];
                ksort($parts);
                $expected = self::PARTS;
                sort($expected);

                return array_keys($parts) === $expected && array_filter($parts, is_string(...)) === $parts
                    && in_array($parts['country'], ['', ...(array)($element['countries'] ?? [])], true) ? $parts : null;
            }
        }

    ``argument()`` gets the decoded JSON (objects as ``\stdClass``) and the
    element as the page showed it; ``null`` answers ``400``
    ``invalid_values`` and nothing is bound. A value may be an object one
    level deep, so its identifier has seven segments at most. On a summary
    page the value is listed as the element turns it into a string
    (``StringableFormElementInterface``), else as a list of its strings.

Finishers
    A class implementing ``MaikSchneider\TcaApiHeadless\Form\FormFinisherAdapter``
    serves one finisher identifier with its implementation class:
    ``hasEffect()`` tells whether a run leaves an effect (a later failure is
    then ``partial``), ``result()`` the ``result`` its entry in
    ``completion.results`` carries for a run that returned (``null`` for
    none, the run is listed all the same), typically from the finisher
    variables, and ``resultSchema()`` its JSON Schema. Never answer secrets
    or raw responses of other systems. A finisher that cancels the chain
    completes the form, its ``result()`` is answered like any other; a
    FinisherException and any other exception still fail the interaction; an
    exception of ``result()`` fails it as ``internal_error``, the finisher's
    effect counting.

    ..  code-block:: json
        :caption: completion of a form with the AcmeCrm finisher (shortened)

        {
            "message": [{"_type": "block", "style": "normal", "children": [{"_type": "span", "text": "Shipping to Dresden", "marks": []}], "markDefs": []}],
            "content": [],
            "navigation": null,
            "results": [{"finisher": "AcmeCrm", "result": {"reference": "ACME-DRESDEN"}}, {"finisher": "Confirmation"}],
            "cancelled": false
        }

The OpenAPI document adds each adapted element to the ``Element`` union
(``<type>Element``, with a constant ``type``), its value schema to ``Values``
and ``SubmittedValues``, its type to ``SummaryField``, and each result as
``<identifier>FinisherResult`` with a constant ``finisher`` to
``completion.results``. A frontend renders an element it knows; an unknown
``type`` should show that the form is not supported rather than half a form.
An adapter with a name that is no letters and digits, a supported type or
finisher, or a type or identifier of two adapters makes forms and the OpenAPI
document fail. A finisher whose prototype implementation is another class than
its adapter names answers ``501`` like any unsupported finisher.

..  _forms-preview:

Preview
=======

An administrator previews a form like the form editor does: page by page,
with the default values of its fields, without submission. The request
carries the header ``X-TCA-API-Preview: 1`` and the backend session, like a
:ref:`page preview <preview>`:

..  code-block:: bash

    curl -H 'X-TCA-API-Preview: 1' -H 'Cookie: ***' \
        'https://example.org/_api/headless_forms/42?page=1'

*   ``page`` is the index of the page (``definition.step.position``), ``0``
    for the first and the default. Every page renders, also a disabled one,
    like in the form editor. ``pageCount`` tells how many there are; a page
    beyond the last answers ``404`` ``page_not_found``, a ``page`` that is no
    index ``400`` ``invalid_request``. A live request ignores ``page``.
*   The answer has ``"status": "preview"`` (schema ``HeadlessFormsPreview``),
    the ``definition``, ``values`` and ``actions`` of the page, but no
    ``state``: a preview begins no interaction, so nothing is stored and
    nothing can be submitted. No honeypot is rendered, no finisher runs,
    no file is held and no frontend session is started. Hooks and event
    listeners of EXT:form see the rendering option ``previewMode`` like in
    the form editor.
*   The form content element is read like in a page preview: hidden and
    scheduled ones, those on hidden pages and the versions of the editor's
    workspace, e.g. a form content element that selects another form there.
*   A form the live API rejects (``501``) is rejected in the preview too,
    upload fields without quarantine folder included.

Only administrators may preview: the resource reads the whole ``tt_content``
table, and TCA API lets other backend users preview it as little as the page
resources (``403``). Like page previews, form previews are never cached.

Limits
======

*   No exactly-once guarantee, see `Retries`_.
*   Rate limiting is the job of the deployment (web server, proxy or WAF).
    The API caps the attempts per interaction and the size of a submission.
