# AgriAssist Complete System Audit

**Audit date:** 2026-11-28  
**Scope:** Repository source, checked-in schemas, configuration templates, documentation, and existing CLI tests. No application/database files were changed and no database migrations or email sends were attempted.

**Status meanings:** `FULLY IMPLEMENTED` means source and available test evidence support the requirement; `PARTIALLY IMPLEMENTED` means an incomplete or mismatched implementation exists; `NOT IMPLEMENTED` means the requirement is absent; `NOT WORKING` means available evidence shows a failure; `NOT TESTABLE` means live behavior could not be safely established in this audit.

## 1. Project Structure

| No. | Requirement | Status | Evidence / File | Problem Found | Recommended Action |
|---:|---|---|---|---|---|
| 1 | Secure portal PHP source, public router/API, schema, docs and tests are present | FULLY IMPLEMENTED | `secure_portal/src/{auth,bootstrap,core}.php`; `secure_portal/public/{index,api}.php`; `secure_portal/database/schema.sql`; `secure_portal/tests/` | All expected areas exist; `vendor/` is absent (no third-party PHP mail library is used). | Keep deployment/setup documentation aligned with runtime. |
| 2 | One unambiguous application entry point and frontend route | PARTIALLY IMPLEMENTED | Root `public/*.html`, `public/assets/js/app.js`, `secure_portal/public/index.php`; `README.md` | The static dashboard frontend and separate PHP portal coexist; static pages call the portal API and link auth to the portal. This is intentional per docs but increases route/deployment configuration sensitivity. | Document and smoke-test the canonical Apache document root and entry URLs. |
| 3 | Repository includes and imports resolve | PARTIALLY IMPLEMENTED | PHP `require_once` paths in `secure_portal/src/auth.php`, `secure_portal/public/{index,api}.php`; docs links | PHP files passed syntax lint; a live MySQL/API integration check could not complete. `secure_portal/vendor/` does not exist. | Verify includes and all API routes under the configured XAMPP Apache instance after DB setup. |
| 4 | Backup and duplicate code management | PARTIALLY IMPLEMENTED | `backup_5_attempts_20261127_230958/`; `secure_portal/backup_lockout_*` | Multiple dated full-file backup copies of auth/router exist beside active code; they can mislead maintainers but are not loaded by the active router. | Keep backups outside the deployable tree and label/archive them clearly. |
| 5 | Configuration protected and service fails closed | PARTIALLY IMPLEMENTED | `secure_portal/src/bootstrap.php`; `.htaccess`; `secure_portal/config.example.php`; `secure_portal/docs/CONFIGURATION.md` | Runtime refuses missing/invalid external configuration. The live database probe returned only the generic service error; database usability is not established. Apache-level protection depends on the active server honoring `.htaccess`. | Verify Apache overrides and externally configured DB access in the actual deployment; never point runtime at example placeholders. |

## 2. Authentication

