# Windows setup (XAMPP)

This application uses PHP 8+, Apache, MySQL/MariaDB, and a vanilla HTML/CSS/JavaScript frontend. Python is optional and is used only for the existing YOLOv8 model. For this workspace use `C:\xampp\htdocs\IT107_Secure_System_Final`; if you install the package in another location, set `$project` to that real directory. Keep all real configuration files outside `htdocs`.

## 1. Start and configure XAMPP

1. Install XAMPP with Apache, PHP 8+, and MySQL/MariaDB.
2. Extract the project and set the actual path once:

   ```powershell
   $project = 'C:\xampp\htdocs\IT107_Secure_System_Final'
   ```

   Change this value if the package is installed elsewhere.
3. Open `C:\xampp\xampp-control.exe`; start **Apache** and **MySQL**.
4. Confirm PHP CLI: `C:\xampp\php\php.exe -v`.
5. In `C:\xampp\php\php.ini`, enable `extension=curl`, `extension=fileinfo`, `extension=gd`, `extension=mbstring`, `extension=openssl`, and `extension=pdo_mysql`. GD is required for CAPTCHA rendering. Restart Apache after editing and confirm with:

   ```powershell
   & 'C:\xampp\php\php.exe' -m | Select-String 'curl|fileinfo|gd|mbstring|openssl|pdo_mysql'
   ```

6. Confirm which Apache executable is actually running before editing its configuration. This read-only command prints the executable path, not its full command line:

   ```powershell
   $apacheProcess = Get-CimInstance Win32_Process -Filter "Name='httpd.exe'" | Select-Object -First 1
   $apacheExe = $apacheProcess.ExecutablePath
   $apacheRoot = Split-Path (Split-Path $apacheExe)
   "Apache executable: $apacheExe"
   "Apache config: $(Join-Path $apacheRoot 'conf\httpd.conf')"
   & $apacheExe -d $apacheRoot -f 'conf\httpd.conf' -t
   ```

   In the current environment the running executable was `C:\xampp\htdocs\lap\apache\bin\httpd.exe`, not the usual `C:\xampp\apache\bin\httpd.exe`. Its sibling `conf\httpd.conf` is the configuration to inspect; do not change another XAMPP installation by assumption.
7. Confirm the real database listener and target schema before importing anything. The example PHP config expects `127.0.0.1:3306` and schema `it107_secure_system`; these are template values, not proof of live application credentials. In the current environment MariaDB 10.4.32 responded on `127.0.0.1:3306`, but the expected schema and `it107_app` account were absent:

   ```powershell
   Test-NetConnection 127.0.0.1 -Port 3306
   & 'C:\xampp\mysql\bin\mysql.exe' --no-defaults --protocol=TCP -h 127.0.0.1 -P 3306 -u YOUR_VERIFIED_ADMIN_USER -p -e "SELECT @@hostname, @@port, @@version; SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = 'it107_secure_system' ORDER BY TABLE_NAME; SELECT User, Host FROM mysql.user WHERE User = 'it107_app';"
   ```

   Replace `YOUR_VERIFIED_ADMIN_USER` with an administrator account whose credentials you already know. Do not guess its password or use the application's account for schema administration. No application password was supplied or disclosed. The project root denies access to source/config/model/database files; its `public/` and `secure_portal/public/` directories explicitly allow only the intended web pages and API. Activity 2 is restricted to local requests.

## 2. Create the PHP/MySQL application schema

Import the security/authentication schema first and the additive AgriAssist feature schema second:

```powershell
$admin = 'YOUR_EXISTING_ADMIN_USER'
& $env:ComSpec /c "`"C:\xampp\mysql\bin\mysql.exe`" -h 127.0.0.1 -P 3306 -u $admin -p < `"$project\secure_portal\database\schema.sql`""
& $env:ComSpec /c "`"C:\xampp\mysql\bin\mysql.exe`" -h 127.0.0.1 -P 3306 -u $admin -p < `"$project\database\mysql_app_features.sql`""
```

Import only after confirming the target database is the intended fresh/local database or has been backed up. The schema scripts target `it107_secure_system`; do not import them into an unrelated production schema. Create or verify a least-privilege application account with a unique local password (do not commit it):

```sql
CREATE USER 'it107_app'@'127.0.0.1' IDENTIFIED BY 'USE_A_UNIQUE_LOCAL_PASSWORD';
GRANT SELECT, INSERT, UPDATE, DELETE ON it107_secure_system.* TO 'it107_app'@'127.0.0.1';
FLUSH PRIVILEGES;
```

## 3. Configure secrets and SMTP outside `htdocs`

Read [CONFIGURATION.md](CONFIGURATION.md) first for the exact PHP file format, required values, safe key generation, and current environment findings. It is not safe to activate the portal until you have supplied real database and SMTP credentials and replaced every placeholder.

Create an external configuration file from the template:

```powershell
New-Item -ItemType Directory -Force 'C:\xampp\secure-config'
Copy-Item "$project\secure_portal\config.example.php" 'C:\xampp\secure-config\agriassist.php'
notepad 'C:\xampp\secure-config\agriassist.php'
```

Enter the verified database host, port, schema name, application username/password, SMTP host/port/username/password/from/security, and three different randomly generated 64-hex-character security keys. The PHP portal does not read `.env.example`; do not put real credentials in `.env.example`. Generate keys locally:

```powershell
& 'C:\xampp\php\php.exe' -r "echo bin2hex(random_bytes(32)), PHP_EOL, bin2hex(random_bytes(32)), PHP_EOL, bin2hex(random_bytes(32)), PHP_EOL;"
```

Set `app.base_url` in the PHP config to `http://localhost/IT107_Secure_System_Final/secure_portal/public` for the current workspace. Add these directives to the verified active Apache `httpd.conf`, run the syntax check against that same installation as shown in step 1, then restart Apache from its XAMPP Control Panel only after configuration is valid:

