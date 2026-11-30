# Activity 2 — Authentication & Rate-Limiting Laboratory Analysis

**Student:** ____________________  
**Course / section:** ____________________  
**Date:** ____________________  
**Environment:** XAMPP Apache/PHP 8.0.30 and MariaDB 10.4.32 on localhost; test database was an isolated clone on port 3307  
**Target:** Dedicated test account `admin12` only

> Do not insert real administrator credentials or test systems outside localhost. Add screenshots and measured results from your own run; this template contains no fabricated evidence.

## Test setup

- Apache / PHP version: ____________________
- MySQL version: ____________________
- Common-password test fixture configured: ____________________
- Target URL: `http://localhost/IT107_Secure_System_Final/bruteforce_lab/login.php`
- Dedicated `admin12` test account created with the CLI seeder: ____________________
- Official handout numeric range: `00000` through `05000`.
- Numeric candidates were not generated or submitted by this tester.

## Observed localhost verification run

The following values are from a real bounded test using the isolated `admin12` account. They are reference results, not a substitute for screenshots of your own run.

| Phase | Total attempts | Elapsed time | HTTP status responses | Outcome |
|---|---:|---:|---|---|
| Unprotected | 13 | 1.670 seconds | 401, 401, 401, 401, 401, 401, 401, 401, 401, 401, 401, 401, 302 | Test-only common candidate matched |
| Protected | 5 | 0.879 seconds | 401, 401, 401, 401, 429 | Blocked by the five-failure lockout |

This tester uses only its fixed localhost login pages and a configured list of 13 common candidates. The Activity 2 document gives examples of common passwords but does not provide a complete exact 13-item list in the supplied text. The 5,001 numeric candidates were not implemented or run; do not report the numeric phase as completed.

Fresh-schema smoke test on 2026-11-05: all three lab pages (`login.php`, `login_protected.php`, and `lab_test.php`) returned HTTP 200 after the CLI-only seeder created the `admin12` fixture. The protected page returns HTTP 503 until that fixture has been seeded.

## Phase 1 — Unprotected login

**Screenshot (capture your own localhost run):**  
_[Insert your actual screenshot here; do not use a fabricated image]_

| Metric | Actual result |
|---|---|
| Total attempts | |
| Elapsed time | |
| HTTP status responses | |
| Outcome | |

**Observation:**  
____________________________________________________________________

## Phase 2 — Protected login

**Screenshot (capture your own localhost run):**  
_[Insert your actual screenshot here; do not use a fabricated image]_

| Metric | Actual result |
|---|---|
| Total attempts before stop | |
| Elapsed time | |
| HTTP status responses | |
| Lockout outcome | |

**Observation:**  
____________________________________________________________________

## Analysis

Explain how the five-failure temporary lockout changed the request results and why rate limits, lockouts, and CAPTCHA reduce automated password guessing:

____________________________________________________________________  
____________________________________________________________________

## Reflection

What would you improve in a production login system? How does this isolated lab differ from attacking a real account?

____________________________________________________________________  
____________________________________________________________________
