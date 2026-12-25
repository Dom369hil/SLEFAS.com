# SLEFAS

SLEFAS (Student Living Expenses & Financial Analysis System) is a PHP/MySQL web application for students to record expenses, manage monthly budgets, view financial analytics, generate reports, and receive budget reminders. It also includes administrator analytics and account recovery.

## Main features

- Student registration and secure login
- Student and administrator role-based access
- Expense recording, editing, filtering, and deletion
- Monthly budget creation and updates
- Current-month budget and expenditure summaries
- Weekly and category spending analytics
- Student and administrator reports
- PDF and Excel report exports
- Notifications and automatic monthly budget reminders
- Password recovery using secure, hashed reset tokens
- Secure session handling, inactivity timeout, and login rate limiting
- Light and dark themes
- Responsive desktop, tablet, and mobile layouts

## Technologies

- PHP 8.x
- MySQL or MariaDB
- Apache through XAMPP
- PDO with prepared statements
- HTML5, CSS3, and JavaScript
- Composer
- PHPMailer for password-reset email
- Dompdf for PDF reports
- Chart.js for dashboard charts

## Requirements

- XAMPP with Apache and MySQL/MariaDB
- PHP 8.1 or newer
- Composer
- PHP extensions:
  - `pdo_mysql`
  - `mbstring`
  - `dom`
  - `openssl`
  - `phar`
  - `zip`
  - `filter`
  - `hash`
  - `ctype`
  - `gd` for PDF generation
- Internet access for Google Fonts and the Chart.js CDN

For PDF exports, enable `php_gd.dll` in the active XAMPP `php.ini`, then restart Apache.

## Local XAMPP setup

1. Install XAMPP and start **Apache** and **MySQL**.
2. Copy or clone this project into:

   ```text
   C:\xampp4\htdocs\SLEFAS
   ```

3. Open a Command Prompt in the project directory.
4. Install PHP dependencies:

   ```cmd
   composer install
   ```

   Commit `composer.json` and `composer.lock`; do not commit the generated `vendor/` directory.

5. Create a database named `slefas_db`.
6. Import `database/slefas_schema.sql` into the new database.
7. Open:

   ```text
   http://localhost/SLEFAS/
   ```

The local database defaults are:

- Host: `localhost`
- Database: `slefas_db`
- Username: `root`
- Password: empty
- Port: `3306`

These defaults are for local XAMPP development only. Use a dedicated database account and separate credentials in production.

## Import the database schema

### phpMyAdmin

1. Open `http://localhost/phpmyadmin`.
2. Create a database named `slefas_db`.
3. Select `slefas_db`.
4. Open **Import**.
5. Choose `database/slefas_schema.sql`.
6. Run the import.
7. Confirm that the six approved tables exist:
   - `users`
   - `categories`
   - `expenses`
   - `budgets`
   - `notifications`
   - `password_reset_tokens`
8. Confirm that `categories` contains the nine approved expense categories.

The schema file contains table structure and category seed rows only. It does not contain real users, passwords, expenses, budgets, notifications, or reset tokens.

### Command line

```cmd
C:\xampp4\mysql\bin\mysql.exe -uroot -e "CREATE DATABASE slefas_db CHARACTER SET utf8mb4 COLLATE utf8mb4_uca1400_ai_ci"
C:\xampp4\mysql\bin\mysql.exe -uroot slefas_db < C:\xampp4\htdocs\SLEFAS\database\slefas_schema.sql
```

Do not import the schema into a database containing live records unless you have intentionally reviewed the migration and created a backup.

## Environment configuration

The application reads configuration from process environment variables. It does not load `.env` files.

### Database

Optional variables:

```text
SLEFAS_DB_HOST
SLEFAS_DB_NAME
SLEFAS_DB_USERNAME
SLEFAS_DB_PASSWORD
SLEFAS_DB_PORT
```

If the variables are not set, the local XAMPP defaults described above are used.

Set production values in the Apache/service environment and restart Apache. Never commit real database passwords.

### Password-reset email

Password recovery requires SMTP configuration:

```text
SLEFAS_BASE_URL
SLEFAS_SMTP_HOST
SLEFAS_SMTP_PORT
SLEFAS_SMTP_ENCRYPTION
SLEFAS_SMTP_USERNAME
SLEFAS_SMTP_PASSWORD
SLEFAS_SMTP_FROM_EMAIL
SLEFAS_SMTP_FROM_NAME
```

Use TLS or SSL in production. For local testing, an authenticated localhost SMTP service can be used. Never commit SMTP credentials.

## Running the application

1. Start Apache and MySQL in XAMPP.
2. Confirm `database/slefas_schema.sql` has been imported.
3. Open `http://localhost/SLEFAS/`.
4. Register a student account or sign in with an account created in the database.
5. Use the student dashboard for expenses, budgets, analytics, reports, notifications, and profile settings.
6. Sign in with an administrator account to access administrator analytics and reports.

The root URL redirects authenticated students and administrators to their respective dashboards and redirects unauthenticated users to the login page.

## Database backups

The repository contains a clean schema, not live database records. Keep full database backups outside the project and web root.

For a full backup:

```cmd
C:\xampp4\mysql\bin\mysqldump.exe -uroot slefas_db > C:\safe-backups\slefas_db_backup.sql
```

Do not commit full backups. They may contain personal information, password hashes, expenses, budgets, notifications, and reset-token hashes.

See `database/README.md` for phpMyAdmin export, backup, import, and restore instructions.

## Repository safety

- Do not commit `.env` files or credentials.
- Do not commit database backups or SQL files containing live records.
- Do not commit logs, temporary files, certificates, private keys, or local test probes.
- Keep `database/slefas_schema.sql` because it is the safe, reproducible schema.
- Run `composer install` after cloning to restore dependencies from `composer.lock`.

## Current known limitation

PDF report generation requires PHP GD. If `php_gd.dll` is disabled in XAMPP, PDF export will fail even though the SLEFAS logo and PDF HTML are configured. Enable GD and restart Apache.
