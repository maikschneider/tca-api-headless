..  _extending-records:

====================================
Deliver records from your extension
====================================

..  code-block:: php
    :caption: EXT:my_calendar/Configuration/TcaApi/CalendarEvents.php

    use MaikSchneider\TcaApi\Filter\MmFilter;
    use MaikSchneider\TcaApi\Filter\RangeFilter;
    use MaikSchneider\TcaApiHeadless\Processing\LinkProcessor;
    use MaikSchneider\TcaApiHeadless\Processing\RichTextProcessor;
    use MaikSchneider\TcaApiHeadless\Processing\RouteProcessor;

    return [
        'general' => [
            'table' => 'tx_mycalendar_event',
            'resourceName' => 'calendar_events',
            'resourceType' => 'CalendarEvent',
            'operations' => ['list', 'show'],
            'enabledSetting' => 'tca_api_headless.enabled',
            'preview' => true,
        ],
        'columns' => [
            'title' => ['groups' => ['list', 'show']],
            'starts_at' => ['groups' => ['list', 'show']],
            'description' => ['groups' => ['list', 'show'], 'processor' => RichTextProcessor::class],
            'link' => ['groups' => ['list', 'show'], 'processor' => LinkProcessor::class],
            'location' => ['groups' => ['list', 'show'], 'embed' => ['columns' => ['title']]],
            'categories' => ['groups' => ['list', 'show'], 'embed' => ['depth' => 3]],
        ],
        'virtualProperties' => [
            'url' => [
                'processor' => RouteProcessor::class,
                'route' => [
                    'pid' => '{$my_calendar.detailPage}',
                    'extension' => 'MyCalendar',
                    'plugin' => 'EventDetail',
                    'controller' => 'Event',
                    'action' => 'show',
                    'arguments' => ['event' => '{uid}'],
                ],
                'groups' => ['list', 'show'],
            ],
        ],
        'filters' => [
            'starts_at' => RangeFilter::class,
            'categories' => MmFilter::class,
        ],
        'cache' => [
            'enabled' => true,
            'enabledSetting' => 'tca_api_headless.cache.enabled',
        ],
    ];

This explicit :ref:`TCA API resource <tca-api:resource-definition>` lists and
shows your records without executing an Extbase controller. Your models,
repositories and services stay in your extension. Only listed columns are
sent; only declared filters apply, such as ``?filters[categories]=5`` or
``?filters[starts_at][gte]=1924992000``.

``enabledSetting`` joins the headless sites; ``preview`` allows editor
previews; ``cache.enabledSetting`` follows the headless response-cache
switch. Use :ref:`site storage pages <tca-api:site-storage-pages>` to scope
records per site. Cached responses are invalidated by edits and expire at
start/end transitions of their own and embedded tables, down to the embed
depth. Category edits invalidate responses too.

Generate the detail URL
=======================

..  code-block:: yaml
    :caption: EXT:my_calendar/Configuration/Sets/MyCalendar/settings.definitions.yaml

    settings:
      my_calendar.detailPage:
        label: 'Event detail page'
        type: int
        default: 0

..  code-block:: yaml
    :caption: config/sites/<site>/settings.yaml

    my_calendar:
      detailPage: 12

Include your site set and configure its detail page and route enhancer.
``RouteProcessor`` accepts TCA API's :ref:`route options <tca-api:route-enhancer>`:
``pid``, ``extension``, ``plugin``, ``controller``, ``action``, ``arguments``,
``parameters``, ``absolute`` and ``fragment``. Placeholders resolve against
the row (``{uid}``) or site settings (``{$my_calendar.detailPage}``).

Unlike ``RouteEnhancerProcessor``, the URL is always absolute regardless of
``absolute`` and uses the target site's ``frontendBase``. It is ``null``
without a detail page (``0``), or when that page has no accessible URL in
the request language. Edits of the target page or its translations invalidate
the response; start/end times bound its lifetime. The schema is a URI or
``null``.

Place records on a page
========================

..  code-block:: php
    :caption: EXT:my_calendar/Configuration/TcaApi/Overrides/HeadlessContent.php

    $GLOBALS['TCA_API']['headless_content']['general']['recordTypes']['include'][] = 'calendar_events';
    $GLOBALS['TCA_API']['headless_content']['columns'] += [
        'tx_mycalendar_events' => ['groups' => ['list', 'show'], 'embed' => true],
    ];

Add your CType to the site's ``tca_api_headless.contentTypes``. A relation
with ``embed: true`` uses your resource's columns and processors. Editing
an embedded record invalidates the pages that contain it.

For list/detail plugins, add their CTypes to the catalog and expose their
settings through :doc:`FlexForm mappings <ContentTypes>`. Columns such as
``pages`` and ``recursive`` are sent only when the catalog declares them.
The frontend renders the data, not the plugin's Fluid templates.

Allow the plugin's route arguments
==================================

..  code-block:: php
    :caption: EXT:my_calendar/Classes/Api/EventDetailPlugin.php

    use MaikSchneider\TcaApiHeadless\Plugin\DomainPlugin;

    final class EventDetailPlugin implements DomainPlugin
    {
        public function contentType(): string
        {
            return 'mycalendar_eventdetail';
        }

        public function argumentNamespace(): string
        {
            return 'tx_mycalendar_eventdetail';
        }

        public function arguments(): array
        {
            return [
                'action' => ['type' => 'string', 'values' => ['show']],
                'event' => ['type' => 'record', 'resource' => 'calendar_events'],
            ];
        }
    }

Register the service with ``autoconfigure: true``; the interface adds
``tca_api_headless.domain_plugin``. The path lookup sends only the declared,
flat route arguments of that namespace. The Extbase enhancer derives its
namespace from ``extension`` and ``plugin``. Its aspect-resolved values
include controller/action arguments.