| No. | Requirement | Status | Evidence / File | Problem Found | Recommended Action |
|---:|---|---|---|---|---|
| 6 | Registration and required identity/profile fields | PARTIALLY IMPLEMENTED | `secure_portal/public/index.php` registration handler; `secure_portal/src/auth.php:141`; `secure_portal/database/schema.sql:5` | Server validates required personal, location, farm and privacy-consent fields. End-to-end persistence and email verification could not be confirmed against the configured database. | Verify registration in a disposable database with test-only mail. |
| 7 | Username length 6–20 | PARTIALLY IMPLEMENTED | `secure_portal/src/core.php:7-8`; `secure_portal/src/auth.php:206-210`; `secure_portal/tests/validation_test.php` | Runtime allows 6–20, but schema column is `VARCHAR(18)` and validation test expects 6–18. Usernames 19–20 pass validation but exceed the schema limit. | Align runtime, schema and tests before accepting usernames longer than 18. |
| 8 | Password length 8–64 and strength | PARTIALLY IMPLEMENTED | `secure_portal/src/core.php:9-10`; `secure_portal/src/auth.php:212-220` | Runtime length is 8–64 with a three-of-four character-class rule. The provided test expects minimum 11; password reset checks length only and skips registration strength checks. | Confirm approved password policy and apply the same policy to reset/change. |
| 9 | Password hashing and verification | FULLY IMPLEMENTED | `secure_portal/public/index.php` registration/login; `secure_portal/src/auth.php:37-42, 684-720` | Uses `password_hash` / `password_verify`; no plaintext password persistence found in active PHP paths. | Retain and periodically rehash when PHP supports stronger defaults. |
| 10 | Duplicate username/email prevention | PARTIALLY IMPLEMENTED | `secure_portal/database/schema.sql:38-39`; registration handler in `secure_portal/public/index.php` | Unique indexes are the final concurrency-safe protection. Runtime writes were not confirmed because DB probe failed; username collation/case behavior depends on MySQL collation. | Confirm duplicate behavior against the installed schema and intended case policy. |
| 11 | Login by email or username and password verification | PARTIALLY IMPLEMENTED | `secure_portal/public/index.php:188-249` | Prepared lookup chooses email for a valid email-form identity, otherwise username; password verification precedes OTP. Database-backed flow was not testable. | Exercise both identifiers with disposable accounts after restoring DB connectivity. |
| 12 | Registration email verification and login OTP gate | PARTIALLY IMPLEMENTED | `secure_portal/public/index.php:227-248, 257-302`; `secure_portal/src/auth.php:484-616` | Source requires registration verification and login OTP before authenticated session creation. SMTP/database integration was not verified. | Perform one end-to-end test with a controlled inbox and test account. |
| 13 | Forgot password and password reset | PARTIALLY IMPLEMENTED | `secure_portal/public/index.php:340-493`; `secure_portal/src/auth.php:8-53, 684-720` | Recovery requires security-answer verification and reset OTP. Recovery helper tests passed, but database and email steps did not run. | Verify complete recovery lifecycle with disposable account and test inbox. |
| 14 | Password history | PARTIALLY IMPLEMENTED | `secure_portal/src/auth.php:684-720`; `secure_portal/database/schema.sql:52-59` | Code checks and retains the most recent three hashes. DB operations were not exercised; recovery and authenticated change do not enforce the registration complexity rule. | Verify history writes/retention and unify password policy. |
| 15 | Security questions | PARTIALLY IMPLEMENTED | `secure_portal/src/core.php:21-30`; `secure_portal/src/auth.php:235-251`; `secure_portal/database/schema.sql:42-50` | Answers are normalized and hashed and recovery checks selected questions. The test expects a different approved question set from runtime; live account behavior unverified. | Reconcile approved question list and tests; review security questions as a recovery factor. |
| 16 | Session hardening, timeout and regeneration | PARTIALLY IMPLEMENTED | `secure_portal/src/bootstrap.php`; `secure_portal/public/index.php:282-302,495-504` | HttpOnly, SameSite Strict, cookie-only/strict mode, HTTPS-dependent Secure, idle timeout and login/logout ID regeneration are present. Timeout is 15 minutes, while tests/docs expect 6 minutes. Live cookie behavior was not exercised. | Confirm the approved timeout and test cookies through HTTPS in Apache. |
| 17 | Logout and role-based access control | PARTIALLY IMPLEMENTED | `secure_portal/public/index.php:495-504`; `secure_portal/public/api.php:44-61,267+` | POST logout requires CSRF; admin API checks role. Direct PHP portal security/admin page also checks role in router. No live authorization test was possible. | Test user/admin/anonymous access matrix against disposable accounts. |

## 3. Five-Attempt Lockout

