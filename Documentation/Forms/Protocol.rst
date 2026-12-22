..  _forms-protocol:

=======================
Implement the form flow
=======================

..  code-block:: http

    GET /_api/headless_forms/42

..  code-block:: json
    :caption: Shortened first answer

    {
        "protocolVersion": 1,
        "status": "active",
        "state": "<opaque-handle>",
        "revision": 1,
        "definition": {
            "step": {"id": "contact", "type": "Page", "position": 0, "label": "Contact"},
            "honeypot": "<current-honeypot>"
        },
        "values": {"email": null},
        "actions": [{"action": "next", "label": "Next"}]
    }

Every GET begins a new interaction. Use the content element uid from the page
region. Keep the opaque ``state`` and the latest ``revision``; do not cache
or log them. Render only the returned elements and actions.

Begin → next/back → summary → submit → completed
================================================

..  code-block:: http

    POST /_api/headless_forms
    Content-Type: application/json

    {
        "protocolVersion": 1,
        "form": 42,
        "state": "<opaque-handle>",
        "expectedRevision": 1,
        "action": "next",
        "requestId": "contact-attempt-01",
        "values": {"email": "reader@example.org", "<current-honeypot>": ""}
    }

..  code-block:: json
    :caption: Shortened successful answer

    {
        "protocolVersion": 1,
        "status": "active",
        "state": "<opaque-handle>",
        "revision": 2,
        "definition": {
            "step": {"id": "review", "type": "SummaryPage", "position": 1, "label": "Review"},
            "honeypot": null
        },
        "values": {},
        "actions": [{"action": "back", "label": "Back"}, {"action": "submit", "label": "Send"}]
    }

Replace your current page with each active answer, including ``422`` answers.
They contain ``expiresAt``, ``definition``, ``values``, ``fieldErrors``,
``formErrors`` and ``actions``. ``definition.step.position`` is zero-based;
follow ``actions`` rather than counting pages.

..  list-table::
    :header-rows: 1
    :widths: 15 85

    *   - Action
        - Behaviour
    *   - ``back``
        - Keeps submitted values without validation and opens the previous enabled page.
    *   - ``next``
        - Validates the current page; returns errors or the next enabled page.
    *   - ``submit``
        - Offered on the last enabled page. Validates all enabled pages before finishers run.

Disabled pages are skipped. Only ``submit`` can run finishers. If a hook or
variant makes ``next`` reach the end, the API returns the page with a submit
action instead.

A SummaryPage has no fields or honeypot. Send ``values: {}``. Its
``definition.summary`` contains ordered ``kind: field`` and ``kind: section``
entries; other pages answer ``summary: null``. Field entries have ``id``,
``type``, ``label``, ``valuePath`` and display ``value``: localized option labels,
formatted dates, file names, lists for multiple choices, or ``null``. Sections
are Fieldset labels. Each entry's ``section`` names its containing Fieldset,
or is ``null``; do not infer membership from list position. Disabled fields
and passwords are omitted. Use ``back`` to edit.

Build the values object
=======================

..  code-block:: json

    {"values": {"address": {"city": "Dresden", "line": {"0": "Main Street 1"}}}}

Follow each field's ``valuePath`` with nested JSON objects. Numeric keys stay
objects, never arrays. A dotted key such as ``"address.city"`` is not that
field. Submit only the current page's fields and its latest honeypot, empty.
Use :doc:`Fields` for field shapes and multipart uploads.

*   Omission means no value; ``""`` or ``[]`` clears a scalar or list field.
    Upload omission keeps held files. Answered ``null`` is not a submitted value.
*   Unknown, disabled or other-page fields cause ``unknown_values``. Wrong
    shapes or unknown option values cause ``invalid_values`` before binding.
*   Values nest at most eight levels and contain at most 100 properties and
    list items in total. JSON or the multipart ``payload`` is at most 65536 bytes.
*   ``fieldErrors`` contain ``path``, ``code`` and ``message``. Paths follow
    ``valuePath``, possibly into a value property. Errors without a field,
    such as a honeypot error, appear in ``formErrors``.

Field identifiers must have unique, non-overlapping paths. Empty or quoted
segments, a first segment starting with ``__`` and paths deeper than eight
segments are unsupported. Fields with object-valued input, such as
AdvancedPassword, uploads and adapted fields, allow at most seven segments.

Handle answers
==============

