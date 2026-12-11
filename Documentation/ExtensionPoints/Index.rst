..  _extension-points:

================
Extension points
================

Support for other extensions (news, calendars, opening hours, …) lives in
those extensions, not here. They add their content types and resources to the
headless contract through the extension points below. A complete example is the
functional test fixture
`headless_calendar <https://github.com/maikschneider/tca-api-headless/tree/main/Tests/Functional/Fixtures/Extensions/headless_calendar>`__:
an own resource and a content type that embeds its records, without a line in
this extension.

..  _extension-points-list:

Public extension points
=======================

..  list-table::
    :header-rows: 1
    :widths: 30 70

    *   -   Extension point
        -   Contract
    *   -   Content catalog
        -   A TCA API override of ``headless_content`` adds content types
            (``general.recordTypes.include``) and their columns (``columns``);
            the site setting :confval:`tca-api-headless-contenttypes` delivers
            them. See :ref:`resources-content-project-types`.
    *   -   FlexForm mappings
        -   A class implementing
            ``MaikSchneider\TcaApiHeadless\FlexForm\FlexFormMapping`` sends
            typed values of a content type's FlexForm, see
            :ref:`resources-flexform`.
    *   -   Own resources
        -   A TCA API resource with the settings of this extension joins the
            headless sites, see :ref:`extension-points-resources`.
    *   -   Column processors
        -   ``MaikSchneider\TcaApiHeadless\Processing\LinkProcessor`` and
            ``MaikSchneider\TcaApiHeadless\Processing\RichTextProcessor`` as
            ``processor`` of a column of any resource, see
            :ref:`extension-points-processors`.
    *   -   OpenAPI typing
        -   TCA API's :ref:`ModifyOpenApiDocumentEvent
            <tca-api:events-modify-openapi-document>` and the schema names
            ``HeadlessContentRead`` (with its ``CType`` discriminator mapping),
            ``HeadlessLink`` and ``PortableText``, see
            :ref:`extension-points-openapi`.
    *   -   Categories
        -   A category column of any resource with ``embed`` sends its
            categories like pages and content do (``@type``
            ``HeadlessCategory``), see :ref:`resources-categories`.

The responses and the OpenAPI document are a contract of their own, see
:ref:`contract`; the site settings in :ref:`configuration` are public as well.
Everything else is internal: the PHP classes of the extension marked
``@internal``, their services, and the identifiers and order of its event
listeners. Further extension points arrive with their features: an event to
scan uploaded files of forms, adapters for custom form elements, validators
and finishers, online media providers and page title providers.

..  _extension-points-resources:

Own resources
=============

A :ref:`TCA API resource <tca-api:resource-definition>` of another extension
joins the headless sites with three settings of its definition:

..  code-block:: php
    :caption: EXT:my_calendar/Configuration/TcaApi/CalendarEvents.php

    use MaikSchneider\TcaApiHeadless\Processing\LinkProcessor;
    use MaikSchneider\TcaApiHeadless\Processing\RichTextProcessor;

    return [
        'general' => [
            'table' => 'tx_mycalendar_event',
            'resourceName' => 'calendar_events',
            'resourceType' => 'CalendarEvent',
            'operations' => ['list', 'show'],
            // Served where the headless resources are
            'enabledSetting' => 'tca_api_headless.enabled',
            // Hidden, scheduled and workspace records in the editor preview
            'preview' => true,
        ],
        'columns' => [
            'title' => ['groups' => ['list', 'show']],
            'starts_at' => ['groups' => ['list', 'show']],
            'description' => ['groups' => ['list', 'show'], 'processor' => RichTextProcessor::class],
            'link' => ['groups' => ['list', 'show'], 'processor' => LinkProcessor::class],
            // Categories with two levels of parents, as on pages and content
            'categories' => ['groups' => ['list', 'show'], 'embed' => ['depth' => 3]],
        ],
        'cache' => [
            'enabled' => true,
            // Cached where the headless responses are
            'enabledSetting' => 'tca_api_headless.cache.enabled',
        ],
    ];

TCA API reads the records like every resource: hidden, scheduled and
login-protected records are left out for visitors who may not see them,
responses are tagged with the table and records they contain, so a backend
edit or a new record flushes them, and expire when one of the resource's own
records starts or ends. Like pages, they also expire when any record of an
embedded table starts or ends, and an edit of a category flushes them. To limit
a site to its own records, use :ref:`site storage pages
<tca-api:site-storage-pages>`.

A content type of the catalog embeds the records with ``'embed' => true`` on
its relation column, with the columns and processors of the resource:

..  code-block:: php
    :caption: EXT:my_calendar/Configuration/TcaApi/Overrides/HeadlessContent.php

    $GLOBALS['TCA_API']['headless_content']['general']['recordTypes']['include'][] = 'calendar_events';
    $GLOBALS['TCA_API']['headless_content']['columns'] += [
        'tx_mycalendar_events' => ['groups' => ['list', 'show'], 'embed' => true],
    ];

Embedded records follow the same access rules as the resource. Editing one
flushes the cached pages that show it; a cached page expires when any record of
an embedded table starts or ends, also within embedded records down to the
embed depth, and also one the page doesn't show.

..  _extension-points-processors:

Column processors
=================

The processors of the extension work on the columns of every resource, and
their output is typed in the resource's schema and wherever its records are
embedded. An embedded record's schema names only its resource type: where only
some resources of that type process a column, embedded records type it as
either output (``anyOf``). Give such resources their own ``resourceType`` to
keep it exact.

..  list-table::
    :header-rows: 1
    :widths: 30 70

    *   -   Processor
        -   Output
    *   -   ``LinkProcessor``
        -   A typolink as a :ref:`link <resources-links>` ``{href, target,
            title}`` or ``null``, typed as ``HeadlessLink``.
    *   -   ``RichTextProcessor``
        -   Rich text as Portable Text, typed as ``PortableText``, with links
            resolved like ``LinkProcessor``, see :ref:`resources-bodytext`.

..  _extension-points-openapi:

OpenAPI typing
==============

TCA API types the output of its own processors only. A listener of
:ref:`ModifyOpenApiDocumentEvent <tca-api:events-modify-openapi-document>`
types the output of an own processor. The event fires per site, and the
document holds the content types the site delivers: each has a schema in the
``CType`` discriminator mapping of ``HeadlessContentRead``. The schemas
``HeadlessLink`` and ``PortableText`` may be referenced by ``$ref`` when the
document contains them. Don't rely on the order of this extension's listeners.

..  _extension-points-policy:

Stability and deprecation
=========================

From 1.0.0 on, the extension points above are public contract: breaking them
needs a new major version. Before 1.0.0 every minor version may break them;
breaking changes are marked as such in the changelog.

From 1.0.0 on, a public extension point is first deprecated in a minor
version, listed in the changelog and triggering an ``E_USER_DEPRECATED`` error
when used, and removed in the next major version at the earliest. Internal
code changes without notice.