| No. | Requirement | Status | Evidence / File | Problem Found | Recommended Action |
|---:|---|---|---|---|---|
| 18 | Attempts 1–4 do not lock; attempt 5 locks 60 seconds | PARTIALLY IMPLEMENTED | `secure_portal/src/core.php:12-14,52-56`; `secure_portal/src/auth.php:633-681`; `secure_portal/public/index.php:206-225` | Counter is incremented on incorrect password and `lockout_seconds()` returns 60 only at exactly 5. Runtime path uses this helper. This is source evidence, not database flow verification. | Retain an isolated integration test for attempts 1–5 and lock timestamp. |
| 19 | Lockout state and failed-attempt persistence | PARTIALLY IMPLEMENTED | `secure_portal/database/schema.sql:32-33`; `secure_portal/src/auth.php:633-681` | Counter and lock timestamp are stored on `users`; audit events go to `security_activity_log`. There is **no `login_attempts` table** and no separate per-attempt row table despite the requested audit checklist. | Decide whether user-row counters plus activity events satisfy the requirement; otherwise document/add a migration only after approval. |
| 20 | Attempt 6 after expiration and subsequent lockout cycle | NOT WORKING | `secure_portal/src/auth.php:633-656`; `secure_portal/public/index.php:206-225` | Expired `locked_until` is not cleared and `failed_attempts` is not reset on the next attempt. Attempt 6 increments 5→6 and does not relock because helper uses exact equality. Attempts 7+ also do not relock until successful OTP login resets the count. | Reset or rebase the counter when an expired lock is observed, then verify the full 1–6 sequence using a test account. |
| 21 | Successful authentication resets counter | PARTIALLY IMPLEMENTED | `secure_portal/public/index.php:282-298` | Counter resets only after valid login OTP, not merely after correct password / OTP issue. This is defensible for a complete login but DB behavior not verified. | Keep semantics explicit and test successful end-to-end login reset. |
| 22 | Lockout policy agreement across code/tests/docs | NOT WORKING | `secure_portal/tests/validation_test.php:18-23`; `secure_portal/src/core.php:12-14,52-56`; `secure_portal/docs/SECURITY_IMPLEMENTATION.md` | Runtime is 5 failures / 60 seconds; the validation test and security documentation describe 3/6/9 escalating lockouts and other seeded values. Test run confirms those assertions fail. | Update either the runtime or stale tests/docs to the approved policy in one reviewed change. |

## 4. CAPTCHA

| No. | Requirement | Status | Evidence / File | Problem Found | Recommended Action |
|---:|---|---|---|---|---|
| 23 | CAPTCHA token/code generation and PNG rendering | PARTIALLY IMPLEMENTED | `secure_portal/src/auth.php:258-350`; `secure_portal/public/index.php:20-55` | Six-character session challenge and PNG via PHP GD; GD/font availability depends on local PHP install. Tests exercise verification helpers, not actual HTTP image rendering. | Verify PNG endpoint on deployed PHP/GD. |
| 24 | Answer validation, case handling, expiry and one-time use | FULLY IMPLEMENTED | `secure_portal/src/auth.php:352-362`; `secure_portal/tests/captcha_test.php` | Comparison is case-insensitive, expiry is 300 seconds, and challenge is removed before checking. CAPTCHA test: 6 checks, 0 failures. | Keep the test; add endpoint-level refresh/render smoke test when configured. |
| 25 | Refresh and session/token handling | PARTIALLY IMPLEMENTED | `secure_portal/public/index.php:20-55`; `secure_portal/src/auth.php:258-273`; `public/assets/js/app.js` | Refresh route is POST + CSRF; token is tied to PHP session. Browser/API interaction was not exercised. | Verify refresh in browser under the configured Apache base path. |
| 26 | CAPTCHA gates registration, login and recovery | PARTIALLY IMPLEMENTED | `secure_portal/public/index.php:65-85,188-197,340-352` | Source calls verification before each protected flow; DB/user flow remains untested. | Run negative and positive CAPTCHA HTTP tests with isolated sessions. |
| 27 | CAPTCHA failures logged separately from password failures | FULLY IMPLEMENTED | `secure_portal/public/index.php:81-84,194-196,350-352`; `secure_portal/src/bootstrap.php:audit_event` | CAPTCHA failures emit `CAPTCHA_FAILED` events; they do not call `record_auth_failure`. Runtime DB logging not verified. | Retain distinct event types and verify persisted records in test DB. |

## 5. Security

