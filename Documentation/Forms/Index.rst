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

#.  Require EXT:form: ``composer require typo3/cms-form``.
#.  Add the site sets ``typo3/form`` and ``maikschneider/tca-api-headless``
    to the site.
#.  Set :confval:`tca_api_headless.forms.enabled <tca-api-headless-forms-enabled>`
    to ``true``.
#.  For a frontend on another origin, list it in
    :confval:`tca_api_headless.forms.allowedOrigins <tca-api-headless-forms-allowedorigins>`
    and enable TCA API's CORS settings for it.
#.  Schedule the clean-up, e.g. every five minutes:
    ``vendor/bin/typo3 tca-api-headless:forms:clean-up``. It ends abandoned
    submissions and deletes expired interactions.

The form content element is a page region entry like any content type in
``fallbackCTypes`` (add ``form_formframework``). Pages never contain an
interaction, so they stay cacheable.

Interactions
============

``GET /_api/headless_forms/{uid}``
    Begins a new interaction with the form content element: the current page
    of the form with its elements, values, the opaque ``state`` handle and its
    ``revision``. Every call begins a new interaction. The content element
    must be visible to the visitor like any content of the page, including
    frontend user groups.

``POST /_api/headless_forms``
    Submits the values of the current page, or resumes an interaction after
    a lost answer (``"intent": "resume"``). A submission carries the
    ``expectedRevision`` and a ``requestId`` that is new for every attempt and
    the same for its retries.

Submissions must be JSON (``415`` otherwise) and come from the site's own
origin, the origin of ``frontendBase`` or an allowed origin. Cross-site
browser requests without an ``Origin`` header are rejected (``403``). No
answer is ever cached (``Cache-Control: no-store``).

Values
======

``values`` is one JSON object along the ``valuePath`` of each field: its
identifier split at the dots, the way EXT:form reads identifiers. A field
``address.city`` is ``{"address": {"city": "Dresden"}}``, a field
``address.line.0`` is ``{"address": {"line": {"0": "Main Street 1"}}}`` (an
object, never a list). The dotted key ``"address.city"`` is no field.

*   A field left out has no value, an empty string ``""`` clears it. Answers
    send ``null`` for a field without value; ``null`` is no value to submit.
*   Keys of no field are rejected with ``400`` ``unknown_values``, values of
    another shape than their field (``null``, a number, an object for a
    string) with ``400`` ``invalid_values``. Nothing runs.
*   A submission nests objects eight levels deep and carries 100 properties
    in total at most (``400`` ``invalid_request``).
*   ``fieldErrors`` name their field by its ``valuePath``. Errors of no field,
    like a filled honeypot, are ``formErrors``.

Forms whose fields share a value path (``address`` and ``address.city``) or
whose identifiers are no value path (an empty or a quoted segment, more
than eight segments, a first segment starting with ``__``) are unsupported.

Answers
=======

``200`` ``completed``
    The finishers ran. ``completion`` holds the message of a
    :guilabel:`Confirmation` finisher or the ``navigation`` target of a
    :guilabel:`Redirect` finisher. Resuming an interaction that is still at
    its first page without a rejected submission answers ``200`` ``active``.
``422`` ``active``
    Invalid values: the next revision of the same page with ``fieldErrors``.
    Nothing ran. Resuming the interaction answers this again.
``202`` ``processing``
    Another request is running the finishers of this interaction. Resume it
    after ``pollAfterSeconds`` (also sent as ``Retry-After``).
``500`` ``failed``
    A finisher failed or cancelled the chain. ``outcome`` tells whether
    finishers with effects ran before (``partial``), the failing one may have
    taken effect (``unknown``) or none did (``none``). There is no automatic
    retry: a failed interaction is final. A :guilabel:`Redirect` finisher to
    a page outside the site base and the language bases of the site fails
    with ``navigation_rejected``.
``409``, ``410``, ``4xx``, ``501`` ``error``
    A ``code`` such as ``revision_conflict``, ``request_id_conflict``,
    ``interaction_terminal``, ``definition_changed``, ``interaction_expired``,
    ``unknown_values``, ``invalid_values`` or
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

This is no exactly-once guarantee. A mail server or another system outside
TYPO3 can take effect although the request that ran the finisher failed;
such a run is reported as ``partial`` or ``unknown``.

Supported forms
===============

Forms with a single page and these elements:

*   Text, Email, Textarea, SingleSelect
*   Fieldset, GridRow, GridColumn
*   Honeypot (EXT:form's spam protection, sent as ``definition.honeypot``:
    a field to send empty and never show; its name can change with every
    revision, so take it from the latest answer)

And these finishers: SaveToDatabase, EmailToReceiver, EmailToSender,
Confirmation, Redirect.

Every other form answers ``501`` ``unsupported_form_configuration`` before
anything runs, on ``GET`` and ``POST``: more than one page, other elements
(uploads, passwords, dates, checkboxes …), other finishers, and variants that
replace the finishers.

Limits
======

*   No multi-step forms and no file uploads yet.
*   No exactly-once guarantee, see `Retries`_.
*   Rate limiting is the job of the deployment (web server, proxy or WAF).
    The API caps the attempts per interaction and the size of a submission.