..  list-table:: Argument definitions
    :header-rows: 1

    *   -   Type
        -   Options and output
    *   -   ``string``, ``integer``
        -   Optional non-empty, correctly typed ``values`` list becomes an
            enum. Invalid values are omitted; integers require canonical
            integer notation.
    *   -   ``record``
        -   ``resource`` must name a resource with ``show``. A positive uid
            becomes ``{@type, @id, uid}``; fetch the reference to check access.

Names and namespaces start with a letter and contain only letters, digits
and underscores. Arguments without an aspect are URL input, not trusted
record access. Empty results omit ``plugins``. The OpenAPI document types
these arguments in ``HeadlessPagesLookup``.

..  code-block:: text

    GET /de/_api/calendar_events?filters[categories]=5
        → hydra:member[0].url = https://example.org/de/veranstaltung/konzert
    GET /de/_api/headless_pages?path=/veranstaltung/konzert
        → hydra:member[0].plugins.mycalendar_eventdetail.event.@id = /_api/calendar_events/12
    GET /de/_api/calendar_events/12
        → the event in the request language

Resolve paths and fetch record ``@id`` below the same language base. A route
aspect may resolve a member-only record's slug for an anonymous visitor;
the resource still answers ``404``. In connected languages, the lookup's
record uid identifies the default-language record, which the resource overlays.

..  list-table:: Domain-plugin configuration errors
    :header-rows: 1

    *   -   Error
        -   Result
    *   -   Unknown CType, legacy ``list_type`` plugin, duplicate CType or
            namespace, invalid names, no arguments, unknown options/types,
            invalid ``values`` or a ``record`` without a ``show`` resource
        -   Path lookup and OpenAPI generation fail. Register a real CType,
            including on TYPO3 13.4; TYPO3 14.3 no longer supports ``list_type``.

Lookup caches depend on the tables of ``record`` resources and their
start/end transitions.

Provide a record title
======================

..  code-block:: yaml
    :caption: EXT:my_calendar/Configuration/Services.yaml

    services:
      MyVendor\MyCalendar\PageTitle\EventTitleProvider:
        tags:
          - name: tca_api_headless.page_title_provider
            identifier: calendar
            before: seo

Implement TYPO3's ``PageTitleProviderInterface`` (for example through
``AbstractPageTitleProvider``), with ``public function getTitle(): string``.
Read the uid from
``$this->request->getAttribute('routing')->getRouteArguments()['tx_mycalendar_eventdetail']['event']``
when present, then read the title through your access-aware service. Return
``''`` to leave it to the next provider.

The first non-empty title supplies lookup ``title`` and page ``meta.title``.
The tag requires a unique ``identifier``; optional ``before`` and ``after``
are comma-separated identifier strings. Core providers are ordered ``seo``
then ``record``. The API does not parse ``config.pageTitleProviders``.

Providers receive the site, language, ``routing`` (``PageArguments``, also
as query parameters), and ``frontend.page.information`` with ``getId()``,
``getPageRecord()`` in the request language and ``getRootLine()``. A direct
page-by-uid request has no detail route arguments. There is no
``frontend.typoscript`` or plugin output; TYPO3 14's render-time
``RecordTitleProvider`` is not tagged and cannot supply a plugin title here.

Invalid tags or a non-provider service fail page delivery; a provider
exception identifies the failing provider. Page and domain-plugin record
edits invalidate cached titles. Titles read from other records last until
the response expires.

List records in a sitemap
=========================

..  code-block:: php

    use MaikSchneider\TcaApiHeadless\Sitemap\RecordSitemap;

    final class EventSitemap implements RecordSitemap
    {
        public function key(): string { return 'events'; }
        public function resource(): string { return 'calendar_events'; }
        public function urlProperty(): string { return 'url'; }
    }

Autoconfiguration adds ``tca_api_headless.record_sitemap``. ``key`` allows
letters, digits, ``-`` and ``_``, but not ``pages`` or duplicates. The resource
must exist, be enabled and allowed on the site, and have a public ``list``
role. ``urlProperty`` names a show-group property with an absolute URL;
records without a URL are omitted.

Record sitemaps list the request language and all-language records as they
are, without fallback, ordered by uid. ``tstamp`` supplies the last change;
priority is 0.5. Table edits and start/end transitions refresh cached JSON.
Invalid registrations fail with ``500``. See :doc:`../Endpoints/Sitemaps`
for JSON and XML delivery.

Reuse column processors
=======================

Use these classes from ``MaikSchneider\TcaApiHeadless\Processing`` as a
column's ``processor``:

..  list-table::
    :header-rows: 1

    *   -   Processor
        -   Output
    *   -   ``LinkProcessor``
        -   ``HeadlessLink``: ``{href, target, title}`` or ``null``.
    *   -   ``RichTextProcessor``
        -   ``PortableText`` with resolved link annotations.
    *   -   ``RouteProcessor``
        -   Absolute frontend URI or ``null``, using ``route`` options above.
    *   -   ``ResponsiveImageProcessor``
        -   ``HeadlessImage`` for ``type=file`` columns, including image
            variants and video/audio/online-media descriptors. Optional
            ``image.cropVariant`` selects one variant; other ``image`` options
            do not apply. ``maxitems: 1`` produces one object or ``null``.

Their output is typed on resources and embeds. Give resources different
``resourceType`` values when their processors differ; embedded schemas
otherwise combine the possible outputs with ``anyOf``.

Use a :ref:`column callback <tca-api:column-callbacks>` for computed values
from your DI-created domain service. Describe other structured processors
through :doc:`OpenAPI typing <ContentTypes>`, not a second schema contract.