| No. | Requirement | Status | Evidence / File | Problem Found | Recommended Action |
|---:|---|---|---|---|---|
| 28 | SQL injection prevention | PARTIALLY IMPLEMENTED | `secure_portal/src/bootstrap.php:73-91`; `secure_portal/public/{index,api}.php`; `secure_portal/src/auth.php` | PDO native prepares enabled; variable SQL identifiers are selected from fixed allowlists. No DB-backed request tests. | Maintain prepared statements and test endpoint parameter handling. |
| 29 | XSS output handling | PARTIALLY IMPLEMENTED | `secure_portal/src/bootstrap.php:94-97`; `public/assets/js/app.js:36-39,82-89` | Server uses HTML escaping; frontend has `esc()` and `textContent` in common paths. Dynamic templates still require review for every interpolated value. | Add focused stored/reflected XSS regression cases for community/admin content. |
| 30 | CSRF protection | PARTIALLY IMPLEMENTED | `secure_portal/src/bootstrap.php:105-122`; `secure_portal/public/api.php:35-42` | Session token checked on portal POSTs and API mutations, including CAPTCHA refresh. No integration tests. | Verify all state-changing routes reject missing/invalid tokens. |
| 31 | Secure cookies, session fixation and timeout | PARTIALLY IMPLEMENTED | `secure_portal/src/bootstrap.php:34-71`; login/logout handlers | Secure cookie only when HTTPS is detected; strict/HttpOnly/SameSite and session regeneration are configured. Timeout differs from existing tests/docs. | Test with HTTPS and settle timeout policy. |
| 32 | File upload validation and access controls | PARTIALLY IMPLEMENTED | `secure_portal/public/api.php:79-115,590+`; `secure_portal/public/uploads/.htaccess` | Checks upload status, 5 MB cap, MIME via finfo, image dimensions/pixel cap, random names; media route checks DB ownership. Runtime filesystem/webserver behavior not tested. | Validate `.htaccess` deny behavior and upload handling with inert test images. |
| 33 | Directory protection | PARTIALLY IMPLEMENTED | root/portal/source/database/tests `.htaccess` files | Denials depend on Apache `AllowOverride`; source and database directories have deny rules. No deployment server configuration test was run. | Confirm actual Apache config and direct-request denial. |
| 34 | Error handling and secret management | PARTIALLY IMPLEMENTED | `secure_portal/src/bootstrap.php:5-32,73-91`; `secure_portal/docs/CONFIGURATION.md` | Generic user errors and temp-dir logging; external config design keeps secrets outside web root. Live DB probe returns generic service error, so configured backend is currently not demonstrably operational. | Diagnose using local admin logs/config without displaying secret values; establish DB connectivity. |
| 35 | Security event logging | PARTIALLY IMPLEMENTED | `secure_portal/src/bootstrap.php:123-145`; `secure_portal/database/schema.sql:74-87,121+` | Prepared append-only event inserts and DB triggers are defined. Database writes were not verified. | Confirm triggers and event persistence on test schema. |
| 36 | IP rate limiting / IP blocks | PARTIALLY IMPLEMENTED | `secure_portal/src/core.php:15-17`; `secure_portal/src/auth.php:617-681`; `secure_portal/database/schema.sql:89-93` | Source implements event-window counting and blocks. Threshold is 10 in runtime while tests/docs expect 15; live persistence unavailable. | Choose approved threshold and test boundaries with isolated IP/test DB. |
| 37 | Secure HTTP headers | PARTIALLY IMPLEMENTED | `secure_portal/src/bootstrap.php:34-43`; `public/.htaccess` | PHP sends CSP, frame/content/referrer and no-store headers; frontend also sets headers through Apache rules. Observed HTTP response headers were not captured. | Confirm headers on actual Apache responses and review CSP against deployed assets. |
| 38 | Sensitive data encryption at rest | PARTIALLY IMPLEMENTED | `secure_portal/src/auth.php:65-105`; users schema | ID number encryption uses AES-256-GCM and keyed digest for lookup; correct external key/config and DB operation were not validated. | Verify key presence/permissions and test round-trip using non-real data. |

## 6. Email and OTP

| No. | Requirement | Status | Evidence / File | Problem Found | Recommended Action |
|---:|---|---|---|---|---|
| 39 | Email transport/library identification | FULLY IMPLEMENTED | `secure_portal/src/auth.php:364-482` | No PHPMailer/vendor dependency; custom SMTP socket client is implemented. | Keep transport documented and assess maintenance/security needs. |
| 40 | SMTP TLS/authentication/sender validation | PARTIALLY IMPLEMENTED | `secure_portal/src/auth.php:364-480`; `secure_portal/config.example.php` | Supports STARTTLS or implicit SSL, peer verification, AUTH LOGIN and sender validation. Actual host/port/auth/inbox acceptance is unverified. | Test one email to a controlled inbox; do not use real-user addresses. |
| 41 | OTP expiry, resend cooldown, attempt cap and one-time use | PARTIALLY IMPLEMENTED | `secure_portal/src/auth.php:484-616`; `secure_portal/database/schema.sql:61-72` | Source encodes 4-minute expiration, 60-second cooldown, three attempts and `used_at`; tests do not exercise DB transaction behavior. | Verify with isolated DB and controlled test account. |
| 42 | Registration/login/recovery/security-alert email delivery | NOT TESTABLE | `secure_portal/public/index.php`; `secure_portal/src/auth.php`; docs | Source calls email for registration/login/reset and alerts, but no successful message receipt was evidenced. | Receive a single controlled test email per flow before claiming delivery. |
| 43 | Email failure handling/logging | PARTIALLY IMPLEMENTED | `secure_portal/src/auth.php:364-482`; `secure_portal/public/index.php` | SMTP stage failures are logged without credentials; callers return generic delivery errors and audit status. Persistence of audit events unavailable. | Verify failure and success events in test environment. |

