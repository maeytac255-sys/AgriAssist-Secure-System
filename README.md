# AgriAssist IT 107 Secure System

This package migrates the user-facing AgriAssist application to HTML5, CSS3, vanilla JavaScript, PHP 8+, and MySQL/MariaDB. It reuses the existing PHP security portal for registration, authentication, sessions, and audit records. The existing trained YOLOv8 rice-pest model is retained behind a separate loopback-only Python inference service; Python is not used for authentication or application database access.

## Project layout

- `public/` — responsive AgriAssist pages and frontend assets.
- `secure_portal/` — PHP authentication, MySQL-backed application API, security modules, and monitoring.
- `database/mysql_app_features.sql` — additive application-feature schema and initial pest, tip, and alert content. Import it after `secure_portal/database/schema.sql`.
- `backend/inference_service.py` — optional loopback-only adapter for the retained model in `backend/ml/weights/best.pt`.
- `bruteforce_lab/` — separate Activity 2 localhost-only lab and database.
- `docs/` — architecture, setup, testing, security, and migration notes.

The previous PostgreSQL schema and migrations are retained as legacy data-migration references. They are not active application services. No original project database is reset or automatically migrated.

## Frontend and authentication

The supplied AgriAssist screenshots are implemented in the existing `public/` frontend: the public landing page and authenticated dashboard are rendered with HTML, CSS, and vanilla JavaScript, while the login and registration links continue into `secure_portal/public/index.php`. Password recovery, CAPTCHA, email OTP, CSRF checks, account lockout, and session handling remain server-side. Google/Facebook sign-in and persistent “Remember Me” are not shown because no such integrations or session feature are configured.

Dashboard counts, identification analytics, pest distribution, recent identification/community activity, and active alerts are read from MySQL through the existing API. The weather panel explicitly reports when no configured weather service is available; it does not display placeholder weather or synthetic statistics.

## Setup

Use the step-by-step Windows/XAMPP guide in [secure_portal/docs/WINDOWS_SETUP.md](secure_portal/docs/WINDOWS_SETUP.md) and the [PHP configuration reference](secure_portal/docs/CONFIGURATION.md). At a glance:

1. Import the portal schema, then the feature schema.
2. Keep the real PHP configuration outside `htdocs`; use `secure_portal/config.example.php` only as a template.
3. Configure Apache/PHP, database credentials, independent security keys, and SMTP.
4. Open `http://localhost/IT107_Secure_System_Final/public/`.
5. To enable actual pest predictions, install the optional Python dependencies, configure the same random inference token in the external PHP config and service environment, then bind the service to `127.0.0.1`.

The portal fails closed with HTTP 503 when `AGRIA_CONFIG_FILE` is missing or invalid. The configuration guide explains the PHP array format and the values that must be supplied; do not use its example placeholders as credentials.

The project-root `.htaccess` denies direct access to source, configuration, model, and database files. The frontend and PHP endpoint directories explicitly allow only their intended web surfaces; the Activity 2 directory allows localhost requests only.

## Security and verification

- The handout's 13 security protections and their code locations are documented in [secure_portal/docs/SECURITY_IMPLEMENTATION.md](secure_portal/docs/SECURITY_IMPLEMENTATION.md).
- Test commands, verified results, and environment-dependent items are in [secure_portal/docs/TESTING.md](secure_portal/docs/TESTING.md).
- The PHP CLI security monitor is `secure_portal/scripts/security_monitor.php`.
- Activity 2 instructions and the limitations of its bounded localhost tester are in [bruteforce_lab/docs/ACTIVITY_2_REPORT_TEMPLATE.md](bruteforce_lab/docs/ACTIVITY_2_REPORT_TEMPLATE.md).

Email verification, login OTP, password recovery, and alert delivery require working SMTP credentials and a reachable test inbox. Model predictions require Python packages and the supplied model. No prediction is simulated when the service or model is unavailable. The project does not claim model accuracy metrics that are not present in the supplied materials.

The Activity 2 tester accepts only its local `admin12` fixture and configured common-password candidates. It does not generate or submit the 5,001 numeric candidates; do not use the laboratory against a real account or external system.
