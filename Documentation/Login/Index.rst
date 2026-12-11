..  _login:

=====
Login
=====

Frontend users log in, log out and recover their password through the API.
EXT:felogin and TYPO3's frontend user authentication stay in charge: the
login goes through the same authentication, request token, storage folder
and rate limit as the felogin form, and password recovery writes the same
recovery hash, sends felogin's mail and applies the password policy. The API
adds no second authenticator. Registration is not part of the extension.

Setup
=====

#.  Require EXT:felogin (13.4.10 or later on TYPO3 13):
    ``composer require typo3/cms-felogin``.
#.  Add the site sets ``typo3/felogin`` and ``maikschneider/tca-api-headless``
    to the site.
#.  Set :confval:`tca_api_headless.login.enabled <tca-api-headless-login-enabled>`
    to ``true``.
#.  Set felogin's site settings: ``felogin.pid`` (the storage folder of the
    frontend users) and ``felogin.recursive``, and for recovery mails
    ``felogin.emailFrom`` and ``felogin.emailFromName`` (or TYPO3's default
    mail sender) and ``felogin.forgotLinkHashValidTime``.
#.  For password recovery, set
    :confval:`tca_api_headless.login.passwordResetPage <tca-api-headless-login-passwordresetpage>`
    to the frontend page where visitors set a new password.

Same-origin deployment
======================

The session is TYPO3's ``fe_typo_user`` cookie, and the login token is bound
to a nonce cookie (``typo3nonce_…``). The browser has to send both, so the
frontend and the API must share one origin: serve the frontend and proxy
``/_api/`` to TYPO3 on the same host, or serve the frontend on TYPO3's host.
Cross-origin browser sessions are not supported. A server-rendered frontend
forwards the visitor's ``Cookie`` header to TYPO3 and every ``Set-Cookie`` of
the answer back to the visitor.

Session
=======

``GET /_api/headless_session``
    The session: ``authenticated``, the ``user`` (``uid``, ``username`` and
    ``name``) or ``null``, and the ``loginToken`` for the next login (``null``
    while a user is logged in). For more columns of the user, register a TCA
    API :ref:`userinfo resource <tca-api:userinfo>`.

``POST /_api/headless_session``
    The fields of the felogin form, form-encoded
    (``application/x-www-form-urlencoded``, ``415`` otherwise):

    *   Login: ``logintype=login``, ``user``, ``pass`` and the ``loginToken`` as
        ``__RequestToken``, optionally ``permalogin`` if TYPO3's ``permalogin``
        configuration lets visitors choose.
    *   Logout: ``logintype=logout``.

    TYPO3 handles the login or logout before the API runs, as for every
    frontend request, and sets or removes the session cookie. The answer is
    the new session (``200``). A failed login answers ``401`` with the
    session and ``"error": "login_failed"``, the same for an unknown user, a
    wrong password, a user outside the storage folder or a missing or used
    token. A token counts for one login attempt: take the ``loginToken`` of
    the latest answer.

The login token is felogin's request token: it carries the storage folder
of the site, so a login only finds users there, and it only works with the
nonce cookie of the browser that fetched it.

Password recovery
=================

``POST /_api/headless_password_recovery``
    ``{"userIdentifier": "…"}`` with a username or email address. If it
    belongs to a user in the storage folder with a valid email address,
    felogin's recovery mail goes out with a link to the password reset page
    and the parameter ``hash``. The answer is always ``202``
    ``{"status": "accepted"}`` after a random delay, also for unknown users
    and when felogin's rate limit (five mails per address in 15 minutes)
    stops the mail. Without a reset page or mail sender the answer is ``500``
    ``incomplete_configuration`` for every identifier.

``GET /_api/headless_password_reset?hash=…``
    Checks the link: ``200`` with the ``requirements`` of the password policy,
    or ``400`` ``invalid_hash`` for an unknown, used or expired link.

``POST /_api/headless_password_reset``
    ``{"hash": "…", "password": "…"}`` sets the new password (``200``
    ``{"status": "changed"}``), invalidates the link and ends every session of
    the user. A password the password policy rejects answers ``422`` with
    ``violations``; the link stays valid.

Both POST requests must be JSON (``415`` otherwise) and come from the site's
own origin or the origin of ``frontendBase`` (``403``). felogin's events
``SendRecoveryEmailEvent`` and ``PasswordChangeEvent`` and core's
``EnrichPasswordValidationContextDataEvent`` are dispatched as in the
plugin. No answer of the login resources is ever cached
(``Cache-Control: private, no-store``).

Reference UI
============

A minimal client in TypeScript, for a frontend on the same origin:

..  code-block:: typescript

    const api = '/_api';

    export async function session() {
      return (await fetch(`${api}/headless_session`)).json();
    }

    export async function login(user: string, pass: string) {
      const { loginToken } = await session();
      const response = await fetch(`${api}/headless_session`, {
        method: 'POST',
        body: new URLSearchParams({ logintype: 'login', user, pass, __RequestToken: loginToken }),
      });
      return response.json(); // status 401: "error": "login_failed"
    }

    export async function logout() {
      return (await fetch(`${api}/headless_session`, {
        method: 'POST',
        body: new URLSearchParams({ logintype: 'logout' }),
      })).json();
    }

    export async function requestRecovery(userIdentifier: string) {
      await fetch(`${api}/headless_password_recovery`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ userIdentifier }),
      });
    }

    // On the password reset page: hash = new URL(location.href).searchParams.get('hash')
    export async function resetPassword(hash: string, password: string) {
      const response = await fetch(`${api}/headless_password_reset`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ hash, password }),
      });
      return response.json(); // status 422: "violations"
    }

The forms need nothing beyond what the answers carry: show the login form
while ``authenticated`` is false, a generic error on ``login_failed``, the
same confirmation for every recovery request, and the ``requirements`` of
the reset link above the password field. Pages and navigation follow the
session by themselves: they contain what the user's groups may see.

Limits
======

*   No registration and no change of the password of a logged-in user.
*   The recovery mail is plain text: felogin's HTML template formats with
    the ``lib.parseFunc_RTE`` of the site's TypoScript, which the API does
    not load.
*   A login above TYPO3's login rate limit (``loginRateLimit`` per IP, ten
    attempts in 15 minutes by default) gets TYPO3's ``403`` error page (HTML)
    instead of a JSON answer, because TYPO3 stops it before the API runs.
*   felogin's redirect settings, the plugin's events with a Fluid view
    (``LoginConfirmedEvent``, ``LogoutConfirmedEvent``,
    ``ModifyLoginFormViewEvent``) and permalogin's checkbox state are not
    part of the API; core's authentication events
    (``AfterUserLoggedInEvent``, ``LoginAttemptFailedEvent``,
    ``AfterUserLoggedOutEvent``) are.