## 7. Database

| No. | Requirement | Status | Evidence / File | Problem Found | Recommended Action |
|---:|---|---|---|---|---|
| 44 | Active MySQL schema matches PHP auth/security queries | PARTIALLY IMPLEMENTED | `secure_portal/database/schema.sql`; `secure_portal/src/{auth,bootstrap}.php`; `secure_portal/public/index.php` | Core tables `users`, `security_answers`, `password_history`, `user_otps`, `security_activity_log`, `ip_blocks`, `security_flags`, `pests` are defined and mostly match source. Live DB probe failed with generic service response; no live inventory/read/write evidence. | Restore DB connectivity and compare `information_schema` with all runtime SQL before deployment. |
| 45 | `login_attempts` persistence table | NOT IMPLEMENTED | `secure_portal/database/schema.sql`; `secure_portal/src/auth.php:633-681` | No `login_attempts` table exists; failed counts live on users, detailed failures are activity events. | Confirm whether requested table is mandatory; if so design a migration separately. |
| 46 | `identifications`, `community_posts`, `tips`, `alerts`, pest detail schema | PARTIALLY IMPLEMENTED | `database/mysql_app_features.sql`; `secure_portal/public/api.php` | Feature schema is separate and documented to be imported after portal schema. API depends on it; portal schema alone cannot satisfy those queries. | Import only after backup/approval and confirm feature schema exists in active DB. |
| 47 | Schema naming and migration consistency | PARTIALLY IMPLEMENTED | `secure_portal/database/schema.sql`; `database/mysql_app_features.sql`; `database/database.sql`; `database/migrations/*`; `backend/database.sql` | Several legacy PostgreSQL/database definitions coexist with the active MySQL pair. `backend/database.sql` and older migrations are not the canonical PHP schema and may be dialect/schema-incompatible. | Mark canonical active schema prominently and keep legacy migration artifacts clearly segregated. |
| 48 | Foreign keys, uniqueness and indexes | PARTIALLY IMPLEMENTED | `secure_portal/database/schema.sql`; `database/mysql_app_features.sql` | InnoDB FKs/indexes/unique keys are declared. Constraint enforcement, collation effects and existing installed definitions were not verified. | Inspect live metadata and run integrity checks on a backup/test DB. |
| 49 | `security_answers`, `user_security_answers`, `user_otps`/`auth_otps`, password history naming | PARTIALLY IMPLEMENTED | `secure_portal/database/schema.sql`; PHP queries | Active code uses `security_answers`, `user_otps`, `password_history`; alternate names in requested checklist/legacy schemas are not used by the PHP portal. | Treat active names as canonical in documentation and verify installed schema. |
| 50 | Database connection and application read/write behavior | NOT WORKING | `secure_portal/src/bootstrap.php:73-91`; read-only CLI DB probe | The safe CLI probe through `db()` returned the generic failure response. No DB metadata or application read/write tests completed. Configuration/credentials were not displayed. | Diagnose external config, database existence, account grants and server reachability; then retest read-only and with disposable records. |

## 8. AgriAssist Features

