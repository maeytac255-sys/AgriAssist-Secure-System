# AgriAssist OTP Email Repair Report

Date: 2026-11-27

## Root cause

The active `AGRIA_CONFIG_FILE` was present and readable. Its SMTP target is `127.0.0.1:1025`, but a direct connection attempt was refused (`errno 10061`). The app therefore cannot reach an SMTP server, so it cannot authenticate or submit the OTP message. The OTP mailer correctly returns failure and does not tell the user that mail was sent.

Registration commits a pending, unverified user and the hashed OTP before attempting SMTP. If SMTP is unavailable, the account remains unverified and the OTP challenge remains in the database. The resend flow is available in that same session after its 60-second cooldown; it generates and stores a fresh code, invalidates the prior challenge, and reports failure if SMTP cannot accept the message. The observed “requested recently” notice came from that cooldown. It did not establish that a message had been sent or delivered.

A second inconsistency was found: the UI and seeded validation expect four-minute codes, but `OTP_EXPIRY_MINUTES` was five. The constant now matches the required four-minute lifetime.

## Files modified

- `secure_portal/src/core.php`: changed OTP expiry to four minutes.
- `secure_portal/src/auth.php`: made the existing SMTP connect/read timeout configurable (default 15 seconds, accepted range 1–60). Existing SMTP acceptance checks and secret-free stage logging remain in place.
- `secure_portal/public/index.php`: cooldown messages now direct users to retry with Resend after 60 seconds and do not imply the prior email arrived.
- `secure_portal/config.example.php`: documented the optional timeout setting in the example.
- `secure_portal/docs/CONFIGURATION.md`: documented the timeout setting.

Pre-edit copies of the three PHP files are in `.repair-backup/otp-mail-20261127-214600/`.

## SMTP configuration status

Configuration values were inspected without printing the password:

| Setting | Status |
|---|---|
| Host | `127.0.0.1` |
| Port | `1025` |
| Username | Present; validity not verified |
| Password | Present and not an example placeholder; validity not verified |
| Sender | Syntactically valid; provider authorization not verified |
| Security | `tls` |
| Authentication | Application uses SMTP `AUTH LOGIN` |
| Timeout | Existing config has no timeout entry; application default is 15 seconds |

The configured SMTP endpoint is not accepting connections. No SMTP acceptance or inbox delivery can be claimed. An accepted SMTP `DATA` response would only mean the server accepted responsibility for the message, not that it reached the recipient's inbox.

## OTP and database status

The code uses `random_int()` to generate six-digit codes, stores password hashes rather than plaintext codes, scopes challenges to user and purpose, enforces a 60-second resend cooldown, limits attempts to three, expires challenges after four minutes, consumes prior codes on resend, and marks a successful registration verified after OTP verification. OTPs and SMTP credentials are not written to the application log.

No database records were created, changed, or deleted during this repair. An end-to-end registration and database-state test was not run because no authorized test inbox or reachable SMTP server was available.

## Verification performed

- SMTP socket probe: **failed to connect**, `127.0.0.1:1025` refused the connection.
- PHP syntax checks for all four modified PHP files: **passed**.
- `validation_test.php`: **10 passed, 8 failed**. The failures concern existing seeded username/password limits, lockout values, idle timeout, IP threshold, and security-question IDs; they are outside the email repair. The OTP expiry assertion passed.
- `password_recovery_test.php`: **9 passed, 0 failed**.
- Registration email acceptance, inbox receipt, OTP activation, invalid/expired/replayed OTPs, cooldown timing, and injected SMTP authentication/server failures: **not exercised** because there is no reachable SMTP endpoint and no authorized test inbox. No test email was sent.

## Administrator actions required

Supply and install a working SMTP service in the external PHP config. Required values are `smtp.host`, `smtp.port`, `smtp.username`, `smtp.password`, `smtp.from`, and `smtp.security` (`tls` or `ssl`). Optionally set `smtp.timeout` (1–60 seconds). The running Apache process must receive the same `AGRIA_CONFIG_FILE` path. If `127.0.0.1:1025` is intended, start a compatible SMTP relay there and ensure it supports the configured TLS and `AUTH LOGIN` behavior. Otherwise use the provider's documented SMTP host, port, TLS mode, credentials, and an authorized sender. For Gmail, this implementation uses SMTP `AUTH LOGIN`; use a Gmail App Password where eligible, not the normal account password. Do not put credentials in the repository.

After the SMTP service is reachable, the administrator should provide an authorized test inbox and run a registration, resend, and verification test. SMTP acceptance and inbox arrival should be checked separately.
