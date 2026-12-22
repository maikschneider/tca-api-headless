..  _endpoints-content:

============================
Render the content of a page
============================

..  code-block:: json
    :caption: A page's regions (shortened)

    {
        "regions": {
            "main": [
                {"uid": 201, "CType": "text", "header": "Welcome", "bodytext": []},
                {"uid": 202, "CType": "image", "header": "Gallery", "image": []}
            ]
        }
    }

Dispatch on ``CType``. ``headless_content`` is an embed-only catalog: direct
requests answer ``405``. Region content has no ``@id`` or ``@type``. Your
site's :doc:`/Configuration/Regions` selects types; :doc:`/Frontend/Contract`
describes generated types.

Choose a renderer per type
==========================

..  list-table::
    :header-rows: 1

    *   -   ``CType``
        -   Type-specific fields
    *   -   ``header``
        -   Header fields only.
    *   -   ``text``
        -   ``bodytext`` as Portable Text.
    *   -   ``textmedia``
        -   Portable Text, ``assets``, gallery fields.
    *   -   ``textpic``
        -   Portable Text, ``image``, gallery fields.
    *   -   ``image``
        -   ``image``, gallery fields.
    *   -   ``bullets``
        -   ``bodytext`` as lines; ``bullets_type: 2`` gives ``{term, definition}`` items.
    *   -   ``table``
        -   ``bodytext: {head, body, foot}``, ``table_caption``,
            ``table_header_position``, ``table_class``.
    *   -   ``uploads``
        -   ``media``, ``filelink_size``, ``uploads_description``, ``uploads_type``, ``target``.
    *   -   ``html``
        -   ``bodytext`` as unsanitized editorial HTML. Render only for trusted editors.
    *   -   ``shortcut``
        -   Referenced content as ``records``.
    *   -   ``menu_*``
        -   Selected items as ``menu``; see the menu table below.

All built-in types send ``header``, appearance fields (``layout``,
``frame_class``, ``space_before_class``, ``space_after_class``) and ``categories``.
Except ``html``/``shortcut``, they also send ``subheader``, ``header_layout``,
``header_position`` and ``header_link``. Columns follow each type's backend form.

Table rows already apply the stored delimiter, enclosure and column count;
blank lines stay empty rows. ``head``/``foot`` are empty when unset.
``table_header_position: 2`` means header cells in the first column;
``table_class`` is the stored select value, not a CSS class name.

Render rich text and links
==========================

..  code-block:: json

    {"href": "https://www.example.org/about", "target": "_blank", "title": null}

Link columns use ``{href, target, title}`` or ``null``. Portable Text links use
the same fields plus ``_key``/``_type`` in ``markDefs``. ``href`` is absolute;
only HTTP(S), ``mailto`` and ``tel`` survive. Unresolved links, bare anchors
and record links have no link object; rich text keeps their text.

Rich text supports paragraphs, headings, quotes, nested lists, decorators
(``strong``, ``em``, ``underline``, ``strike-through``, ``sup``, ``sub``, ``code``)
and links. Scripts/styles are removed; unsupported markup becomes text, without
classes or styles. A CKEditor code block becomes ``{_type: "code", _key,
code, language?}``, preserving indentation and line breaks. Render it as text,
not HTML. Narrow on ``_type`` before accessing block children.

Rich-text tables become ``_type: "table"`` blocks: optional ``caption``,
``rows`` with ``header``, and cells with ``header``, ``colSpan``, ``rowSpan``,
``markDefs`` and ``children``. Cell content uses spans; paragraphs/lists become
lines. Code blocks and tables inside lists split the surrounding list item.

Render responsive images
========================

..  code-block:: html
    :caption: Astro component; pass image and sizes as props

    ---
    const { image, sizes = '100vw' } = Astro.props;
    const variant = image.variants.default ?? Object.values(image.variants)[0];
    ---
    {variant && <picture>
      {variant.sources.map((source) => (
        <source type={`image/${source.format}`} sizes={sizes}
          srcset={source.srcset.map((item) => `${item.url} ${item.width}w`).join(', ')} />
      ))}
      <img src={variant.fallback.url} width={variant.fallback.width}
        height={variant.fallback.height} alt={image.metadata.alternative ?? ''}
        loading="lazy" />
    </picture>}

``image``, ``assets`` and page ``media`` contain file metadata and absolute URLs.
``variants`` maps crop names to ``fallback: {url, width, height}`` and
``sources: [{format, srcset: [{url, width}]}]``. Without stored crops you get
``default``. SVGs keep intrinsic dimensions and have no source candidates;
non-images have no variants. Unproducible sources or oversized raster
fallbacks are omitted and logged. See image settings in :doc:`/Configuration/Index`.
You can select one crop with a column's ``image.cropVariant``; a missing crop
uses the uncropped image. Other TCA API ``image`` options do not apply here.