| No. | Requirement | Status | Evidence / File | Problem Found | Recommended Action |
|---:|---|---|---|---|---|
| 51 | User dashboard, profile and history | PARTIALLY IMPLEMENTED | `public/assets/js/app.js`; `secure_portal/public/api.php` | Frontend requests dashboard/profile/history and API contains corresponding queries. DB failure prevents confirmation of actual rendered data. Profile photo and notification preference controls are explicitly unavailable in UI. | Verify live API-backed pages; mark unavailable UI controls honestly or complete them later. |
| 52 | Admin dashboard/user management | PARTIALLY IMPLEMENTED | `public/admin/index.html`; `secure_portal/public/api.php` admin actions | Admin routes are role-checked and include user/identification views plus tip/alert creation. No live admin role/API test; full user management operations are limited. | Test admin and non-admin authorization and document supported management scope. |
| 53 | Pest library and tips | PARTIALLY IMPLEMENTED | `secure_portal/public/api.php`; `database/mysql_app_features.sql`; frontend app.js | API and UI exist; feature tables/content are separate from base schema and DB not available. | Verify feature schema and UI/API round trip in test DB. |
| 54 | Community posts and attachments | PARTIALLY IMPLEMENTED | `secure_portal/public/api.php`; `database/mysql_app_features.sql`; frontend app.js | Create/list flows and upload validation exist; database and browser upload flow not exercised. | Verify with test user and inert image. |
| 55 | Pest alerts | PARTIALLY IMPLEMENTED | `secure_portal/public/api.php`; `database/mysql_app_features.sql`; frontend app.js | API reads active alerts and admin can create; email notifications are not confirmed. | Distinguish in-app alerts from email alert delivery and test both independently. |
| 56 | Rice pest identification upload/preview/history | PARTIALLY IMPLEMENTED | `public/assets/js/app.js`; `secure_portal/public/api.php:79-115, identify action` | Preview is browser-side; API validates image and records prediction/history. Depends on DB and inference service, neither proven live. | Verify end-to-end with non-sensitive sample image after local service configured. |
| 57 | UI claims versus supported controls | PARTIALLY IMPLEMENTED | `public/assets/js/app.js` profile settings templates | Photo upload and alert/tips/community preference controls explicitly show unavailable; these are not implemented features despite visible settings affordances. | Keep unavailable states clear or implement only after separate approval. |

## 9. API and Machine Learning

| No. | Requirement | Status | Evidence / File | Problem Found | Recommended Action |
|---:|---|---|---|---|---|
| 58 | Frontend API/session/CSRF integration | PARTIALLY IMPLEMENTED | `public/assets/js/app.js:1-80`; `secure_portal/public/api.php` | JS uses same-origin credentials, obtains session/CSRF token, and wraps API requests. Base path/deployment integration and live responses not exercised. | Browser smoke-test canonical root and nested admin route after DB setup. |
| 59 | Python inference adapter authentication and input validation | PARTIALLY IMPLEMENTED | `backend/inference_service.py` | Code restricts caller to loopback, requires token, caps bytes and dimensions, decodes accepted image types, deletes temp file. Service dependencies/config/runtime not checked by execution. | Start only on loopback in a controlled environment and test health/prediction with sample image. |
| 60 | Model artifact and prediction quality | NOT TESTABLE | `backend/ml/predictor.py`; `backend/ml/weights/README.txt`; inference requirements | Model integration is present in code; usable weights/dependencies and accuracy evidence were not validated. No actual prediction was made. | Verify required weights and dependencies locally; evaluate with held-out labeled samples before claiming accuracy. |
| 61 | PHP-to-Python request and DB persistence | NOT TESTABLE | `secure_portal/public/api.php` identify handler; `backend/inference_service.py` | PHP requires cURL, loopback URL, shared token and successful service; no request was made, and DB is unavailable. | Run one authenticated test request only after local configuration and DB test schema are ready. |

## 10. Testing Results