..  list-table::
    :header-rows: 1
    :widths: 15 40 45

    *   - HTTP / status
        - Meaning
        - Your frontend action
    *   - 200 / active
        - Current revision after begin, next, back or resume
        - Render its page and replace your revision.
    *   - 422 / active
        - Validation failed; no finishers ran
        - Render the returned page and its errors. It may be an earlier page.
    *   - 200 / completed
        - Finishers ran or cancelled the chain
        - Show ``completion`` messages, content and results; follow ``navigation`` if set.
    *   - 202 / processing
        - Another request owns the finisher run
        - Resume after ``pollAfterSeconds`` / ``Retry-After``. The answer names the owner's ``requestId`` and ``processingDeadline``.
    *   - 400 / error
        - ``invalid_json``, ``invalid_request``, ``invalid_state``, ``unknown_values``, ``invalid_values``
        - Fix the request; keep the form, site and language unchanged.
    *   - 403 / error
        - ``origin_not_allowed``
        - Fix the origin/CORS configuration.
    *   - 404 / error
        - ``form_not_found``
        - Stop; the form is unavailable to this visitor.
    *   - 409 / error
        - ``revision_conflict`` or ``action_not_allowed``
        - Resume and use the latest revision and actions.
    *   - 409 / error
        - ``request_id_conflict``
        - An id was reused with changed input. Do not retry that changed body.
    *   - 409 / error
        - ``interaction_terminal`` or ``definition_changed``
        - Show the final result by resuming, or offer an explicit restart for a changed form.
    *   - 410 / error
        - ``interaction_expired``
        - Explain expiry; offer a new interaction.
    *   - 413 / error
        - ``request_too_large``, ``upload_too_large``, ``too_many_uploads``
        - Reduce the payload or files; respect site limits.
    *   - 415 / error
        - ``unsupported_media_type``
        - Use JSON or multipart/form-data with ``payload``.
    *   - 429 / error
        - ``too_many_attempts``
        - The interaction reached its attempt cap. Offer an explicit restart.
          A ``429`` without this code comes from a proxy rate limit: wait,
          then retry with the same ``requestId`` and body.
    *   - 500 / failed
        - ``finisher_exception``, ``finisher_error``, ``navigation_rejected``, ``internal_error``, ``processing_orphaned``
        - Show failure; never automatically submit again.
    *   - 501 / error
        - ``unsupported_form_configuration``
        - Show an unavailable-form notice; ask your integrator to fix the definition.

Failed answers have ``outcome``: ``none`` means no effect ran, ``partial`` means
an earlier effect ran, and ``unknown`` means an effect may have happened.
Failures are final and carry ``retryAllowed: false``. Redirects outside the
site base and its language bases fail as ``navigation_rejected``. A
FinisherException fails on both TYPO3 versions, even where core catches it.
See :doc:`Fields` for the completion contract and :doc:`../Frontend/Contract`
for the typed OpenAPI unions.

Resume after a lost answer
==========================

..  code-block:: json
    :caption: POST /_api/headless_forms as application/json

    {"protocolVersion": 1, "form": 42, "state": "<opaque-handle>", "intent": "resume"}

Resume reads the latest answer without submitting values. After a network
failure, resume first; do not begin again or create a fresh submission. If
resume also fails, keep the state and offer a check-again action.

For each new action choose a new ``requestId`` of 8–128 letters, digits,
``.``, ``_``, ``:`` or ``-``. A retry of that action keeps the id, revision,
action, values and files unchanged and receives its stored answer. Do not add
extra top-level request keys. Concurrent submissions cannot both run the
finishers. While one runs, other attempts receive ``processing``; afterwards,
its id gets the stored answer and new ids receive ``interaction_terminal``.

If a run loses its lease, clean-up ends it as ``processing_orphaned`` and does
not rerun it. This is not an exactly-once guarantee for mail or external
systems: an external effect may succeed even when its request fails.

Let the server apply conditions
===============================

Variants and expression-language conditions run on the server. You receive
only enabled elements, labels, required flags and options. A same-page answer
that enables a required field can return that field with ``422`` on the next
action. Frontend lifecycle hooks on 13.4 and events on 14.3 run; backend form
editor hooks do not.

Before submission completes, all enabled pages are validated again. Disabled
fields' stored and default values do not reach finishers or their placeholders.
Conditions depending on those removed values, or variants giving a disabled
field a default, answer ``501``. So do renderer replacement, unknown options
or validators, missing variant identifiers, invalid conditions, a disabled
first page and unsupported hook-added elements or finishers. Runtime condition
errors fail the request; during finishers they produce ``500 failed``.

Form and prototype variants may replace finishers. The chain is the one
selected at binding; later finisher-specific conditions or last-page
``formRuntime[…]`` values cannot replace that running chain. Use
``formValues`` or ``getFormValue()`` for submitted last-page values. Replacement
finishers must be supported. Their variables reach later finishers normally.
