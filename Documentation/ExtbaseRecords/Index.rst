..  _extbase-records:

======================
Custom Extbase records
======================

The records of an Extbase extension (events, products, jobs, …) reach a
headless frontend as a TCA API resource of that extension. Its domain logic
stays where it is: models, repositories and services keep serving backend
modules, commands and other frontends. The API reads the records through their
TCA, never executes a plugin and adds no second contract: the site's OpenAPI
document types every response.

The recipe below uses the extension points of :ref:`extension-points`. The
functional test fixture
`headless_calendar <https://github.com/maikschneider/tca-api-headless/tree/main/Tests/Functional/Fixtures/Extensions/headless_calendar>`__
implements it, and
`ExtbaseRecordsTest <https://github.com/maikschneider/tca-api-headless/blob/main/Tests/Functional/ExtensionPoints/ExtbaseRecordsTest.php>`__
runs it end to end on TYPO3 13.4 and 14.3.

..  _extbase-records-resource:

The resource
============

One TCA API resource lists and shows the records:

..  code-block:: php
    :caption: EXT:my_calendar/Configuration/TcaApi/CalendarEvents.php

    use MaikSchneider\TcaApi\Filter\MmFilter;
    use MaikSchneider\TcaApi\Filter\RangeFilter;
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
            'location' => ['groups' => ['list', 'show'], 'embed' => ['columns' => ['title']]],
            'categories' => ['groups' => ['list', 'show'], 'embed' => ['depth' => 3]],
        ],
        'virtualProperties' => [
            // The event on the site's detail page, through its route enhancer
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

Only the columns listed are sent: ``slug``, ``fe_group`` or an internal note
stay on the server. Only the declared :ref:`filters <tca-api:filters>` apply
(``?filters[categories]=5``, ``?filters[starts_at][gte]=1924992000``); a filter
on another column is ignored. :ref:`extension-points-resources` explains the
settings of ``general`` and ``cache``.

``RouteProcessor`` sends the URL the route enhancer of the target page
generates for the record, like TCA API's :ref:`RouteEnhancerProcessor
<tca-api:route-enhancer>` and with its ``route`` options, in the request
language. Unlike that processor, the URL is always absolute, whatever
``absolute`` says, and on the site's :confval:`frontend base
<tca-api-headless-frontendbase>`, like every page URL of this extension; it is
``null`` where the frontend has no page: a detail page that is hidden, ended or
not served in the request language. A cached response is flushed by an edit of
the target page or its translations and expires when one of them starts or
ends. The OpenAPI document types the URL as ``uri`` or ``null``. The detail
page comes from a setting of the extension's site set, so every site that
includes the set names its own:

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

Without a detail page (``0``), ``url`` is ``null``.

..  _extbase-records-placement:

Placement
=========

Editors place the records with content elements, which the frontend renders
from the resource:

*   A content type with a relation to the records embeds them with the columns
    of the resource, see :ref:`extension-points-resources`.
*   A list or detail plugin is a content type of the catalog, with its settings
    as :ref:`FlexForm values <resources-flexform>`. Its
    :ref:`domain plugin <extension-points-domain-plugins>` sends the record or
    page of results of a URL with the path lookup.

The plugin's controller is never executed; it may keep rendering the records
for a classic frontend.

..  _extbase-records-flow:

From list to detail
===================

The frontend lists the records, links each to its ``url``, and resolves a
detail URL through the path lookup like any other page:

..  code-block:: text

    GET /de/_api/calendar_events?filters[categories]=5
        → hydra:member[0].url = https://example.org/de/veranstaltung/konzert
    GET /de/_api/headless_pages?path=/veranstaltung/konzert
        → hydra:member[0].plugins.mycalendar_eventdetail.event.@id = /_api/calendar_events/12
    GET /de/_api/calendar_events/12
        → the record, as in the list

The path is relative to the base of the site language, and the record's
``@id`` is fetched below that base too.

..  _extbase-records-access:

Access and languages
====================

The resource decides on access wherever its records appear: hidden, scheduled
and login-protected records are left out of lists, filtered lists and embeds
and answer ``404`` on their own, for visitors who may not see them. A route
aspect resolves the slug of any record, so a detail URL of a record for members
only still finds its page; fetching the record then fails for other visitors.
:ref:`Site storage pages <tca-api:site-storage-pages>` keep one site's records
out of another site.

A request below a language base gets the records in that language, as the
site language's ``fallbackType`` defines: translated records with their
translated columns, untranslated ones in the default language where the
language falls back to it. ``url`` uses the translated detail page and slug, and
the path lookup sends the uid of the default-language record, which the
resource shows translated below the same language base.

..  _extbase-records-domain-logic:

Domain logic
============

Values the records don't store come from the extension's own services, not
from a plugin or a template:

*   A ``callback`` of a column or virtual property (see
    :ref:`TCA API <tca-api:column-callbacks>`) computes a value from the row;
    its class is created with dependency injection.
*   An own column processor returns structured values; a listener of
    :ref:`ModifyOpenApiDocumentEvent <tca-api:events-modify-openapi-document>`
    types them, see :ref:`extension-points-openapi`.