| No. | Requirement | Status | Evidence / File | Problem Found | Recommended Action |
|---:|---|---|---|---|---|
| 62 | PHP syntax validation | FULLY IMPLEMENTED | PHP 8.0.30 CLI; 18 PHP files under secure_portal/backend/public/bruteforce_lab | `php -l` passed for all 18 checked PHP files; no syntax errors. Backup copies/vendor excluded. | Keep lint in CI/developer checks. |
| 63 | Existing validation tests | NOT WORKING | `secure_portal/tests/validation_test.php` | 18 checks ran; 9 failed: expected username/password limits, 3/6/9 lockout tiers, 6-minute idle timeout, IP threshold 15 and question IDs differ from runtime. | Resolve expected policy, then update code/tests/docs consistently. |
| 64 | CAPTCHA and province tests | FULLY IMPLEMENTED | `secure_portal/tests/captcha_test.php`; `province_validation_test.php` | CAPTCHA: 6 checks, 0 failed. Province: 13 checks, 0 failed. These are helper tests, not full HTTP/database flow tests. | Preserve and supplement with endpoint integration tests. |
| 65 | Password recovery helper tests | FULLY IMPLEMENTED | `secure_portal/tests/password_recovery_test.php` | 9 helper checks passed. Optional account lookup branch was not activated; no user records or email were used. | Add disposable DB test for full recovery after DB service restored. |
| 66 | Lockout flow test required by request | NOT TESTABLE | `secure_portal/src/auth.php`; `secure_portal/public/index.php`; `secure_portal/tests/` | No existing sequence test was found; database connectivity failed. Attempt sequence was not run on any real account. | Add isolated pure/helper or disposable-database tests for attempts 1–6 after policy correction. |
| 67 | Database end-to-end, SMTP receipt, browser/API and inference verification | NOT TESTABLE | DB probe; configuration and setup docs | DB probe returned generic service failure. No email was sent, no production data changed, no live account used, and no model prediction was fabricated. | Complete these checks only in a controlled local test setup. |

## Final Summary

**Total requirements checked: 67**

| Status | Count |
|---|---:|
| FULLY IMPLEMENTED | 8 |
| PARTIALLY IMPLEMENTED | 49 |
| NOT IMPLEMENTED | 1 |
| NOT WORKING | 4 |
| NOT TESTABLE | 5 |

Counts classify each numbered row once. A passing helper test does not establish live deployment behavior.

### Critical issues

- **Lockout fails after the first expired 60-second lock:** `failed_attempts` remains 5. Attempt 6 increments to 6 and `lockout_seconds()` only matches exactly 5, so repeated lockouts do not occur until successful OTP login resets the count. See `secure_portal/src/auth.php:633-656` and `secure_portal/public/index.php:206-225`.
- **Database-backed app is not currently verifiable and the read-only DB probe failed:** application health and data features cannot be relied on until DB connectivity/schema are confirmed. See `secure_portal/src/bootstrap.php:73-91`.
- **Validation suite is red and contradicts runtime security policies:** 9/18 failures include lockout tier, username/password limit, idle timeout, IP threshold and question bank mismatches. This weakens assurance that policy requirements are correctly met.

### High-priority issues

- Runtime username accepts up to 20 chars while MySQL column allows 18.
- Reset/change password does not apply the same strength rule as registration.
- No `login_attempts` table exists, despite the requested audit requirement; failures are represented by user counters and security log events.
- Active feature tables require the separate `database/mysql_app_features.sql`; the portal schema alone is insufficient.
- SMTP delivery and PHP-to-Python prediction have not been proven end-to-end.

### Medium-priority issues

- Runtime timeout/IP/question settings conflict with test expectations and security documentation.
- Multiple backup copies and legacy schemas increase maintenance/deployment ambiguity.
- Apache security behavior, secure cookies, CSP and upload path denial require live server verification.
- Profile image and notification preference UI actions are explicitly unavailable.

### Low-priority issues

- PHP source contains text-encoding/mojibake in several user-facing strings and documentation; user-visible rendering should be checked in the target editor/browser.
- No evidence of automated API/browser integration tests or inference accuracy evaluation was found.

### Prioritized repair checklist

1. Confirm the approved lockout policy and fix expired-lock counter handling; test attempts 1–6 on disposable state.
2. Restore/verify database connectivity and compare installed schema with both canonical SQL files without changing production data.
3. Reconcile runtime constants, schema widths, tests and security docs for username/password/timeout/IP/question rules.
4. Apply one consistent password policy to registration, change and reset; test history retention.
5. Exercise registration → email verification → login OTP → logout and forgot-password → answer → OTP → reset using a disposable account and controlled inbox.
6. Verify Apache headers/directory restrictions and API authorization/CSRF with user/admin/anonymous sessions.
7. Verify upload and local Python inference flow with a non-sensitive sample; evaluate model quality separately.
8. Clarify which visible profile/preferences controls are supported and which are deferred.

**No major fixes were applied.** The only workspace addition is this audit report. Database schema changes, configuration edits, email delivery and application behavior were left untouched pending your review.

