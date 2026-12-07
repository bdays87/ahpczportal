# Migrating the live database safely

Do NOT run a bare `php artisan migrate` on live. Run only the migrations below, one at a time,
in this order. Each command touches only its own file.

Back up the database first (cPanel > phpMyAdmin > Export, or `mysqldump`).

To preview the SQL of any step without changing anything, add `--pretend`:
`php artisan migrate --path=database/migrations/<file>.php --pretend`

| # | File | What it does |
|---|------|--------------|
| 1 | `2026_10_29_000001_add_renewal_window_to_applicationsessions_table.php` | Renewal window columns on sessions |
| 2 | `2026_10_29_000002_change_renewal_window_to_dates_on_applicationsessions.php` | Changes them to dates |
| 3 | `2026_11_16_000001_create_practitionermachines_table.php` | NEW table `practitionermachines` |
| 4 | `2026_11_16_000002_add_machines_submodule.php` | Adds the "Machines" menu row |
| 5 | `2026_11_16_000003_create_accreditations_tables.php` | NEW tables `accreditations`, `accreditationlevels`; adds 2 nullable columns to `otherapplicationinstaccreditations`; adds "Accreditations" menu row |
| 6 | `2026_11_16_000004_create_invoice_sequences_table.php` | NEW table `invoice_sequences` (counter for invoice numbers) |
| 7 | `2026_11_21_000001_create_whatsapp_tables.php` | NEW tables `whatsapp_links`, `whatsapp_sessions`, `whatsapp_messages` (WhatsApp bot) |
| 8 | `2026_11_23_000001_create_audit_logs_table.php` | NEW table `audit_logs` (who changed what, with the old record) and the "Audit log" menu row |
| 9 | `2026_11_23_000002_add_username_to_users_table.php` | Adds an optional, unique `username` column to `users` (staff can sign in with it) |

Skip any step whose table/columns already exist on live (check with `php artisan migrate:status`;
steps 1-2 may already have been run).

```
php artisan migrate --path=database/migrations/2026_10_29_000001_add_renewal_window_to_applicationsessions_table.php --force
php artisan migrate --path=database/migrations/2026_10_29_000002_change_renewal_window_to_dates_on_applicationsessions.php --force
php artisan migrate --path=database/migrations/2026_11_16_000001_create_practitionermachines_table.php --force
php artisan migrate --path=database/migrations/2026_11_16_000002_add_machines_submodule.php --force
php artisan migrate --path=database/migrations/2026_11_16_000003_create_accreditations_tables.php --force
php artisan migrate --path=database/migrations/2026_11_16_000004_create_invoice_sequences_table.php --force
php artisan migrate --path=database/migrations/2026_11_21_000001_create_whatsapp_tables.php --force
php artisan migrate --path=database/migrations/2026_11_23_000001_create_audit_logs_table.php --force
php artisan migrate --path=database/migrations/2026_11_23_000002_add_username_to_users_table.php --force
php artisan migrate --path=database/migrations/2026_11_30_000001_add_sage_sync_fields_to_receipts.php --force
php artisan migrate --path=database/migrations/2026_11_30_000002_add_institution_to_practitionermachines.php --force
php artisan migrate --path=database/migrations/2026_11_30_000003_add_sagesync_submodule.php --force
php artisan migrate --path=database/migrations/2026_11_30_000004_add_financereports_submodule.php --force
php artisan migrate --path=database/migrations/2026_12_01_000001_add_transactions_to_customer_sage_statements.php --force
php artisan migrate --path=database/migrations/2026_12_02_000001_create_activity_tracking_tables.php --force
php artisan migrate --path=database/migrations/2026_12_02_000002_add_regnumbers_submodule.php --force
php artisan migrate --path=database/migrations/2026_12_02_000003_create_data_cleanup.php --force
php artisan migrate --path=database/migrations/2026_12_03_000001_create_sage_item_codes.php --force
```

Step 15 (`2026_12_02_000001_create_activity_tracking_tables.php`) creates `login_histories` and `page_visits`, adds
`login_history_id`, `device` and `location` to `audit_logs`, and adds the "Login history" and "Finance Audit" menu items.
It needs step 8. Optional `.env` settings (run `php artisan config:cache` after changing them):

```
SESSION_IDLE_MINUTES=15            # sign out after this many minutes without activity; 0 = off
TRACK_BROWSER_LOCATION=true        # ask the user's browser for its position (needs https)
GEOIP_URL=                         # town and country from the IP, e.g. https://ipwho.is/{ip}
                                   # (each user's public IP address is then sent to that service)
AUDIT_TIMEZONE=Africa/Harare
OFFICE_HOURS_FROM=7
OFFICE_HOURS_TO=18
TRUSTED_PROXIES=                   # only if a proxy or Cloudflare sits in front of the site
```

