# SLEFAS database schema and backup guide

## Files

- `slefas_schema.sql` contains the approved SLEFAS table structure and the nine approved expense categories.
- The schema file contains no student accounts, passwords, personal expenses, budgets, notifications, or reset tokens.
- The schema file is intended for a fresh empty database. It does not delete or overwrite existing tables.

## Current XAMPP environment

The live database is `slefas_db` and the current XAMPP environment uses MariaDB 10.11.20. The schema uses InnoDB, `utf8mb4`, and the live database collation `utf8mb4_uca1400_ai_ci`.

## Export the live database with phpMyAdmin

1. Open `http://localhost/phpmyadmin`.
2. Select `slefas_db`.
3. Open the **Export** tab.
4. Choose **Custom**.
5. In **Format**, choose **SQL**.
6. For a schema-only export, select **Structure** and disable **Data**.
7. Use `CREATE TABLE` and `CREATE DATABASE` as required by your target environment.
8. Export and save the file outside the public web directory, for example in a private backup folder.

The repository's `slefas_schema.sql` is a clean, data-free schema reference. It is not a substitute for a full backup containing live application data.

## Back up the live database

### phpMyAdmin full backup

1. Open `http://localhost/phpmyadmin`.
2. Select `slefas_db`.
3. Open **Export**.
4. Choose **Custom** and **SQL**.
5. Include both **Structure** and **Data**.
6. Enable `CREATE TABLE` and `INSERT` statements.
7. Export the file.
8. Store it outside the web root and protect it because it can contain personal information and password hashes.

For a full backup, name the file with a date and time, for example `slefas_db_2026-12-24_1610.sql`.

### Command-line backup

The XAMPP MySQL client can be used from Command Prompt:

```cmd
C:\xampp4\mysql\bin\mysqldump.exe -uroot slefas_db > C:\safe-backups\slefas_db_2026-12-24_1610.sql
```

If the database account has a password, provide it through a secure prompt or a protected MySQL option file. Do not place database passwords in repository files or documentation.

## Import the schema into a fresh database

### phpMyAdmin

1. Open `http://localhost/phpmyadmin`.
2. Create a new empty database, for example `slefas_schema_test`.
3. Select the database and open **Import**.
4. Choose `database/slefas_schema.sql`.
5. Keep the SQL format and start the import.
6. Confirm that the six tables exist and that `categories` contains exactly nine rows.

### Command line

Create the database first, then import the schema:

```cmd
C:\xampp4\mysql\bin\mysql.exe -uroot -e "CREATE DATABASE slefas_schema_test CHARACTER SET utf8mb4 COLLATE utf8mb4_uca1400_ai_ci"
C:\xampp4\mysql\bin\mysql.exe -uroot slefas_schema_test < C:\xampp4\htdocs\SLEFAS\database\slefas_schema.sql
```

The schema file intentionally does not select or create a database. This lets it be imported into any fresh database name.

## Restore a full database backup

1. Confirm that the target database is the intended database.
2. Create a fresh empty database if the current database must not be overwritten.
3. In phpMyAdmin, select the target database and open **Import**.
4. Choose the full SQL backup file and run the import.
5. Verify the table count, application accounts, and a known recent record.

For a command-line restore into a fresh database:

```cmd
C:\xampp4\mysql\bin\mysql.exe -uroot -e "CREATE DATABASE slefas_db_restore CHARACTER SET utf8mb4 COLLATE utf8mb4_uca1400_ai_ci"
C:\xampp4\mysql\bin\mysql.exe -uroot slefas_db_restore < C:\safe-backups\slefas_db_2026-12-24_1610.sql
```

Restore only after confirming the target database and backup file. A full backup may contain sensitive student data and password hashes.

## Schema export versus full database backup

- A **schema export** contains table definitions, keys, constraints, indexes, generated columns, and often seed/configuration rows. It does not contain live student records.
- A **full database backup** contains the schema plus all live table data. It can contain personal information, password hashes, expenses, budgets, notifications, and reset-token hashes.
- Use `slefas_schema.sql` to reproduce the approved structure on a fresh database.
- Use a full database backup to restore the application to a known point in time.

## Testing the schema

Create a separate empty database and import the exact schema file. Confirm:

- `users`, `categories`, `expenses`, `budgets`, `notifications`, and `password_reset_tokens` exist.
- `categories` contains the nine approved rows.
- `expenses.total_amount` is a stored generated column.
- Foreign keys and check constraints exist.
- The `budgets` unique key is `(user_id, budget_month)`.
- The `notifications` unique key is `(user_id, notification_type, scheduled_for)`.

Do not point the test import at the live `slefas_db` database.
