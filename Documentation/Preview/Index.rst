..  _preview:

===========================
Preview unpublished content
===========================

..  code-block:: http

    GET /_api/headless_pages/42
    X-TCA-API-Preview: 1
    Cookie: be_typo_user=<backend-session>

Send the preview header with the administrator's backend session. Without
the header you get live content, even with a backend cookie. Preview answers
are never cached and carry ``Cache-Control: private, no-store``.

What you can preview
====================

``headless_pages`` previews pages, path lookup, breadcrumbs and content
regions. ``headless_navigation`` previews the tree. You see hidden and
scheduled records, including inherited page restrictions, and new or changed
records in the backend user's current workspace. Frontend user-group
restrictions still apply: send a frontend login for protected content.

Page lookup results, pages, navigation entries and content elements include
``previewState``. Live answers never include it.

..  code-block:: json

    {
        "previewState": {
            "hidden": true,
            "starttime": null,
            "endtime": null,
            "versionState": "changed"
        }
    }

``starttime`` and ``endtime`` are date-time strings or ``null``.
``versionState`` is ``live``, ``new``, ``changed`` or ``moved``. Use these
fields for editor notices, not for your own access decisions.
``headless_forms`` supports page-by-page, non-submittable previews with
default values. See :doc:`../Forms/Index`.

Allow the backend cookie to reach your frontend
===============================================

#.  Proxy TYPO3 through your frontend host, or configure
    ``TYPO3_CONF_VARS.BE.cookieDomain`` for a shared domain such as
    ``.example.org`` covering ``cms.example.org`` and ``www.example.org``.
    The backend cookie defaults to ``SameSite=Strict``; both hosts must
    belong to the same site.
#.  In your frontend server's preview mode, forward ``be_typo_user`` and add
    ``X-TCA-API-Preview: 1``. Never share that cookie with other visitors.
#.  Fall back to a live request on ``403``. These resources have no storage-pid
    scope, so TCA API permits only administrators to preview them. A backend
    session alone does not grant access.
#.  Mark your own preview HTML and data responses private and non-cacheable.
    See :doc:`../Frontend/Sessions`.

For the backend :guilabel:`View` button and ``frontendBase``, see
:doc:`../Configuration/FrontendHost`. Simulated time or user groups
(``ADMCMD_simTime``, ``ADMCMD_simUser``) and unauthenticated workspace links
(``ADMCMD_prev``) are not supported. See :doc:`../KnownProblems/Index`.
