# Registration with Cloudflare Turnstile

Scope: replace the readable CAPTCHA with Managed Turnstile before signup email OTP issuance. Existing OTP lifetime (10 minutes), resend cooldown (60 seconds), per-email/IP/session throttles, five failed OTP attempts, consent checks, duplicate-account protection and survey redirect remain in place. No database schema change.

## Configuration

Production backend environment:

```dotenv
TURNSTILE_SITE_KEY=0x4AAAAAAGczAzmBZAG-Gqli
TURNSTILE_SECRET_KEY=<set privately on the server>
TURNSTILE_HOSTNAMES=skinsyntaxvn.app,www.skinsyntaxvn.app
TURNSTILE_TEST_MODE=0
```

Cloudflare widget: `SkinSyntax - Đăng ký`, Managed, hostname `skinsyntaxvn.app`, no pre-clearance. Secret values must never enter source, browser code, test artifacts or Git. Restart/recreate the PHP service after changing environment variables. Missing configuration rejects OTP requests; the readable CAPTCHA is not a fallback.

Local Chrome testing uses a separate Managed widget, `SkinSyntax - Local`, allowing only `localhost` and `127.0.0.1`, with pre-clearance disabled. Its keys and hostnames are stored in the Git-ignored `.env.turnstile.local`, loaded only by the standalone local Compose PHP service. `TURNSTILE_TEST_MODE` defaults to `0`, so the real widget does not display Cloudflare's testing warning.

For automated tests only, explicitly enable `TURNSTILE_TEST_MODE=1` with a loopback `APP_URL`. The isolated test Compose file does this and uses Cloudflare's public dummy key pair. Production APP_URL cannot enable test mode and the request Host header never selects the mode. Dummy keys do not provide bot protection.

## Flow and contracts

- Render the widget only when the register panel becomes visible; load Cloudflare's script once the panel is used.
- POST `gui_otp_dang_ky` accepts `email`, session CSRF `signup_token`, and `cf-turnstile-response` as JSON or form data. It verifies the token server-side and checks hostname/action before querying accounts and sending mail. A successful OTP state includes a server-only `turnstile_verified` marker.
- POST `xulydangky` requires CSRF and an unexpired OTP bound to the current session/email with this marker. It does not redeem the already-used Turnstile token again. Successful registration consumes the OTP and form token.
- Old GET `gui_captcha_dang_ky` returns 410 with a reload message; it no longer exposes an answer.
- Verification errors use `field: captcha`; stale session errors use an empty field. Statuses: 403 stale CSRF, 422 invalid input/verification, 429 throttled, 503 verifier unavailable. Failures retain user input. Never log verification tokens or secrets.

## Verification

```powershell
php backend/tests/unit/SignupTurnstileTest.php
php backend/tests/unit/AuthThrottleTest.php
docker compose -f e2e/fixtures/signup-turnstile.compose.yml up -d --wait
node e2e/signup-turnstile.playwright.cjs
docker compose -f e2e/fixtures/signup-turnstile.compose.yml down
```

The disposable stack loads no project .env, uses its own ephemeral MongoDB and captures mail in `/tmp/skinsyntax-mail`. The browser test uses Cloudflare's official dummy widget and actual Siteverify calls; Internet access is required. Artifacts are stored under `output/playwright/signup-turnstile`. No production mail or user accounts are used.

Graph inspection before edits: indexed commit f81acd7; signup methods and layout were LOW with unresolved dynamic route boundaries. Targeted inspection confirmed three public route entry points and a single signup partial/script. JavaScript file-level UNKNOWN was resolved by checking the header script include, DOM selectors and event handlers. No push or deployment is included.

## Verified on 2026-12-02

- `SignupTurnstileTest.php`: 37 checks passed, including hostname/action validation, malformed input, verifier outage, and test-mode guards.
- `AuthThrottleTest.php`: 24 passed; `AuthVietnameseCopyTest.php`: 13 passed.
- `SocialOAuthTest.php`: passed with `OPENSSL_CONF=D:/xampp/php/extras/ssl/openssl.cnf` (XAMPP otherwise cannot generate its fixture key).
- PHP syntax checks and scoped `git diff --check`: passed. JavaScript syntax check: passed.
- `node e2e/signup-turnstile.playwright.cjs`: passed against the disposable MongoDB/mail stack with actual Cloudflare dummy-key Siteverify calls. Verified CSRF and malformed proof rejection, OTP issuance, 60-second cooldown, wrong/expired OTP, email change, resend, successful registration/survey redirect and rejected replay.
- Chrome verified real widget layout at 1440px, 390px and 320px, failed/stalled script recovery, and switching from login to registration before widget loading. Screenshots: `output/playwright/signup-turnstile/`.
- The existing standalone local Compose PHP service was recreated with `TURNSTILE_TEST_MODE=1`, `APP_URL=http://localhost:8080`. This setting is specific to `docker-compose.local.yml`.

Production activation remains separate: configure the real Secret key and production environment, then validate real-key hostname/action behavior. Production keys, real email delivery and production registration were not exercised. Existing unrelated work was preserved; no database schema, CI/CD configuration or production deployment was changed.

## Local real-key activation, 2026-12-02

Created the separate `SkinSyntax - Local` Managed widget for `localhost` and `127.0.0.1`, with pre-clearance off. The new private credentials were handed directly to the Git-ignored `.env.turnstile.local`; the temporary handoff file was deleted and Windows ACL inheritance was removed so only the current Windows account has file access. Source files and logs contain no Secret key.

The local PHP Compose service now loads that optional environment file and defaults `TURNSTILE_TEST_MODE` to `0`. It was recreated and checked for mode `0` and hostnames `localhost,127.0.0.1`. The form rendered the real local site key, no testing notice and a completed challenge. A token from that real browser widget was passed privately to the existing backend verifier: `configured=true`, `testing=false`, `ok=true`, `status=200`. This check exercised real hostname/action validation without database access or sending email. The browser was then refreshed to obtain a fresh token.

The 37 verifier unit checks and scoped whitespace validation passed again. Graph impact for the Compose file was attempted but the npm runner was unavailable due to restricted registry/cache access; no PHP or JavaScript implementation changed in this activation. The production widget and production service were left as configured previously.