``metadata`` contains title, alternative text, description and copyright;
reference values override file metadata. Set ``sizes`` for your layout.
Gallery fields are ``imagecols``, ``imagewidth``, ``imageheight``, ``imageorient``,
``imageborder`` and ``image_zoom``. Unset dimensions are ``0``. Orientation:
``0/1/2`` center/right/left above, ``8/9/10`` below, ``17/18`` right/left with
text wrapping, ``25/26`` right/left in text without wrapping. Border/zoom are
``0`` or ``1``.

Play video, audio and online media
==================================

A file's ``media`` is ``null`` or a playback descriptor:

*   ``video``: ``sources`` (URL and MIME type), ``poster``, ``autoplay``,
    ``loop``, ``muted``, ``controls``. Posters are ``null`` without a provider.
*   ``audio``: the same except ``poster``.
*   ``external``: ``provider``, ``id``, ``url`` and ``embedUrl`` for YouTube/Vimeo,
    without iframe markup.

Local formats follow TYPO3's video/audio renderers. Autoplay comes from the
reference; autoplaying video is muted, controls are enabled and loop is false.
Other online media helpers need a provider or the file is omitted and logged
(debug mode fails). See :doc:`/Extending/MediaAndForms`. Obtain consent before
loading external players and configure your frontend's ``frame-src`` CSP.

Build content menus
===================

..  list-table::
    :header-rows: 1

    *   -   ``CType``
        -   ``menu`` selects
    *   -   ``menu_pages``
        -   Selected pages, in selected order.
    *   -   ``menu_subpages``
        -   Their subpages.
    *   -   ``menu_abstract``
        -   Subpages with ``abstract``.
    *   -   ``menu_sitemap``
        -   Site tree, seven levels deep.
    *   -   ``menu_sitemap_pages``
        -   Selected pages' subtrees, seven levels deep.
    *   -   ``menu_section``
        -   Selected pages, otherwise this page, with ``sections``.
    *   -   ``menu_section_pages``
        -   Subpages with ``sections``.
    *   -   ``menu_recently_updated``
        -   Up to ten selected pages/subpages changed in seven days, newest first.
    *   -   ``menu_related_pages``
        -   Up to ten site pages matching a selected page keyword, by title.
    *   -   ``menu_categorized_pages``
        -   Pages of selected categories/field, by title.
    *   -   ``menu_categorized_content``
        -   Site content in selected categories, by sorting, with its page ``url``.

Without selected pages, page menus start here; ``menu_sitemap`` starts at the
site root. Recently updated/related menus omit search-excluded pages.
Page items contain ``uid``, ``title``, ``nav_title``, ``doktype`` and ``url``;
links/shortcuts also have ``target`` (see :doc:`Navigation`). Tree menus add
``children``. Sections contain ``uid``, ``CType`` and ``header`` for content
marked for section menus; link to ``#c<uid>``. Spacers are never listed.

Render file links
=================

``uploads.media`` merges references then file collections, deduplicates files
and applies sorting/direction. Those source/sorting fields are not sent.
Static, folder (optionally recursive), category and registered collection types
are supported, with public-storage files only. Missing folders/types log warnings.

``filelink_size: 1`` displays ``fileSize``; ``uploads_description: 1`` displays
``metadata.description``. ``uploads_type`` is 0 for no icon, 1 for an extension
icon, 2 for a thumbnail; no processed thumbnail is supplied. ``target`` is the
HTML link target. File ``metadata.title`` uses the reference, else localized
metadata. Folder additions need expiry or a cache flush.

Compose shortcuts, containers and FlexForms
===========================================

Shortcuts send ``records`` in selection order, nesting three levels deep;
cycles are excluded. In free language mode, referenced elements keep their own
language. Nested shortcuts beyond the limit have empty ``records``.

With b13/container installed, catalog container types send child ``regions``
by grid-column ``identifier``, otherwise by numeric ``colPos``. Register and
select your type as described in :doc:`/Extending/ContentTypes`. Children appear
only inside the container, not at page level; undefined columns are omitted.
Containers nest ten levels, with empty regions below that and no cycles.
Connected translations use translated children; free mode uses own-language
children of the container or its original. Fallback types have no children.

``pi_flexform`` is ``null`` unless your type has an explicit mapping. Mapped
strings, numbers, booleans, links, rich text and files are typed in OpenAPI;
translations use their own values/files. Invalid stored values log a processing
error and return ``null`` (debug mode fails). See :doc:`/Extending/ContentTypes`.

Use categories
==============

Pages and full content types embed ``categories`` in editor order as
``{uid, title, parent}`` with ``@type: "HeadlessCategory"``. Two parent levels
are embedded; beyond that ``parent`` is a uid, and top-level parents are ``null``.
Connected translations use the original's assignments; free records use their
own. Unavailable categories are omitted; an inaccessible parent becomes
``null``. ``headless_categories`` has no standalone endpoint (``405``);
descriptions and reverse assignments never leave the backend. On your own
category columns, use ``'embed' => ['depth' => 3]`` for the same hierarchy.
