# AgriAssist PHP configuration

The PHP portal reads one PHP configuration file from the `AGRIA_CONFIG_FILE`
environment variable. It does not load `.env` files and intentionally returns
HTTP 503 if the variable is missing, the file cannot be read, or its top-level
`db` and `security` arrays are absent.

## Required file and format

Copy `secure_portal\config.example.php` to a file outside `htdocs`, for example:

`C:\xampp\secure-config\agriassist.php`

The file must be a PHP file that returns an array with the same keys and types
as the example:

- `db.host`, `db.port`, `db.name`, `db.user`, `db.password`
- `security.encryption_key_hex`, `security.id_hash_key_hex`,
  `security.captcha_hmac_key_hex`
- `smtp.host`, `smtp.port`, `smtp.username`, `smtp.password`, `smtp.from`,
  `smtp.security`; optional `smtp.timeout` (seconds, defaults to 15; valid
  range 1–60)
- `app.base_url`
- `inference.url`, `inference.token`

The three security keys must each be a different, cryptographically random
64-character hexadecimal value. The inference token must be a separate random
token of at least 32 characters. Keep real database, SMTP, encryption, hashing,
CAPTCHA, and inference secrets out of the repository and web root. The example's
`REPLACE_...` strings are placeholders, not usable values. Never point Apache
at the example file.

Generate three keys locally without displaying or storing them in the project:

```powershell
& 'C:\xampp\php\php.exe' -r "echo bin2hex(random_bytes(32)), PHP_EOL, bin2hex(random_bytes(32)), PHP_EOL, bin2hex(random_bytes(32)), PHP_EOL;"
```

Generate the inference token separately if the local prediction service will
be enabled:

```powershell
& 'C:\xampp\php\php.exe' -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
```

## Values to confirm and supply

The project templates expect database `it107_secure_system`, application
account `it107_app`, and local host/port `127.0.0.1:3306`. These are template
values, not credentials or proof that the schema/account exists.

The local MariaDB server was reachable at `127.0.0.1:3306` and reported version
10.4.32. A read-only local check found no `it107_secure_system` schema and no
`it107_app` account. Therefore the application database name/account are not
currently configured or verified. The schema files define the required tables
and target `it107_secure_system`; inspect and back up any data before importing
them. Do not use the local administrative account as the web application's
database account.

Supply or confirm:

1. The intended database name, host, port, and least-privilege application
   username/password. If using the supplied schema, confirm that
   `it107_secure_system` is the intended target before creating/importing it.
2. The three distinct random security keys.
3. SMTP server host, port, TLS mode, username, password, and sender address.
   Without working SMTP credentials, registration/login/recovery OTP email
   delivery cannot be verified or relied on.
4. A separate local inference token only if the optional local model service is
   to be enabled. Leave inference disabled/unavailable until both sides are
   configured.

No values above should be copied from guesses or committed to source control.
Do not use the project's database root connection from PHP.

## Current diagnostic status

The portal and dashboard API currently return HTTP 503. The external config
file was not found at the checked locations
`C:\xampp\secure-config\agriassist.php`, the project root, or
`secure_portal\config.php`; this was not an exhaustive search of the machine.
`AGRIA_CONFIG_FILE` is unset in the current PowerShell process. The checked-in
`secure_portal\config.example.php` is the only known configuration template,
not a live configuration. Do not create a real config with guessed values or
point Apache at the placeholder example.

The database probe confirmed the local MariaDB endpoint/version but found no
target schema, no `it107_app` account, and no tables in the expected schema.
Database credentials and SMTP credentials were not supplied. Consequently,
database-backed features, authentication, OTP delivery, and sessions have not
been end-to-end tested.

## Set the environment variable

Apache must receive `AGRIA_CONFIG_FILE` in its own process environment. Add
this directive to the `httpd.conf` actually used by the running Apache:

```apache
SetEnv AGRIA_CONFIG_FILE "C:/xampp/secure-config/agriassist.php"
```

The current workspace's running Apache executable is
`C:\xampp\htdocs\lap\apache\bin\httpd.exe`; its sibling config is
`C:\xampp\htdocs\lap\apache\conf\httpd.conf`. Confirm the live executable and
config path using the read-only procedure in
`WINDOWS_SETUP.md` before editing. The XAMPP default may instead use
`C:\xampp\apache\conf\httpd.conf`. Do not edit an unrelated Apache config.
After making an approved configuration change, validate the matching server
configuration with `httpd.exe -t` and restart Apache through the same XAMPP
installation. Restarting is not necessary to fix a missing database or
credentials and should not be used to bypass configuration errors.

For PHP CLI tests, set the variable in the same PowerShell window:

```powershell
$env:AGRIA_CONFIG_FILE = 'C:\xampp\secure-config\agriassist.php'
```

If any required value is unavailable, leave the placeholder template unchanged,
do not set Apache to use it, and expect the portal to remain unavailable with
HTTP 503. This fail-closed behavior is intentional.

## Read-only local verification

This command reports database/schema/table names only; it does not display
passwords:

```powershell
& 'C:\xampp\mysql\bin\mysql.exe' --no-defaults --protocol=TCP -h 127.0.0.1 -P 3306 -u YOUR_VERIFIED_ADMIN_USER -p -e "SELECT @@hostname, @@port, @@version; SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = 'it107_secure_system' ORDER BY TABLE_NAME; SELECT User, Host FROM mysql.user WHERE User = 'it107_app';"
```

Replace `YOUR_VERIFIED_ADMIN_USER` with an administrator account whose
credentials you already know. Do not guess its password. Do not include
passwords in command arguments, screenshots, logs, or support messages.
