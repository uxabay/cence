# Project Status — Cence

## Release status

- Current production version and latest published release: `v1.4.0` (`0cbea4997eb25a50171bdc1d3fa495af2556d18f`), published on 2026-12-26 and deployed on 2026-12-29; production `APP_VERSION` is `1.4.0`. CI runs #46, #47, and #48 passed for its release commit.
- Current development target: `v1.5.0` on `develop`.
- The registrations table supports filtering by contract sample category across year tabs and filtered exports.
- Customer exports support individual, selected and filtered customers in CSV and XLSX, with customer IDs and separate columns for primary and additional active email addresses.
  - Locally, run the queue worker as the PHP-FPM user (`www-data`) so both processes can access export files. The operator confirmed a new export completed without manual permission changes.
  - Before deployment, verify the production worker configuration and confirm that the worker and PHP-FPM can both access the export directory.
- The production checkout is detached at tag `v1.4.0`. At release, `main` and `develop` were aligned at the release commit.
- Deployment completed from the approved release tag; the previous production version was `v1.3.0`. A compressed database backup was downloaded and passed its integrity check before the update. The backup has not been test-restored, and no rollback was needed.
- The deployment installed PHP dependencies from the lock file and updated 54 PHP packages without adding or removing packages. Platform requirements passed. Filament assets were published, `npm ci` and `npm run build` succeeded, and NPM reported zero vulnerabilities. No database migrations were required. `APP_VERSION` was updated to `1.4.0`, Laravel and Filament caches were rebuilt, and maintenance mode was disabled.
- Manual functional checks passed, no new Laravel log errors were found, and the production server had no modified tracked files after deployment.
- PHP 8.2-FPM is disabled and retained as an installed rollback option. Nginx routes the application to `php8.4-fpm.sock`.
- After the v1.3.0 deployment, the endpoint returned HTTP 200 and the user confirmed the application worked normally.
- The v1.4.0 release contains targeted security dependency updates and a Filament Shield callback correction. It included no database migrations or schema changes, tracked environment or runtime configuration changes, or changes to existing permission keys or grants. No database migration or production permission update was required for this release.

## Current development

Customer Contact Management is implemented on `develop` as the first v1.5.0 phase. The related email table is authoritative; detailed behavior and migration checks are documented below. Microsoft 365 integration and email sending remain outside this phase.

## Application purpose

Cence records laboratory sample protocols and their optional links to contracts. Contract progress is calculated from active protocol entries linked to contract sample lines. A physical sample assigned to multiple contract categories is represented by separate protocol entries, which may share a protocol number.

## Current functional work

The protocol list has tabs for each year present in protocol dates, plus the current year even when it has no records, and an “Όλα” tab. Year tabs filter by the protocol date and combine with the table filters, including contract, date range, and soft-deleted records. The existing exports use the active table query for all-record exports and the selected records for bulk exports.

Automatic protocol numbering is independent by year and advances from the greatest valid numeric protocol number, including soft-deleted protocols. Manually entered protocol numbers and duplicate numbers remain supported.

The contract overview now shows responsive contract totals, compact per-category totals, sample and financial balances or overruns, and a server-generated PDF using Spatie Laravel PDF with DOMPDF. Forecast totals use active revisions. Visible date filters apply to protocol actuals; the forecast remains the full contract forecast. The PDF uses a dedicated table-based Greek layout, opens inline in a new tab, preserves the selected date range, and is protected by the contract-view permission.

Contract overview date filters default to the contract start date through today. Quick periods include the current quarter, previous quarter, trailing four quarters, and year to date; blank date inputs reset to the corresponding default instead of remaining empty.

Contract sample categories now have an opt-in “exclude from laboratory totals” flag. Active protocol lines for flagged categories remain visible and continue to count toward contract progress and costs, but are excluded from the dashboard's laboratory-wide sample charts. The migration defaults the flag to false so existing data keeps its current totals until categories are explicitly configured.

