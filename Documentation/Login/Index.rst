..  _login:

===============================
Add login and password recovery
===============================

..  code-block:: yaml
    :caption: config/sites/main/settings.yaml

    tca_api_headless.login.enabled: true
    tca_api_headless.login.passwordResetPage: 42
    felogin.pid: '10'
    felogin.recursive: 0
    felogin.emailFrom: 'login@example.org'
    felogin.emailFromName: 'Example website'
    felogin.forgotLinkHashValidTime: 12

Install ``typo3/cms-felogin`` (13.4.10 or later on TYPO3 13). Add site sets
``typo3/felogin`` and ``maikschneider/tca-api-headless``. Replace ``10`` with
your frontend user folder and ``42`` with your frontend password reset page.
You can use TYPO3's default mail sender instead of the felogin sender settings.
The recovery lifetime is in hours.

Keep the browser on one origin
==============================

Proxy ``/_api/`` to TYPO3 on your frontend's host, or serve both there. Browser
sessions require one origin and both ``fe_typo_user`` and ``typo3nonce_…``
cookies. Cross-origin browser sessions are not supported. For server rendering,
forward the visitor's cookies and every response ``Set-Cookie`` unchanged.
See :doc:`../Frontend/Sessions` and :doc:`../Deployment/Index`.

Read, create and end a session
==============================

..  code-block:: typescript

    async function session() {
      return (await fetch('/_api/headless_session')).json();
    }

    async function login(user: string, pass: string) {
      const { loginToken } = await session();
      return fetch('/_api/headless_session', {
        method: 'POST',
        body: new URLSearchParams({
          logintype: 'login', user, pass, __RequestToken: loginToken,
        }),
      });
    }

    async function logout() {
      return fetch('/_api/headless_session', {
        method: 'POST',
        body: new URLSearchParams({ logintype: 'logout' }),
      });
    }

``GET /_api/headless_session`` returns ``authenticated``, ``user`` (``uid``,
``username``, ``name``) or ``null``, and ``loginToken`` (``null`` while logged
in). Use a TCA API userinfo resource for additional user columns.

POST uses ``application/x-www-form-urlencoded``, not JSON. Optionally send
``permalogin`` when TYPO3's configuration lets visitors choose it. Core handles
authentication before the API; the handler reports the resulting session.
Use the latest answer's token for each attempt. It is bound to the browser's
nonce cookie and the site's user storage folders. If
``FE.checkFeUserPid`` is disabled, that storage restriction does not apply.

..  list-table::
    :header-rows: 1
    :widths: 20 40 40

    *   - Status
        - Meaning
        - Your frontend action
    *   - 200
        - Current session after GET, login or logout
        - Show the user or login form.
    *   - 401 / login_failed
        - Unknown user, wrong password, wrong folder, missing or used token
        - Show one generic error; take the new token.
    *   - 400 / invalid_request
        - Missing or invalid ``logintype``
        - Fix the submitted fields.
    *   - 415 / unsupported_media_type
        - Wrong POST encoding
        - Send form-encoded fields.
    *   - 403 / HTML
        - Core's per-IP ``loginRateLimit`` exceeded (default: ten attempts
          in 15 minutes)
        - Show a wait-and-retry notice; do not assume JSON.
    *   - 429 / proxy
        - Proxy rate limit, see :doc:`../Deployment/Index`
        - Show a wait notice; do not retry automatically.

Recover and reset a password
============================

..  code-block:: http

    POST /_api/headless_password_recovery
    Content-Type: application/json

    {"userIdentifier": "reader@example.org"}

..  code-block:: http

    GET /_api/headless_password_reset?hash=<hash-from-email>

..  code-block:: http

    POST /_api/headless_password_reset
    Content-Type: application/json

    {"hash": "<hash-from-email>", "password": "<new-password>"}

The recovery identifier can be a username or email address. The mail links
to your reset page with a ``hash`` query parameter. Read it there and show
GET's password-policy ``requirements`` above your password input.

..  list-table::
    :header-rows: 1
    :widths: 25 35 40

    *   - Status / endpoint
        - Meaning
        - Your frontend action
    *   - 202 / recovery
        - ``status: accepted``, also for unknown users or rate-limited mail
        - Always show the same confirmation.
    *   - 500 / recovery
        - ``incomplete_configuration``: missing reset page or mail sender
        - Ask your integrator to complete setup.
    *   - 200 / reset GET
        - Valid link; returns ``requirements``
        - Show the password form.
    *   - 400 / reset
        - ``invalid_hash``: unknown, used or expired link
        - Offer recovery again.
    *   - 422 / reset POST
        - ``password_rejected`` with ``violations``; link remains valid
        - Show violations and allow correction.
    *   - 200 / reset POST
        - ``status: changed``; link invalidated and all user sessions ended
        - Offer login with the new password.
    *   - 400 / POST
        - ``invalid_json`` or ``invalid_request``
        - Send exactly the documented keys and non-empty strings.
    *   - 403 / POST
        - ``origin_not_allowed``
        - Use the site origin or ``frontendBase`` origin.
    *   - 413 / POST
        - ``request_too_large``
        - Keep JSON within 4096 bytes.
    *   - 415 / POST
        - ``unsupported_media_type``
        - Send application/json.

Identifiers and hashes allow at most 255 characters; passwords allow 1024.
All login-resource answers are ``Cache-Control: private, no-store``. Recovery
answers after a random delay and uses felogin's rate limit (five mails per
address in 15 minutes) and plain-text mail. Its ``SendRecoveryEmailEvent``
and ``PasswordChangeEvent``, and core's
``EnrichPasswordValidationContextDataEvent``, still run.

There is no registration or logged-in password-change endpoint. felogin's
redirect settings, its Fluid-view events (``LoginConfirmedEvent``,
``LogoutConfirmedEvent``, ``ModifyLoginFormViewEvent``) and the permalogin
checkbox state do not apply. Core's authentication events
(``AfterUserLoggedInEvent``, ``LoginAttemptFailedEvent``,
``AfterUserLoggedOutEvent``) still run. See :doc:`../KnownProblems/Index`.
