..  _known-problems:

=========================
Check limits before setup
=========================

Core differences
================

..  list-table::
    :header-rows: 1
    :widths: 25 37 38

    *   - Feature
        - TYPO3 13.4
        - TYPO3 14.3
    *   - Link pages (doktype 3)
        - Resolve a URL.
        - Also resolve page and section targets; shortcuts can follow link pages.
    *   - File changes and cache tags
        - Changing file contents needs a manual cache flush.
        - Core can flush tags with ``frontend.cache.autoTagging``.
          Metadata edits refresh dependent responses on both cores.
    *   - Form uploads
        - One file per field; native Count validation can reject that field.
        - Several files per field are supported.
    *   - Form rich text
        - StaticText and Checkbox labels are plain text.
        - StaticText and optional ``richLabel`` support Portable Text.
    *   - Form configuration
        - Frontend TypoScript registers YAML and applies overrides.
        - Since 1.0.0 no frontend TypoScript; use YAML, definition events and
          label overrides.
    *   - Backend session responses
        - Core can replace cache headers with ``no-cache, no-store``.
        - Preview responses carry ``private, no-store``.

See :doc:`../Forms/Index` and :doc:`../Forms/Fields` for form configuration.

Unsupported workflows
=====================

*   No Fluid/plugin output rendering or TypoScript JSON layer. Deliver domain
    records through :doc:`../Extending/Records`, not rendered plugin HTML.
*   No mount-point delivery, including cross-site mounts. Cross-site shortcuts
    can return URL-only targets, not the other site's content.
*   No cross-origin browser sessions. Use a same-origin API proxy or a
    server-rendered frontend that forwards sessions. Public cross-origin
    reads can use CORS. See :doc:`../Frontend/Sessions`.
*   Editor previews require an administrator's backend session. There are no
    visitor share links, simulated dates/groups or non-admin preview grants.
*   No built-in registration, OAuth session verification or integrations for
    third-party form/search extensions. Their owners can use the public
    extension points.
*   No exactly-once guarantee for form effects outside TYPO3. Keep the same
    request ID and body when recovering a lost answer. A ``partial`` or
    ``unknown`` outcome needs checking before a new interaction; see
    :doc:`../Forms/Protocol`.
*   No offline submission queue, resumable/cloud upload flow or browser-side
    upload image editor. Custom field shapes and finishers need adapters;
    arbitrary Fluid templates are not converted.
*   No separate frontend host per language or frontend base variants.
    ``frontendBase`` is one site setting.

Ordering and cache boundaries
=============================

Inline embeds follow TCA API's relation ordering; ``foreign_sortby`` is not
currently applied to inline relations. Track the upstream
`ordering issue <https://github.com/maikschneider/tca-api/issues/360>`__ when
planning a renderer that depends on a custom inline sort.

Database-backed cache expiry can overlap a scheduled transition by one
second. Site configuration changes, direct SQL writes and external file
changes may require manual invalidation. Static frontend builds and proxy
caches do not refresh merely because TYPO3 flushed its response cache.
See :doc:`../Configuration/Caching` and :doc:`../Deployment/Index`.