The dedicated “Στατιστικά Δειγμάτων” page presents laboratory sample volumes without financial data as an independent item in the “Αναφορές” navigation group. Navigation groups appear in the order Συμβάσεις, Εργαστήριο, Αναφορές, Σύστημα, keeping System last. It uses Filament's native stats overview, chart, and table widgets. It defaults to year-to-date and supports date, customer, customer-category, laboratory-sample-category, and contract-link filters. It compares the selected period with the corresponding period one year earlier when filtered prior-period sample data exists, and shows monthly trends and distributions by sample category, customer category, and customer. Chart aspect ratios provide readable chart heights, with taller horizontal category charts than the monthly trend. Counts distinguish received, valid, and invalid samples; flagged contract-category protocol lines are excluded from these laboratory totals. Access uses the dedicated `view_sample_statistics` permission. The compact five-week charts remain on the main dashboard.

The main dashboard's completed-sample metric is a separate contract-progress figure: valid samples linked to active contracts, across all dates, including contract categories excluded from laboratory-wide totals. Its definition appears in a footnote below the dashboard cards. The statistics page is date-filtered and excludes those flagged categories from laboratory-wide totals. Its contract split treats a registration as contract-linked when either its contract or its contract-sample category is set. The registration form clears a category link when the selected contract changes and the category belongs to a different contract.

Filament Shield custom permission keys use snake_case to match the authorization checks in the application. The permission migration copies assignments from legacy PascalCase custom permissions to the canonical snake_case permissions, without deleting the legacy rows. It also copies any grants of the old shared `view_dashboard` permission to `view_sample_statistics`. Both v1.3.0 migrations ran successfully in production after the database backup. The permission grant-copy operations run in a database transaction and clear Spatie's permission cache after completion; the separate schema migration adds the category flag with a false default, so existing categories remain included. See the [deployment guide](GIT_WORKFLOW.md#production-deployment) for future release steps.

The v1.4.0 release keeps the existing Resource permission-key pattern. The Shield callback now leaves custom permission keys to Shield's default formatter when its `affix` argument is null, so opening the role editor does not raise a type error. No permission migration or production grant changes are required.

## Local review environment

- Local application URL: `http://cence.local`.
- The local `.env` currently points to the anonymized `cence_review` database.
- The original local `cence` database remains separate and unchanged.
- The review database preserves contract relationships, sample counts, dates, and amounts while replacing customer, user, and protocol identifiers.

## Customer email management (v1.5.0 development)

`lab_customer_emails` is the source of truth. Active addresses are trimmed, compared case-insensitively, and unique per customer; an active customer email set has exactly one primary. The first active address becomes primary. Deleting the primary promotes the lowest-ID remaining active address. Restoring a duplicate active address is rejected; restoration is primary only when no active primary exists. Shared addresses across customers are allowed. Email bulk delete/restore is unavailable.

The customer form no longer accepts a legacy email field. Customer detail and list views display the active primary address, while list statistics count customers with at least one active related address. The email relation manager retains its individual create, edit, archive, and restore actions with customer update authorization. The existing CSV primary and secondary email columns remain available; blank inputs leave existing addresses intact, repeated imports do not create duplicates, and each row's customer and email changes share a transaction. Import creation and name-matched updates require the corresponding customer permission. The import format and other customer fields remain unchanged.

Migration order backfills legacy primary values, adds generated active-email/primary uniqueness keys, then drops `lab_customers.email_primary`. The backfill checks all related addresses, including archived ones, and all legacy values before writing. It stops on malformed addresses, active duplicates, multiple active primaries, or a conflict between existing and legacy primary addresses. An active set without a primary is repaired using the legacy match or lowest-ID active address. Existing addresses are trimmed without changing letter casing, and archived rows remain archived. Indexes enforce at most one active primary and no duplicate active address per customer; application transactions and customer row locks enforce the required primary. SQLite uses virtual generated columns. MySQL and MariaDB use stored generated columns.

