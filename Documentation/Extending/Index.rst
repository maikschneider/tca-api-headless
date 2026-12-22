..  _extending:

==============================
Extend the headless contract
==============================

Choose the extension point you need. Keep your domain logic in your own
extension; expose its data through the site's TCA API contract.

..  list-table:: Public extension points
    :header-rows: 1
    :widths: 30 70

    *   -   Extension point
        -   Use it to
    *   -   Content catalog
        -   Add ``general.recordTypes.include`` and ``columns`` to
            ``headless_content``; deliver them through the site's
            ``tca_api_headless.contentTypes``. See :doc:`ContentTypes`.
    *   -   FlexForm mappings
        -   Send typed settings with ``FlexFormMapping``. See :doc:`ContentTypes`.
    *   -   Domain plugins
        -   Allow route arguments through ``DomainPlugin``. See :doc:`Records`.
    *   -   Page title providers
        -   Tag a TYPO3 ``PageTitleProviderInterface`` service with
            ``tca_api_headless.page_title_provider``. See :doc:`Records`.
    *   -   Record sitemaps
        -   List resource URLs through ``RecordSitemap``. See :doc:`Records`.
    *   -   Online media providers
        -   Describe another online media helper through
            ``OnlineMediaProvider``. See :doc:`MediaAndForms`.
    *   -   Video posters
        -   Supply local video images through ``VideoPoster``. See :doc:`MediaAndForms`.
    *   -   Own resources
        -   Join headless sites with TCA API resource settings. See :doc:`Records`.
    *   -   Column processors
        -   Use ``LinkProcessor``, ``RichTextProcessor``,
            ``ResponsiveImageProcessor`` and ``RouteProcessor`` on your
            resource columns. See :doc:`Records`.
    *   -   OpenAPI typing
        -   Describe custom output with TCA API's
            ``ModifyOpenApiDocumentEvent`` and the public schemas
            ``HeadlessContentRead``, ``HeadlessLink``, ``HeadlessImage`` and
            ``PortableText``. See :doc:`ContentTypes`.
    *   -   Categories
        -   Embed a category column as ``HeadlessCategory`` with
            ``'embed' => ['depth' => 3]``. See :doc:`Records`.
    *   -   Upload scan
        -   Reject a file with ``BeforeUploadLeavesQuarantineEvent``.
            See :doc:`MediaAndForms`.
    *   -   Form element adapters
        -   Describe custom fields with ``FormElementAdapter``. See :doc:`MediaAndForms`.
    *   -   Form finisher adapters
        -   Describe effects and results with ``FormFinisherAdapter``.
            Validators need no adapter. See :doc:`MediaAndForms`.

Stability and deprecation
=========================

The responses, site-specific OpenAPI document and site settings are public
contracts too. See :doc:`../Frontend/Contract` and :doc:`../Configuration/Index`.

From 1.0.0, breaking these extension points requires a new major version.
This covers their method signatures, service tags and attributes, resource
settings, processor class names, schema names and documented behaviour.
There is no 1.0.0 release yet; consult the changelog for changes before 1.0.0.

From 1.0.0, a public extension point is deprecated in a minor version, listed
in the changelog and emits ``E_USER_DEPRECATED`` when used. Removal happens
in the next major version at the earliest. Classes marked ``@internal``,
internal services, and event listener identifiers and order may change
without notice.

..  toctree::
    :maxdepth: 1

    ContentTypes
    Records
    MediaAndForms
