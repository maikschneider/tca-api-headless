..  _frontend-sessions:

====================================
Forward sessions and protect answers
====================================

..  code-block:: typescript

    function requestOptions(languageBase: string, visitor: {
      session?: string;
      backendSession?: string;
    }, preview: boolean) {
      const usePreview = preview && visitor.backendSession !== undefined;
      const cookies = [
        visitor.session !== undefined ? `fe_typo_user=${visitor.session}` : null,
        usePreview ? `be_typo_user=${visitor.backendSession}` : null,
      ].filter((cookie) => cookie !== null);
      return {
        baseUrl: languageBase,
        headers: {
          ...(cookies.length ? { Cookie: cookies.join('; ') } : {}),
          ...(usePreview ? { 'X-TCA-API-Preview': '1' } : {}),
        },
        fetch: fetchWithRetries,
      };
    }

Build these options for each server-side request to your configured TYPO3
origin, never to an arbitrary URL. Share the API client, not its visitor
headers. The example uses TYPO3's default cookie names; use your installation's
names if you changed them.

Forward ``fe_typo_user`` when the visitor has a session. Forward
``be_typo_user`` only for an editor preview, together with
``X-TCA-API-Preview: 1``. On preview ``403``, request the live page without
the preview header. See :doc:`../Preview/Index` for cookie domains and access.

In the browser, use ``/_api/`` on the frontend's origin so the browser sends
cookies itself. Login, logout and password recovery belong to TYPO3; see
:doc:`../Login/Index`. A different browser origin supports public reads, not
session features; see :doc:`../Deployment/Index` for the reverse proxy.

Keep private pages out of shared caches
========================================

..  list-table:: Headers on your frontend's own HTTP response
    :header-rows: 1

    *   -   Response
        -   Headers and storage
    *   -   Rendered with a session or preview
        -   ``Cache-Control: private, no-store``. Never prerender it or store
            it in a shared response cache.
    *   -   Anonymous public page
        -   A short public lifetime, for example ``public, max-age=60``, and
            ``Vary: Cookie``. Bypass shared caches for session requests.
    *   -   Failure
        -   ``Cache-Control: no-store``.

The API marks every response to a logged-in frontend user and every preview
``private, no-store``. Preserve that boundary on HTML, redirects and error
pages too. An in-memory frontend cache must isolate sessions or store
anonymous answers only; the same URL can answer different content to
different visitors. Never share bootstrap/navigation data fetched with a
visitor's session.

Retry reads, not effects
=========================

..  code-block:: typescript

    async function fetchWithRetries(request: Request): Promise<Response> {
      for (let attempt = 1; ; attempt++) {
        const last = attempt === 3 || request.method !== 'GET';
        try {
          const response = await fetch(request.clone());
          if (last || ![502, 503, 504].includes(response.status)) return response;
          await response.body?.cancel();
        } catch (error) {
          if (last) throw error;
        }
        await new Promise((resolve) => setTimeout(resolve, 100 * attempt));
      }
    }

This wrapper makes at most three GET attempts after a network failure or
``502``, ``503`` or ``504``. Other answers are final. After exhausted reads,
your server returns ``503``, ``Retry-After`` and ``no-store``, not a broken
page with ``200``.

Never automatically repeat login or password recovery; they are rate
limited. Retry form requests only through :doc:`../Forms/Protocol`, with
the same ``requestId`` and body, including uploaded bytes. Resume after a
lost answer; do not begin a new interaction or invent a new request id to
resend values. Stored answers prevent repeating completed work within the
protocol, but do not provide an exactly-once guarantee for external effects.
