..  _forms-fields:

===========================
Render each form field type
===========================

..  code-block:: json

    {
        "id": "address.city",
        "type": "Text",
        "label": "City",
        "description": null,
        "required": true,
        "valuePath": ["address", "city"],
        "placeholder": "Dresden",
        "minLength": null,
        "maxLength": 100
    }

Read elements from ``definition.elements`` and values from ``values`` at each
field's ``valuePath``. Sections contain ``children``. Every element has ``id``,
``type``, ``label`` and nullable ``description``. Fields add ``required`` and
``valuePath``. Validators stay on the server. An unknown ``type`` should show
an unsupported-form notice, not a partly working form.

Field values and properties
===========================

..  list-table::
    :header-rows: 1
    :widths: 25 35 40

    *   - Type
        - Submitted value
        - Extra properties
    *   - Text, Email, Telephone, Url, Textarea
        - String; ``""`` clears it
        - ``placeholder``, ``minLength``, ``maxLength``
    *   - Hidden
        - String; send its value back
        - None; its default is in ``values``
    *   - Number
        - String, such as ``"1.50"``; never a JSON number
        - ``placeholder``, ``minimum``, ``maximum``, ``step``
    *   - Checkbox
        - Its ``value`` when checked; ``""`` otherwise
        - ``value``, ``richLabel``
    *   - RadioButton
        - One option value; ``""`` for no choice
        - ``options`` with ``value`` and localized ``label``
    *   - SingleSelect, CountrySelect
        - One option value; ``""`` for no choice
        - ``options``, nullable ``prompt``
    *   - MultiCheckbox, MultiSelect
        - List of option strings; ``[]`` for no choice
        - ``options``
    *   - Date
        - Date string ``"2026-03-29"``; ``""`` clears it
        - ``minimum``, ``maximum``, ``step``
    *   - DatePicker
        - String in the supplied PHP date ``format``
        - ``format``, ``placeholder``
    *   - Password
        - String
        - ``placeholder``, ``minLength``, ``maxLength``
    *   - AdvancedPassword
        - ``{"password": "…", "confirmation": "…"}``
        - The Password properties and ``confirmationLabel``
    *   - FileUpload, ImageUpload
        - List of ``{"id": "…"}`` or ``{"part": "…"}``
        - ``multiple``, ``allowRemoval``, ``allowedMimeTypes``
    *   - Fieldset, GridRow, GridColumn
        - No value
        - ``children``
    *   - StaticText
        - No value
        - ``text`` as Portable Text
    *   - ContentElement
        - No value
        - Composed ``content`` or ``null``

Use the latest ``definition.honeypot`` as an additional value key. Keep it
hidden and send ``""``. Its name can change each revision. When it is ``null``,
send no honeypot.

Length properties contain the tightest StringLength bounds. Number bounds
come from NumberRange; a validator without a minimum defaults to zero.
``step`` is a rendering hint, not a server-side check. ``"0"`` is valid
numeric input; ``"1,5"`` is not. Use a text input with ``inputmode="decimal"``
or check ``validity.badInput``: a browser number input can silently turn
unparseable input into ``""``.

Telephone and Url have no restrictive pattern by default. Add validators
where you need them. Hidden values are untrusted client input and are validated.

Choices must use option values, not labels. Lists preserve your order and
reject duplicates. An empty list reaches finishers as ``""``; Count validation
is skipped for no choice. CountrySelect sends alpha-2 codes such as ``DE``.
It respects ``onlyCountries``, ``excludeCountries`` and ``prioritizedCountries``;
other countries follow the site locale's name order. ``prompt`` represents
``""``, never ``prependOptionValue``.

Dates
=====

Send an existing date exactly in the field's format. Date uses ``Y-m-d``.
DatePicker uses its ``dateFormat``, adding a space and ``H:i`` with time
selectors, for example ``"2027-02-03 04:05"``. Its initial value follows
``initialDate`` when no value is held. Do not convert time zones: the server
reads and writes in its own zone. Invalid dates, shortened dates and zone
suffixes are rejected.
DateRange validators still apply.

Date's bounds reflect native input attributes. TYPO3 14.3 resolves relative
bounds such as ``today``; 13.4 returns ``null`` for them. DatePicker is
deprecated in TYPO3 14 and removed in 15. Prefer Date.

Passwords stay on the server
============================