```apache
SetEnv AGRIA_CONFIG_FILE "C:/xampp/secure-config/agriassist.php"
SetEnv BRUTEFORCE_LAB_CONFIG "C:/xampp/secure-config/lab.php"
```

```powershell
```

The CLI has a separate environment from Apache. Set its config path before running the standalone tests below:

```powershell
$env:AGRIA_CONFIG_FILE = 'C:\xampp\secure-config\agriassist.php'
& 'C:\xampp\php\php.exe' "$project\secure_portal\tests\validation_test.php"
& 'C:\xampp\php\php.exe' "$project\secure_portal\tests\captcha_test.php"
```

Do not expose the real PHP config through the web server or commit it. The checked-in `.env.example` contains paths and guidance only, not usable credentials. If the external config or Apache environment variable is missing, the portal intentionally returns HTTP 503; it must not fall back to default or blank credentials.

## 4. Start the PHP application

Open the frontend at:

`http://localhost/IT107_Secure_System_Final/public/`

It uses the same PHP session and MySQL users/security tables as the authentication portal. Registration, email verification, login OTP, password recovery/change, CAPTCHA, profile, community posts, identification history, pest library, tips, alerts, admin, and security monitoring are backed by the PHP application. SMTP-dependent flows require valid SMTP credentials and a reachable inbox; no OTP is exposed as a success-shaped fallback when delivery fails.

To promote a verified local test account to administrator, use the CLI-only command:

```powershell
$env:AGRIA_CONFIG_FILE = 'C:\xampp\secure-config\agriassist.php'
& 'C:\xampp\php\php.exe' "$project\secure_portal\scripts\promote_admin.php" 'VERIFIED_TEST_USERNAME'
```

## 5. Optional real pest identification service

The trained model is retained at `backend\ml\weights\best.pt`. It is called by PHP through a separate loopback-only Python adapter. The PHP/MySQL application does not use Python for account, security, or database operations.

Use Python 3.11 in PowerShell:

```powershell
Set-Location "$project\backend"
py -3.11 -m venv .venv
.\.venv\Scripts\Activate.ps1
python -m pip install -r inference_requirements.txt
$token = (& 'C:\xampp\php\php.exe' -r "echo bin2hex(random_bytes(32));").Trim()
$env:AGRIASSIST_INFERENCE_TOKEN = $token
```

Copy the generated `$token` into the external PHP config's `inference.token`. In that same PowerShell window, start the service:

```powershell
python -m uvicorn inference_service:app --host 127.0.0.1 --port 8001
```

Keep the process running while using identification. The service validates image format, dimensions, size, loopback origin, and the shared token. It returns an explicit error if dependencies/model are unavailable; it never simulates predictions. The supplied materials do not include measured model accuracy metrics.

## 6. Activity 2 isolated localhost lab

Import its separate database and create a distinct database user:

```powershell
& $env:ComSpec /c "`"C:\xampp\mysql\bin\mysql.exe`" -u root -p < `"$project\bruteforce_lab\database\schema.sql`""
```

In MySQL:

```sql
CREATE USER 'it107_lab'@'localhost' IDENTIFIED BY 'USE_A_DIFFERENT_LAB_PASSWORD';
GRANT SELECT, INSERT, UPDATE, DELETE ON it107_activity2_lab.* TO 'it107_lab'@'localhost';
FLUSH PRIVILEGES;
```

Copy `bruteforce_lab\config.example.php` to `C:\xampp\secure-config\lab.php`, enter only the separate lab database credentials, then seed the dedicated `admin12` account:

```powershell
$env:BRUTEFORCE_LAB_CONFIG = 'C:\xampp\secure-config\lab.php'
& 'C:\xampp\php\php.exe' "$project\bruteforce_lab\seed_account.php"
```

Use a lab-only password when prompted. Open the pages from the same computer:

- `http://localhost/IT107_Secure_System_Final/bruteforce_lab/login.php`
- `http://localhost/IT107_Secure_System_Final/bruteforce_lab/login_protected.php`
- `http://localhost/IT107_Secure_System_Final/bruteforce_lab/lab_test.php`

Apache's `.htaccess` restricts the whole lab to localhost; the tester also accepts only the fixed local login pages and `admin12`. It is bounded to configured common-password candidates and does not generate or submit the 5,001 numeric candidates. Do not expose it through a public host, change it to accept external URLs, or test real accounts.

## 7. Run tests and the read-only monitor

Set the external config path for CLI commands:

```powershell
$env:AGRIA_CONFIG_FILE = 'C:\xampp\secure-config\agriassist.php'
& 'C:\xampp\php\php.exe' "$project\secure_portal\tests\validation_test.php"
& 'C:\xampp\php\php.exe' "$project\secure_portal\tests\captcha_test.php"
& 'C:\xampp\php\php.exe' "$project\secure_portal\scripts\security_monitor.php" --hours=24
```

The PHP monitor is CLI-only, reads actual MySQL security records, and inserts deduplicated flags without changing/deleting activity logs. The test record and unverified SMTP/model/environment checks are in `TESTING.md`.

## Legacy database references

PostgreSQL schema/migration files are retained for reference and existing-data migration planning only. The PHP application does not connect to PostgreSQL, and this setup does not copy, reset, or alter any pre-existing PostgreSQL or XAMPP database.
