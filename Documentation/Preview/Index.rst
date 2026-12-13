..  _preview:

==============
Editor preview
==============

Editors preview pages in the headless frontend as TYPO3's frontend preview
shows them: hidden and scheduled pages and content elements, and the versions
of their workspace. The page resources answer TCA API's
`preview requests <https://github.com/maikschneider/tca-api/blob/main/Documentation/Configuration/Preview.rst>`__.

Requests
========

A request previews when it sends the header ``X-TCA-API-Preview: 1`` with the
backend session cookie of the editor:

..  code-block:: bash

    curl -H 'X-TCA-API-Preview: 1' -H 'Cookie: be_typo_user=…' \
        https://example.org/_api/headless_pages/42

Without the header, the response is the live one, also for a request with a
backend session. With the header but without a backend user who may preview,
the response is ``403``.

Both page resources preview: ``headless_pages`` (the page, its path lookup,
breadcrumbs and content regions) and ``headless_navigation`` (the page tree).
Forms (``headless_forms``) preview page by page without submission, like in
the form editor, see :ref:`forms-preview`. A page preview contains:

*   Hidden and scheduled pages, also below a hidden or scheduled page that
    extends to subpages, in the path lookup, breadcrumbs and navigation.
*   Hidden and scheduled content elements in the regions of ``headless_pages``,
    fallback types included.
*   In a workspace, the versions of the editor's current workspace: changed
    and new pages and content elements.
*   ``previewState`` on the page (also the one the path lookup finds), on
    every navigation entry and on every content element (schema
    ``PreviewState``): ``hidden``, ``starttime``, ``endtime`` and
    ``versionState`` (``live``, ``new``, ``changed`` or ``moved``). Live
    responses never carry it.

Frontend user groups still apply, as in TYPO3's preview. Preview responses
are never cached and carry ``Cache-Control: private, no-store``.

Who may preview
===============

TCA API decides: the backend user must be allowed to read the records in the
backend. The page resources read the whole ``pages`` table, so TCA API lets
only administrators preview them; other backend users get ``403``.

Frontend setup
==============

#.  The frontend server forwards the visitor's ``be_typo_user`` cookie to
    TYPO3 and sends ``X-TCA-API-Preview: 1`` only in preview mode, e.g. when
    the visitor has a backend session. It falls back to the live request on
    ``403``.
#.  The browser must send ``be_typo_user`` to the frontend. Give TYPO3 and
    the frontend a common cookie domain with
    ``$GLOBALS['TYPO3_CONF_VARS']['BE']['cookieDomain']`` (e.g.
    ``.example.org`` for ``cms.example.org`` and ``www.example.org``), or serve
    TYPO3 through a proxy on the frontend's host. The backend cookie is
    ``SameSite=Strict`` by default, so both hosts must belong to the same site.
#.  The frontend must not cache preview responses either.

Backend "View"
==============

With :confval:`tca_api_headless.frontendBase <tca-api-headless-frontendbase>`
set, the :guilabel:`View` button of the page and list modules opens the page on
the frontend base. Query parameters of TYPO3's preview link, such as
``ADMCMD_simTime`` for a scheduled page, are kept. In a workspace,
:guilabel:`View` opens the page on the frontend base as well, instead of the
workspace preview module of EXT:workspaces, whose frames show the TYPO3
frontend; the frontend previews the editor's workspace through the backend
session. Sites without a frontend base keep TYPO3's links.

Limitations
===========

*   ``ADMCMD_simTime`` and ``ADMCMD_simUser`` are not evaluated: a preview
    shows scheduled records whatever the time, and pages for frontend user
    groups need a frontend login.
*   Workspace preview links for visitors without a backend login
    (``ADMCMD_prev``) are not supported.