Step 14 (`2026_12_01_000001_add_transactions_to_customer_sage_statements.php`) powers the "Sage Statement" tab on the
customer profile and "My statement": `customer_sage_statements` keeps one row per Sage account (not per customer)
and gains columns for the request and the transaction lines. Update the connector on the office server too.
To print the council's address on receipts and statements, set `APP_CONTACT_ADDRESS` (and `APP_POBOX`) in `.env`.

Step 13 (`2026_11_30_000004_add_financereports_submodule.php`) adds the "Finance Reports" menu item
(page `/financereports`): receipts issued, payments received, unpaid invoices and customer statements.

Step 12 (`2026_11_30_000003_add_sagesync_submodule.php`) adds the "Sage Sync" menu item (page `/sagesync`),
where staff see whether the connector is connected, what has reached Sage, and send or retry records.

Step 11 (`2026_11_30_000002_add_institution_to_practitionermachines.php`) lets machines be recorded on an
institution: it adds a nullable `institution_import_id` column to `practitionermachines` and makes
`customer_id` optional there. It needs step 3 first. Run it straight after pulling the code, because the
Data management > Institutions list fails without that column.

Step 10 (`2026_11_30_000001_add_sage_sync_fields_to_receipts.php`) adds four nullable columns to `receipts`
so receipts can be tracked when they are posted to Sage (`GET /api/connector/receipts/pending`).

Do step 8 before the new code goes live: once the code is deployed, every change tries to write to `audit_logs`
(if the table is missing the change still goes through, but nothing is recorded and the error is logged).
Step 9 must be done before anyone signs in: the new login looks users up by `username`.

After deploying, staff can set their username under Users (or their own Profile settings). Practitioners sign in with
their registration number or email. The audit log starts empty and records from the moment of deployment.
To switch auditing off in an emergency, set `AUDIT_ENABLED=false` in `.env` and run `php artisan config:cache`.

Then:
```
php artisan config:clear && php artisan config:cache
php artisan route:clear && php artisan view:clear
```

## Invoice numbers (separate decision, changes existing data)

Only after step 6, and only when you are ready to renumber every invoice to `INV20261114` + 1, 2, 3...

```
php artisan invoices:renumber --dry-run     # preview, changes nothing
php artisan invoices:renumber               # applies; saves old->new CSV in storage/logs
```

Until you run it, new invoices already get `INV20261114` + the next number from the counter
(the counter starts at 1 and will collide in meaning with old numbers, so run the renumber soon
after step 6).

## Sage connector settings in the live `.env`

```
SAGE_CONNECTOR_ENABLED=true
SAGE_CONNECTOR_API_KEY=<same value as Portal:ApiKey in the connector's appsettings.Production.json>
```

## Certificate serial numbers

```
php artisan migrate --path=database/migrations/2026_12_04_000001_create_certificate_sequences.php --force
```

Certificates are now numbered 000001, 000002 ... and the count starts again every year. One series is shared by all certificates. Certificates already issued keep their numbers.

```
php artisan migrate --path=database/migrations/2026_12_04_000002_heal_student_profession_status.php --force
```

Puts approved students who were left on a waiting status back to APPROVED so they can go to Sage.

## Council release, CPD minimum and certificate changes

    php artisan migrate --path=database/migrations/2026_12_05_000001_council_release_of_practising_certificates.php --force
    php artisan view:clear

Then, on the Roles page, give the Council role the "Council release" permissions (councilrelease.access and councilrelease.approve).
Optional .env settings: CERTIFICATE_COUNCIL_RELEASE=true, CPD_MINIMUM_POINTS=25.

## Certificate downloads and Council release of registration certificates

    php artisan migrate --path=database/migrations/2026_12_06_000001_certificate_downloads_and_release.php --force
    php artisan view:clear

Give the right roles `certificatesettings.access` / `certificatesettings.modify` (Settings > Certificate downloads) and keep `councilrelease.*` for the Council. Set the free downloads, reprint fees and currency on that page. Optionally add a Sage item for "Certificate reprint" on the Sage items page.

## Subscription wording, conditions import, condition correction

    composer install --no-dev
    php artisan migrate --path=database/migrations/2026_12_07_000001_rename_renewal_to_subscription.php --force
    php artisan migrate --path=database/migrations/2026_12_07_000002_certificate_condition_override.php --force
    php artisan view:clear

The Excel conditions import needs the new phpoffice/phpspreadsheet package, so run composer install on live.

## Sage items menu and permissions

```
php artisan migrate --force --path=database/migrations/2026_12_07_000003_sageitems_submodule_permissions.php
php artisan permission:cache-reset
```

## Import and export

```
php artisan migrate --force --path=database/migrations/2026_12_07_000004_dataexchange_submodule.php
php artisan permission:cache-reset
php artisan config:clear
php artisan route:clear
php artisan view:clear
```

Company details printed on exports are in config/company.php (or COMPANY_* in .env).
