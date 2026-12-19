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
this extension. :ref:`extbase-records` walks through it as a recipe.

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
    *   -   Domain plugins
        -   A class implementing
            ``MaikSchneider\TcaApiHeadless\Plugin\DomainPlugin`` sends the
            route arguments a plugin allows with the path lookup, see
            :ref:`extension-points-domain-plugins`.
    *   -   Page title providers
        -   A TYPO3 ``PageTitleProviderInterface`` service tagged
            ``tca_api_headless.page_title_provider`` resolves page titles, also
            of a route's record, see
            :ref:`extension-points-page-title-providers`.
    *   -   Record sitemaps
        -   A class implementing
            ``MaikSchneider\TcaApiHeadless\Sitemap\RecordSitemap`` lists the
            records of a resource in the sitemaps, see
            :ref:`sitemap-records`.
    *   -   Online media providers
        -   A class implementing
            ``MaikSchneider\TcaApiHeadless\Media\OnlineMediaProvider`` sends
            the files of another online media helper as external media, see
            :ref:`extension-points-media`.
    *   -   Video posters
        -   A class implementing
            ``MaikSchneider\TcaApiHeadless\Media\VideoPoster`` gives local
            videos a poster image, see :ref:`extension-points-media`.
    *   -   Own resources
        -   A TCA API resource with the settings of this extension joins the
            headless sites, see :ref:`extension-points-resources`.
    *   -   Column processors
        -   ``MaikSchneider\TcaApiHeadless\Processing\LinkProcessor``,
            ``MaikSchneider\TcaApiHeadless\Processing\RichTextProcessor``,
            ``MaikSchneider\TcaApiHeadless\Processing\ResponsiveImageProcessor`` and
            ``MaikSchneider\TcaApiHeadless\Processing\RouteProcessor`` as
            ``processor`` of a column of any resource, see
            :ref:`extension-points-processors`.
    *   -   OpenAPI typing
        -   TCA API's :ref:`ModifyOpenApiDocumentEvent
            <tca-api:events-modify-openapi-document>` and the schema names
            ``HeadlessContentRead`` (with its ``CType`` discriminator mapping),
            ``HeadlessLink``, ``HeadlessImage`` and ``PortableText``, see
            :ref:`extension-points-openapi`.
    *   -   Categories
        -   A category column of any resource with ``embed`` sends its
            categories like pages and content do (``@type``
            ``HeadlessCategory``), see :ref:`resources-categories`.
    *   -   Upload scan
        -   A listener of
            ``MaikSchneider\TcaApiHeadless\Form\Upload\BeforeUploadLeavesQuarantineEvent``
            rejects uploaded files of forms before they leave the quarantine,
            see :ref:`extension-points-upload-scan`.
    *   -   Form element adapters
        -   A class implementing
            ``MaikSchneider\TcaApiHeadless\Form\FormElementAdapter`` serves
            a form element type of another extension as a field, typed in the
            OpenAPI document, see :ref:`forms-custom`.
    *   -   Form finisher adapters
        -   A class implementing
            ``MaikSchneider\TcaApiHeadless\Form\FormFinisherAdapter`` serves
            a finisher of another extension with its effect and typed result,
            see :ref:`forms-custom`. Validators of other extensions need no
            adapter.

The responses and the OpenAPI document are a contract of their own, see
:ref:`contract`; the site settings in :ref:`configuration` are public as well.
Everything else is internal: the PHP classes of the extension marked
``@internal``, their services, and the identifiers and order of its event
listeners.

..  _extension-points-upload-scan:

Upload scan
===========

Every file of an enabled upload field passes
``BeforeUploadLeavesQuarantineEvent`` when the form is submitted, before it
leaves the quarantine and before any finisher runs. A listener reads the file
(``getFile()``, a FAL file in the quarantine), the form and field identifiers
and the request, and calls ``reject()`` to keep it out; the first rejection
stops the event. The page of the field is answered again with the error,
``reject('…')`` sets its message, else a localized default. A rejected file
never leaves the quarantine and is deleted with the interaction.

..  code-block:: php
    :caption: EXT:my_scanner/Classes/EventListener/ScanUpload.php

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

..  _extension-points-domain-plugins:

Domain plugins
==============

A plugin, like a news list or detail, is never executed: the frontend renders
its records from a TCA API resource of the extension. What an editor placed is
a content element like any other. Add the plugin's content type to the
catalog (see :ref:`resources-content-project-types`) and send its settings with
a :ref:`FlexForm mapping <resources-flexform>`; columns like ``pages`` or
``recursive`` are only sent where the catalog lists them.

Which record or page of results a URL shows comes from the plugin's route
enhancer. A class implementing
``MaikSchneider\TcaApiHeadless\Plugin\DomainPlugin`` (registered as a service
automatically) names the route arguments the path lookup sends for a plugin:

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

..  list-table::
    :header-rows: 1
    :widths: 20 80

    *   -   ``type``
        -   Value
    *   -   ``string``, ``integer``
        -   The argument as this type; both take an optional list of allowed
            ``values``, sent as ``enum``.
    *   -   ``record``
        -   The uid of a record of ``resource``, a TCA API resource with a
            ``show`` endpoint, sent as ``{@type, @id, uid}``. The frontend
            fetches the record from ``@id``; the resource decides whether the
            visitor may see it (core's route aspects resolve records of every
            user group).

For a detail URL resolved by a ``PersistedAliasMapper``, the page found
carries the arguments under the plugin's content type:

..  code-block:: json
    :caption: GET /_api/headless_pages?path=/event/concert (shortened)

    {
        "hydra:member": [
            {
                "@type": "HeadlessPages",
                "@id": "/_api/headless_pages/12",
                "uid": 12,
                "plugins": {
                    "mycalendar_eventdetail": {
                        "action": "show",
                        "event": {"@type": "CalendarEvent", "@id": "/_api/calendar_events/5", "uid": 5}
                    }
                }
            }
        ]
    }

Only the route arguments of the plugin's namespace (the ``Extbase`` enhancer
derives it from ``extension`` and ``plugin``) are sent, and of those only the
ones the plugin names, with a value its ``type`` and ``values`` allow; nested
arguments are never sent. Arguments without an aspect are whatever the URL
holds: a value that doesn't fit is left out, ``plugins`` too when no argument
is left. The OpenAPI document types ``plugins`` in ``HeadlessPagesLookup``
for every domain plugin. A cached lookup is flushed by an edit of the tables of
``record`` resources and expires when one of their records starts or ends.

The content type must be a content type (``CType``) of ``tt_content``. A
plugin of the content type ``list`` (``list_type``), which TYPO3 13 still
registers by default, is rejected: register it as content type, as TYPO3 14
requires, and migrate its content elements. A domain plugin of an unknown
content type, with an invalid namespace, without arguments, with an unknown
``type`` or option, invalid ``values``, a ``record`` without a resource with a
``show`` endpoint, or two domain plugins of one content type or namespace make
the path lookup and the OpenAPI document fail.

..  _extension-points-page-title-providers:

Page title providers
====================

``meta.title`` of a page and ``title`` of the path lookup come from TYPO3 page
title providers (``TYPO3\CMS\Core\PageTitle\PageTitleProviderInterface``), the
first non-empty title wins. TYPO3 orders them by TypoScript
(``config.pageTitleProviders``), which the API never parses, so a provider
counts once its service is tagged ``tca_api_headless.page_title_provider``
with an ``identifier`` and, optionally, ``before`` and ``after``
(comma-separated identifiers), ordered like the TypoScript configuration. The
extension tags those of core and EXT:seo: ``seo`` (``seo_title``) before
``record`` (``title``).

A provider gets the request of the API with the site and language, the route
of the URL as ``routing`` (``PageArguments``, its arguments also as query
parameters) and the page as ``frontend.page.information`` (``getId()``,
``getPageRecord()`` in the request language, ``getRootLine()``). A provider
of a domain plugin titles a detail URL by the record of its route:

..  code-block:: yaml
    :caption: EXT:my_calendar/Configuration/Services.yaml

    services:
      MyVendor\MyCalendar\PageTitle\EventTitleProvider:
        tags:
          - name: tca_api_headless.page_title_provider
            identifier: calendar
            before: seo

..  code-block:: php
    :caption: EXT:my_calendar/Classes/PageTitle/EventTitleProvider.php

    use TYPO3\CMS\Core\PageTitle\AbstractPageTitleProvider;
    use TYPO3\CMS\Core\Routing\PageArguments;

    final class EventTitleProvider extends AbstractPageTitleProvider
    {
        public function getTitle(): string
        {
            $routing = $this->request->getAttribute('routing');
            $uid = $routing instanceof PageArguments
                ? ($routing->getRouteArguments()['tx_mycalendar_eventdetail']['event'] ?? null)
                : null;

            // Read the event as the visitor may see it, in the request
            // language; '' leaves the title to the next provider.
            return $uid !== null ? $this->eventTitle((int)$uid) : '';
        }
    }

The fixture ``headless_calendar`` has a complete one. The page itself
(``GET /_api/headless_pages/{uid}``) has no route: its ``routing`` holds the
page only.

Providers run without the frontend renderer: no TypoScript
(``frontend.typoscript``), no plugin output. A provider whose title a plugin
sets while it renders, like core's ``RecordTitleProvider`` (TYPO3 14) or the
title providers of most extensions, stays empty and is not tagged; read the
record of the route instead. A provider that relies on the renderer and throws
makes the response fail with an exception naming it. A tag without
``identifier``, an identifier used twice, ``before``/``after`` that are no
string, or a tagged service that is no page title provider make every page
fail. The title is cached with the response, which an edit of the page or of
a record of a domain plugin's ``record`` resource flushes; a title read from
other records lasts until the cached response expires.

..  _extension-points-media:

Online media and video posters
==============================

TYPO3's online media helpers (``$GLOBALS['TYPO3_CONF_VARS']['SYS']['fal']['onlineMediaHelpers']``)
store a video of a provider as a file holding its id. YouTube and Vimeo are
sent as :ref:`external media <resources-content-media>`; the files of any
other helper need an ``OnlineMediaProvider`` for its file extension. It
returns the URL of the provider's player, id and URL come from the helper. One
provider per extension: a second one is a configuration error, which empties
the file columns and is logged (in TCA API's debug mode it fails the response).

..  code-block:: php
    :caption: EXT:my_dailymotion/Classes/Api/DailymotionProvider.php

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

TYPO3 stores no poster for a local video. A ``VideoPoster`` finds one, for
example in a field the project adds to the file metadata; the first that
returns an image wins. The poster is scaled down to
:confval:`tca-api-headless-images-maxwidth` and sent as absolute URL (``null``
with an error logged when the graphics backend can't scale it down), and an
edit of its metadata flushes the cached pages that show the video.

..  code-block:: php
    :caption: EXT:site_package/Classes/Api/SameNamePoster.php

    use MaikSchneider\TcaApiHeadless\Media\VideoPoster;
    use TYPO3\CMS\Core\Resource\File;
    use TYPO3\CMS\Core\Resource\FileReference;

    // The JPEG named like the video, next to it
    final class SameNamePoster implements VideoPoster
    {
        public function poster(FileReference $video): ?File
        {
            $file = $video->getOriginalFile();
            $name = $file->getNameWithoutExtension() . '.jpg';
            $folder = $file->getParentFolder();
            $poster = $folder->hasFile($name) ? $folder->getFile($name) : null;

            return $poster instanceof File ? $poster : null;
        }
    }

Both are found by their interface in a service of the extension
(``autoconfigure``).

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
    *   -   ``RouteProcessor``
        -   The URL a route enhancer generates for the record, absolute and on
            the frontend base, or ``null``, see :ref:`extbase-records-resource`.
    *   -   ``ResponsiveImageProcessor``
        -   The files of a ``type=file`` column as :ref:`images
            <resources-content-images>` with the site's image profile, and
            how to play :ref:`video, audio and online media
            <resources-content-media>`, typed as ``HeadlessImage``.

..  _extension-points-openapi:

OpenAPI typing
==============

TCA API types the output of its own processors only. A listener of
:ref:`ModifyOpenApiDocumentEvent <tca-api:events-modify-openapi-document>`
types the output of an own processor. The event fires per site, and the
document holds the content types the site delivers: each has a schema in the
``CType`` discriminator mapping of ``HeadlessContentRead``. The schemas
``HeadlessLink``, ``HeadlessImage`` and ``PortableText`` may be referenced by ``$ref`` when the
document contains them. Don't rely on the order of this extension's listeners.

..  _extension-points-policy:

Stability and deprecation
=========================

The extension points above are stable: from 1.0.0 on they are public
contract, and breaking them needs a new major version. This covers the
interfaces and the event with their method signatures, the service tags and
their attributes, the resource settings, processor class names and schema
names listed here, and the behaviour this chapter documents. 0.x versions
broke them where the changelog says so; its `Upgrading to 1.0
<https://github.com/maikschneider/tca-api-headless/blob/main/CHANGELOG.md#upgrading-to-10>`__
section lists every such change.

From 1.0.0 on, a public extension point is first deprecated in a minor
version, listed in the changelog and triggering an ``E_USER_DEPRECATED`` error
when used, and removed in the next major version at the earliest. Internal
code changes without notice.
