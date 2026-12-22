..  _extending-content-types:

=====================================
Add your content types to the catalog
=====================================

..  code-block:: php
    :caption: EXT:site_package/Configuration/TcaApi/Overrides/HeadlessContent.php

    use MaikSchneider\TcaApiHeadless\Processing\RichTextProcessor;
    use Vendor\SitePackage\Api\TagListProcessor;

    $GLOBALS['TCA_API']['headless_content']['general']['recordTypes']['include'][] = 'site_teaser';
    $GLOBALS['TCA_API']['headless_content']['columns'] += [
        'tx_site_intro' => ['groups' => ['list', 'show'], 'processor' => RichTextProcessor::class],
        'tx_site_tags' => ['groups' => ['list', 'show'], 'processor' => TagListProcessor::class],
        'tx_site_topics' => ['groups' => ['list', 'show'], 'embed' => ['columns' => ['title']]],
        'tx_site_items' => ['groups' => ['list', 'show'], 'embed' => ['columns' => ['title', 'bodytext']]],
    ];

..  code-block:: yaml
    :caption: config/sites/<identifier>/settings.yaml

    tca_api_headless:
      contentTypes:
        - text
        - site_teaser
        - shortcut

Register the CType and its backend form in your extension first. The catalog
sends only columns that you declare and the type's backend form shows. The
catalog is shared; each site chooses its delivered types with ``contentTypes``.
``fallbackCTypes`` sends types that are not in your site's ``contentTypes``
in the minimal ``{uid, CType, header}`` shape; it is not a way to deliver
your full custom response.

Use TCA API processors, files and embedded relations on these columns.
``bodytext`` becomes Portable Text on project types automatically; use
``RichTextProcessor`` for other rich text columns. To embed records with
their own resource definition and processors, see :doc:`Records`.

Map FlexForm values
===================

..  code-block:: php
    :caption: EXT:site_package/Classes/Api/TeaserFlexForm.php

    use MaikSchneider\TcaApiHeadless\FlexForm\FlexFormMapping;

    final class TeaserFlexForm implements FlexFormMapping
    {
        public function contentType(): string
        {
            return 'site_teaser';
        }

        public function fields(): array
        {
            return [
                'title' => ['path' => 'settings.title', 'type' => 'string'],
                'limit' => ['path' => 'settings.limit', 'type' => 'integer'],
                'layout' => ['path' => 'settings.layout', 'type' => 'string', 'values' => ['cards', 'list']],
                'showDate' => ['path' => 'settings.showDate', 'type' => 'boolean'],
                'link' => ['path' => 'settings.link', 'type' => 'link'],
                'intro' => ['path' => 'settings.intro', 'type' => 'richText'],
                'image' => ['path' => 'settings.image', 'type' => 'files'],
            ];
        }
    }

Register the class as a service with ``autoconfigure: true``. The interface
adds the tag ``tca_api_headless.flexform_mapping``. Each output name starts
with a letter and contains only letters, digits and underscores. ``path``
names a field of the CType's FlexForm data structure, on any sheet; unlisted
fields stay on the server.

..  list-table:: Mapping types
    :header-rows: 1

    *   -   Type
        -   Output and options
    *   -   ``string``, ``integer``, ``number``, ``boolean``
        -   The stored value as that type, or ``null`` when absent. Empty
            values are ``null`` except for strings. ``string`` and ``integer``
            accept a non-empty list of correctly typed ``values`` as an enum.
    *   -   ``link``
        -   ``HeadlessLink`` or ``null``.
    *   -   ``richText``
        -   ``PortableText``.
    *   -   ``files``
        -   A list of TCA API ``FileObject`` values from a ``type=file`` field.

A translated element uses its own FlexForm values and files. Without a
mapping, a type showing ``pi_flexform`` sends it as ``null``; raw XML is never
sent. The site's OpenAPI document describes the mapped object.

..  list-table:: Mapping errors
    :header-rows: 1

    *   -   Configuration or stored value
        -   Result
    *   -   Duplicate CType mapping, no fields, invalid output name, unknown
            option or type, missing or ambiguous data-structure path, invalid
            ``values``, or ``files`` on a non-file field
        -   OpenAPI generation fails. Column processing returns ``null`` and
            logs an error; ``tca_api.debugMode`` makes the request fail.
    *   -   Invalid stored XML or a value outside its declared type or enum
        -   ``pi_flexform: null`` and a column processing error;
            the request fails in debug mode.

Type your processor output
==========================

..  code-block:: php

    use MaikSchneider\TcaApi\Event\ModifyOpenApiDocumentEvent;
    use TYPO3\CMS\Core\Attribute\AsEventListener;

    #[AsEventListener('site-package/describe-tags')]
    final class DescribeTags
    {
        public function __invoke(ModifyOpenApiDocumentEvent $event): void
        {
            $document = $event->getDocument();
            $mapping = (array)($document['components']['schemas']['HeadlessContentRead']['discriminator']['mapping'] ?? []);
            $reference = $mapping['site_teaser'] ?? null;
            if ($reference === null) {
                return;
            }
            $name = substr($reference, strlen('#/components/schemas/'));
            $document['components']['schemas'][$name]['properties']['tx_site_tags'] = [
                'type' => 'array',
                'items' => ['type' => 'string'],
            ];
            $event->setDocument($document);
        }
    }

For a column named ``tx_site_tags`` with a custom processor returning a list
of strings, add a listener like this. Use TCA API's :ref:`ModifyOpenApiDocumentEvent
<tca-api:events-modify-openapi-document>` to describe your custom processors.
The event fires per site. Locate the CType's schema through
``HeadlessContentRead.discriminator.mapping`` and replace the processed
column's schema there; each delivered CType has its own schema, such as
``HeadlessContentSiteTeaserRead``. Do not rely on listener order.

Reference ``#/components/schemas/HeadlessLink``, ``HeadlessImage`` or
``PortableText`` only when the document contains that schema. TCA API types
its own processors; this extension also types the four processors listed in
:doc:`Records`. Your other processors need their own schema descriptions.
