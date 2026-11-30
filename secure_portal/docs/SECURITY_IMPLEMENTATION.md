# AgriAssist IT 107 security implementation

## Stack and scope

The user-facing application uses HTML5, CSS3, vanilla JavaScript, PHP 8+, and MySQL/MariaDB as required by the Student Handout. `secure_portal/public/api.php` provides the application API and reuses the portal's existing session, authorization, CSRF, audit, and database helpers. There is one PHP authentication/database backend; the former FastAPI authentication implementation is not part of this final deliverable.

The existing YOLOv8 model is retained at `backend/ml/weights/best.pt`. The optional `backend/inference_service.py` adapter is a loopback-only prediction service because PHP does not directly run the supplied Python model. It has no user/auth/database endpoints. It validates image type/size, requires a shared secret token, and only binds to `127.0.0.1`; prediction failures are surfaced rather than replaced with fake results.

The previous PostgreSQL schema and migrations remain as legacy data-migration references. This package does not automatically copy, reset, or delete existing PostgreSQL or MySQL records. Back up existing data and plan any migration separately.

The HTML frontend preserves AgriAssist branding and integrates authentication and the rice-pest features. The four approved registration/profile fields are stored and server-validated:

| Field | Required | Server validation and exact error |
|---|---:|---|
| Farm Area (hectares) | Yes | Positive decimal, up to 4 decimal places, maximum 999999.9999. `Farm area is required.` / `Farm area must be a positive number with up to 4 decimal places.` |
| Rice Variety | Yes | 2–80 Unicode letters/numbers, spaces, apostrophes, or hyphens; no leading/trailing/repeated spaces. `Rice variety is required.` / `Rice variety must be 2–80 characters and contain only letters, numbers, spaces, apostrophes, or hyphens.` |
| Current Rice Growth Stage | Yes | One of the listed rice growth stages. `Select a valid rice growth stage.` |
| Primary Pest Concern | No | Blank, `none`, `unsure`, or an active AgriAssist pest slug. `Select a pest from the AgriAssist pest list, or leave this optional field blank.` |

The retained PostgreSQL migration file `database/migrations/20261105_agriassist_registration_fields.sql` is provided only for existing-data migration planning. It adds nullable columns; this PHP application does not execute it.

## Personal seed (D1=6, D2=7)

| Requirement | Derived value |
|---|---:|
| Username | 6–18 characters |
| Password | 11–64 characters |
| Name field maximum | 27 characters |
| Forgot Password after | 2 consecutive failures |
| Lockout tiers | 3 failures: 21 s; 6: 42 s; 9: 84 s |
| OTP lifetime | 4 minutes |
| Idle session timeout | 6 minutes |
| IP blocking | 15 failures from one IP in 10 minutes; block for 10 minutes |
| Security questions | Q8, Q3, Q5 |

The password strength rule is at least 11 characters and at least three of lowercase, uppercase, number, and symbol.

## Thirteen required protections

| # | Protection | Implementation |
|---:|---|---|
| 1 | SQL injection | PDO prepared statements with native prepares for user-controlled queries in `secure_portal/public/index.php` and `secure_portal/src/auth.php`. |
| 2 | XSS | `h()` uses `htmlspecialchars(..., ENT_QUOTES \| ENT_SUBSTITUTE, 'UTF-8')` for all rendered user/log data. |
| 3 | CSRF | Session-bound random token on each POST form and the CAPTCHA refresh request, checked before actions in `secure_portal/src/bootstrap.php`. Rejections are audited as `CSRF_REJECTED`. |
| 4 | Username enumeration | Identical login errors for unknown usernames and incorrect passwords; the Forgot Password identification form uses the same confirmation for known and unknown accounts. |
| 5 | IP blocking | Counts failures across accounts in the rolling 10-minute window; blocks for 10 minutes at 15 failures. |
| 6 | Session hardening | Strict cookie-only sessions, HttpOnly/SameSite, ID regeneration after OTP, server-enforced 6-minute idle timeout, session rotation on expiry and POST logout, no-store responses. |
| 7 | Password history | Last three salted password hashes checked and retained in `password_history`. |
| 8 | Honeypot | Hidden `website` registration field; a filled value is refused without indicating the check. |
| 9 | Activity log | Append-only `security_activity_log` with timestamp, IP, user-agent, event, and details. It records the handout events (`REGISTERED`, `ACCOUNT_VERIFIED`, `LOGIN_SUCCESS`/`LOGIN_FAILED`, `OTP_SENT`/`OTP_FAILED`, `LOCKOUT_TIER_1/2/3`, `IP_BLOCKED`, email alert results, `RESET_REQUESTED`, `PASSWORD_CHANGED`, `CAPTCHA_FAILED`, `CSRF_REJECTED`, and admin access/view events); database triggers reject update/delete. |
| 10 | Error handling | User-facing errors are generic; technical failures are sent to the OS temp directory, outside the web root. |
| 11 | Secrets | DB/SMTP credentials and three independent keys (AES, ID HMAC, CAPTCHA HMAC) are supplied from a PHP config file outside the public document root. Example values only are shipped; `.env.example` is a pointer, not a loaded secrets file. |
| 12 | Security headers | `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, CSP, Referrer-Policy, and no-store headers. |
| 13 | Encryption at rest | ID Number is encrypted with AES-256-GCM and a fresh random IV; a keyed HMAC supports duplicate detection. Only its authenticated owner sees the decrypted value. |

Passwords, security answers, and OTPs are hashed using `password_hash`; verification uses `password_verify`. OTPs are six-digit, purpose-bound, four-minute, three-attempt, one-use codes. Login creates no authenticated session until the login OTP is valid. The CAPTCHA is a six-character, noisy/distorted PNG generated by PHP GD; its HMAC-protected answer is kept in the server session, checked case-insensitively, and replaced after each attempt. A refresh button obtains a new server-side challenge through a CSRF-protected POST. The image CAPTCHA is used on registration, login, and the first password-recovery form.

## Monitoring and access

- The security dashboard is a read-only authenticated page; only a verified account promoted to `admin` by `scripts/promote_admin.php` can open it.
- Uploaded images are not directly web-readable. The uploads directory denies HTTP access; `api.php?action=media` serves only database-recorded JPG/PNG/WEBP files to signed-in users. Identification images are limited to their owner and admins; community attachments are available only to signed-in community members.
- It shows 24-hour summary cards, a failed-logins-per-hour chart, the five most active failure IPs and current block state, monitoring flags, and the latest 50 actual activity records. The recent-event table supports UTC date-range, event-type, exact-username, and exact-IP filters; rendered data is escaped.
- `scripts/security_monitor.php` is CLI-only. It records deduplicated flags for an IP over the seeded failure threshold, an account targeted from at least three IPs, five OTP failures for one account within ten minutes, and successful log-ins between midnight and 5 AM Philippine time. It never edits or deletes activity logs.
- Admin promotion and monitoring both use the same external config file and prepared database access.

The Activity 2 laboratory uses a separate database, a dedicated `admin12` account, and a localhost-only `.htaccess` restriction. The tester is bounded to its configured 13 common-password candidates; it does not accept external targets or generate/submit the 5,001 numeric candidates. See the report template and testing record for the exact scope and observed results.

## Email limitations

SMTP delivery is implemented with authenticated SMTP and TLS/SSL using external configuration. The repository contains placeholders only. This environment had no SMTP credentials or inbox; OTP and alert email delivery is therefore not verified. The app reports an unconfirmed delivery instead of displaying or fabricating a code.