Both password fields always answer ``null``, including on validation errors
and after ``back``. Their stored state is encrypted and removed when finishers
start or the interaction expires and is cleaned up. Passwords never appear in
summaries, retry answers or API logs. Earlier-page passwords reach finishers
without re-entry; revisiting that page and omitting the field clears it.
AdvancedPassword checks its confirmation and passes only the password to
validators and finishers. Omission means two empty inputs. Confirmation,
Redirect and FlashMessage output placeholders cannot expose passwords.
Do not put passwords in mail; on TYPO3 14 use ``hashed: true`` in SaveToDatabase.

Rich text and embedded content
==============================

Render StaticText ``text``, Checkbox ``richLabel`` and confirmation messages
as Portable Text, not editor HTML. Checkbox ``label`` remains plain text.
On TYPO3 14.3, labels support bold, italic, links and line breaks; StaticText
and confirmations also support paragraphs and lists. Other markup becomes
text. Unresolved links keep their text. On TYPO3 13.4 these properties are
plain text represented as Portable Text, preserving StaticText line breaks.

ContentElement ``content`` uses the same shape as page regions, including
shortcuts, containers and menus. Confirmation content appears in
``completion.content`` instead of a message. The visitor must be able to
access both the record and its page; otherwise ``content`` is ``null`` or the
confirmation omits it. A form cannot embed itself, including through variants
or prototypes. Nested content omits the form; embedded shortcuts have one
less nesting level than on a page. See :doc:`../Endpoints/Content`.

Send new files as multipart
===========================

..  code-block:: typescript

    const data = new FormData();
    data.set('payload', JSON.stringify({
      protocolVersion: 1,
      form: 42,
      state: interaction.state,
      expectedRevision: interaction.revision,
      action: 'next',
      requestId: crypto.randomUUID(),
      values: { cv: [{ part: 'cv-file' }] },
    }));
    data.set('cv-file', file);
    const response = await fetch('/_api/headless_forms', { method: 'POST', body: data });

Use an offered action and include other current-page values and the honeypot
when present. Do not set ``Content-Type`` yourself; the browser adds the boundary.
The only text part is ``payload``. File part names contain 1–64 letters,
digits, underscores or hyphens.

Answers list held files with ``id``, ``name``, ``size`` and ``mediaType``, never
a URL or preview. Send ``{"id": "…"}`` to retain one. Omitting an upload
field keeps its files. Removing a held file requires ``allowRemoval``; a new
file replaces the old one in a single-file field. Unreferenced parts, foreign
ids and excess files are ``invalid_values``. Retries repeat the file bytes,
name and media type too. Summary entries show file names.

MIME checks inspect file content. FileSize, Count and file-name validation
still apply. TYPO3 13.4 supports one file per field; 14.3 adds ``multiple`` and
``allowRemoval``. See :doc:`Index` for quarantine and limits.

..  _forms-finishers:

Show finisher results
=====================

..  code-block:: json

    {
        "navigation": null,
        "results": [
            {"finisher": "FlashMessage", "result": {"title": null, "message": "Saved.", "severity": "ok"}},
            {"finisher": "Confirmation"}
        ],
        "cancelled": false
    }

``completion.results`` lists only finishers that ran, in order. OpenAPI types
entries as ``<identifier>FinisherResult``.

..  list-table::
    :header-rows: 1
    :widths: 35 65

    *   - Finisher
        - Answer or effect
    *   - SaveToDatabase, EmailToReceiver, EmailToSender, DeleteUploads
        - Native effect; no ``result``. A later failure is ``partial``.
    *   - Confirmation
        - Portable Text in ``completion.message``, or composed elements in
          ``completion.content``. Custom Fluid templates do not apply.
    *   - Redirect
        - Target object with ``url`` and ``mode: replace`` in
          ``completion.navigation``; ends the chain.
    *   - FlashMessage
        - Plain-text ``title`` (nullable), ``message`` and ``severity`` in
          ``result``; not stored in the frontend session. Severities are
          ``notice``, ``info``, ``ok``, ``warning`` and ``error``.
    *   - Closure
        - Runs the supplied closure; YAML cannot supply one. Missing means
          no-op, an empty string fails. Failure is ``unknown``; a later
          finisher failure is ``partial``.

A cancelling finisher completes with ``cancelled: true``; later finishers do
not run. Exceptions still fail the interaction. See :doc:`Protocol` for outcomes.
