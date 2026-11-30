# Test record

Testing was performed on 2026-11-05 using the actual XAMPP Apache/PHP 8.0.30 and MariaDB 10.4.32 binaries. To preserve user data, MariaDB ran from a cloned data directory on `127.0.0.1:3307` with test-only databases and configuration; the original `C:\xampp\mysql\data` directory and existing AgriAssist databases were not changed. SMTP credentials and an inbox were unavailable.

## Automated and HTTP checks

| Check | Result | Evidence / scope |
|---|---|---|
| PHP syntax | Passed | All PHP files in `secure_portal` and `bruteforce_lab`, including the updated monitor and CAPTCHA tests |
| Seed/AgriAssist validation tests | Passed: 18 assertions | Exact seeded thresholds and all four rice-profile fields |
| CAPTCHA unit tests | Passed: 6 assertions | Six-character format, case-insensitive validation, expiry, one-use, and wrong-answer consumption |
| Frontend browser smoke test | Passed | Homepage loaded with CSS and JavaScript; no page errors; 390px mobile viewport had no horizontal overflow |
| Packaged HTTP smoke test | Passed | Package portal and Activity 2 test page both returned HTTP 200 through XAMPP Apache |
| ZIP archive and extraction | Passed | Required project files were present; extracted package passed PHP lint and all 18 validation / 6 CAPTCHA assertions |
| CAPTCHA HTTP tests | Passed: 7 checks | PNGs on registration/login/recovery, refresh rotates the challenge, refresh CSRF, lowercase accepted and wrong answer rejected |
| Registration / profile | Passed against cloned MariaDB | Pending registration saved; duplicate rejected; privacy consent and all four profile values persisted; invalid values rejected server-side |
| OTP state transitions | Passed with test-only database fixtures | Expired code, successful verification, one-use/replay rejection, three-attempt exhaustion, and login only after OTP |
| OTP failure audit events | Passed with test-only database fixtures | Expired, replayed, and missing challenges were rejected and recorded as `OTP_FAILED` |
| SMTP OTP / alert delivery | Not verified | No SMTP account or inbox; database records show failed/unconfirmed delivery only |
| Login errors and SQL injection | Passed over HTTP | Prepared login rejected `' OR '1'='1`; unknown username and wrong password displayed identical text |
| Seeded account lockout | Passed | HTTP 3/6/9 thresholds produced 21/42/84-second lockouts; `LOCKOUT_TIER_1/2/3` event names also verified against the database |
| Cross-account IP blocking | Passed | 15 failures from one local interface IP across usernames caused the seeded 10-minute block |
| Password recovery / changes | Passed with isolated test data | Known/unknown recovery confirmation matched; recovery answers, OTP reset, password change, old-password invalidation, and last-three reuse rejection exercised |
| Session hardening | Passed over HTTP | 6-minute idle expiry, session rotation on expiry and logout, old-session denial, HttpOnly/SameSite=Strict cookie flags, post-OTP rotation |
| Security dashboard | Passed with authenticated admin fixture | Summary cards, chart, top IPs, flags, latest-event filters (date/event/user/IP), XSS escaping, and no log edit/delete controls |
| Monitoring script | Passed against cloned MySQL records | All four rules detected test fixtures (IP threshold, targeted account, OTP guessing, Philippine off-hours); second run added zero flags and activity-log row count stayed unchanged |
| Append-only logs | Passed against cloned MySQL | Database triggers rejected both UPDATE and DELETE; original row remained |
| AES-256-GCM field protection | Passed against cloned MySQL | Ciphertext did not contain plaintext; keyed hash matched; authenticated owner dashboard displayed the decrypted value |
| Security headers | Passed over HTTP | `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, CSP, and no-store headers observed |
| Generic error behavior | Passed | PHP request error returned a generic message; diagnostic detail was written outside the web root |

## Activity 2 localhost run

The dedicated `admin12` account was seeded with the lab-only candidate `student123`. The fixed localhost tester was run separately for both pages:

| Phase | Attempts | Elapsed | HTTP statuses | Result |
|---|---:|---:|---|---|
| Unprotected | 13 | 1.670 s | 12 × 401, then 302 | Test-only common candidate matched |
| Protected | 5 | 0.879 s | 4 × 401, then 429 | Lockout stopped further attempts |

The page also reported the live attempt count, elapsed time, outcome, and status sequence. A further request while locked was refused. An invalid phase and a non-localhost `Host` header were rejected. These measurements are one observed local run, not a performance guarantee or fabricated screenshot.

A separate fresh-schema smoke test confirmed that `login.php`, `login_protected.php`, and `lab_test.php` each returned HTTP 200 after creating the dedicated `admin12` fixture with the CLI seeder. Before seeding, the protected page correctly returned HTTP 503 because the required fixture was absent; the schema intentionally does not create a password-bearing account automatically.

## Not completed / manual configuration required

| Requirement | Status | Reason |
|---|---|---|
| Real email delivery and receipt of registration/login/recovery OTPs and alerts | Not tested | SMTP credentials and an inbox were not supplied |
| Numeric candidate automation for `00000`–`05000` | Not implemented or run | This would add a 5,001-attempt password-guessing workflow. The included tester remains limited to its fixed localhost `admin12` fixture and configured 13 common candidates. |
| Official Activity 2 screenshots / final PDF report | Not supplied | No screenshot was fabricated; use the report template to add screenshots from your own XAMPP run |
| Existing production-database migration | Not run | Testing used isolated databases; no production data was changed |

These results verify the listed code paths and isolated database behavior. They do not establish SMTP delivery or complete Activity 2 compliance with the numeric-list requirement. Do not claim full compliance until the remaining items are addressed under the instructor's permitted testing procedure.