The original `120100` migration generated `active_primary_customer_id` from `lab_customer_id`, a foreign key with `ON UPDATE CASCADE`. MySQL rejected the definition with error 1215 in three CI runs. MariaDB reported error 1901. The corrected migration generates `active_primary_key` as 1 for an active primary and NULL otherwise. The unique index `lab_customer_emails_one_primary` covers `(lab_customer_id, active_primary_key)`. The normalized `active_email_key` and `lab_customer_emails_active_unique` still enforce uniqueness per customer. Each schema change runs separately. A retry checks existing column types, nullability, expressions, generation modes and email collation, plus index uniqueness, column order and full key coverage. Incompatible definitions stop the migration before further changes.

Disposable SQLite 3.46.1, MariaDB 11.8.6 and MySQL 8.4.13 checks covered the 41-migration chain, populated upgrades, retries after each of four schema changes in both directions, conflicting definitions, active and archived addresses, row preservation and foreign key cascades. The CI workflow now runs the email migration suite in isolated MySQL databases alongside the full SQLite suite. The updated workflow still requires a CI run.

### Recovery of the local review database

The reported `cence_review` state is partial. The backfill completed, `active_email_key` was added, and the original primary column failed. Verify the current state before applying the correction.

1. With approval, stop writes and verify a restorable backup. Check the target connection, migration history, table definitions and indexes. Confirm that `120000` is recorded, `120100` and `120200` are pending, `lab_customers.email_primary` exists and only `active_email_key` has been added. Check the original foreign keys, active and archived row counts, legacy matches, duplicates and primary counts. Stop for review if the state differs.
2. Run only the corrected migration with `php artisan migrate --path=database/migrations/2026_12_30_120100_add_customer_email_integrity_columns.php`. Verify its history entry, both generated columns and composite unique indexes, the foreign keys and preserved rows. The migration reuses a compatible email key. Avoid manual column removal and migration history edits.
3. Review the results before separately authorizing `120200`. Dropping `email_primary` permanently removes its values. Recreating the column cannot recover them. Retain the verified backup and check the resulting email counts and primary addresses after the drop.

Before production migration, verify production email rows and resolve reported conflicts, then take and verify a database backup. Apply all three migrations in order during the maintenance window and verify customer email counts and primary addresses before reopening the application. The local `cence_review` database had zero nonblank legacy values, zero active related addresses, and one archived related address when checked on 2026-12-30; this is not production evidence. Production data remains unverified. Rollback after the column-drop migration cannot restore legacy values; use a verified pre-migration backup or a separately reviewed forward migration. Do not rely on the generated `down()` migration to recover lost legacy values.

An isolated MariaDB 11.8.6 concurrency check used two independent PHP processes for each competing operation. Both processes waited while a third connection held the customer row lock. Concurrent attempts to add the same address left one active address and one primary; concurrent primary selections both completed and left exactly one active primary. The disposable database and temporary state were removed. Automated lifecycle coverage confirms the existing Spatie `lab.customer_email` activity events and authenticated actor for creation, primary changes, archiving, and restoration; restoration also records the primary-flag update when applicable.

## Production runtime and release dependencies

- Environment: `production`.
- PHP: `8.4.28` (confirmed by the server System Info after the PHP runtime upgrade).
- Laravel: `12.78.0`.
- Filament: `4.17.6`.
- Livewire: `3.8.15`.
- Filament Shield: `4.3.1`.
- Deployment tooling: Node.js `20.20.0`, npm `10.8.2`, and Composer `2.9.3`.
- Database: MySQL.
- Timezone: `Europe/Athens`.

The v1.4.0 release also updates the affected Symfony, Guzzle, CommonMark, Nette, OpenSpout, Eloquent Power Joins, Carbon, and Axios packages within the existing declared constraints. Composer and npm audits reported no advisories for the release lockfiles. Composer's PHP platform check confirms that locked packages permit the production PHP `8.4.28` target.

## Git and release workflow

See [Git, versioning, release, and deployment workflow](GIT_WORKFLOW.md). Production deploys a verified tag, never a branch.

The CI runs #46, #47, and #48 for the v1.4.0 release commit passed. The release used Composer production dependencies and npm dependencies with no known security advisories at the time of release.
