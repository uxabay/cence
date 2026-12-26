# Project Status — Cence

## Release status

- Production release: `v1.3.0` (`85a2b5005ef066d20a05d0e8da2ac9a3c6dcbfd8`), deployed on 2026-11-27.
- The production checkout remains detached at tag `v1.3.0`. `main` and `develop` were synchronized at the release commit when v1.3.0 was deployed.
- Production `APP_VERSION` is `1.3.0`; the release returned HTTP 200 after deployment and the user confirmed the application works normally.
- The production server runs PHP `8.4.28`; PHP `8.2-FPM` is disabled and retained as an installed rollback option. Nginx routes the application to `php8.4-fpm.sock`.
- Release candidate `v1.4.0` is prepared locally on `develop`; its release commits remain local and pending review. It has not been published or deployed; production remains on `v1.3.0` and `APP_VERSION=1.3.0`.
- The v1.4.0 diff includes targeted security dependency updates and a Filament Shield callback correction. It contains no database migrations or schema changes, no `.env` or runtime configuration changes, and no changes to existing permission keys or grants. No database migration or production permission update is expected for this release.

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

The v1.4.0 candidate keeps the existing Resource permission-key pattern. The Shield callback now leaves custom permission keys to Shield's default formatter when its `affix` argument is null, so opening the role editor does not raise a type error. No permission migration or production grant changes are required.

## Local review environment

- Local application URL: `http://cence.local`.
- The local `.env` currently points to the anonymized `cence_review` database.
- The original local `cence` database remains separate and unchanged.
- The review database preserves contract relationships, sample counts, dates, and amounts while replacing customer, user, and protocol identifiers.

## Production runtime and release dependencies

- Environment: `production`.
- PHP: `8.4.28` (confirmed by the server System Info after the PHP runtime upgrade).
- Production currently runs Laravel `12.74.0` and Filament `4.17.0` from v1.3.0. The v1.4.0 candidate locks Laravel `12.78.0` and the Filament 4 packages at `4.17.6`.
- Database: MySQL.
- Timezone: `Europe/Athens`.

The v1.4.0 candidate also updates the affected Symfony, Guzzle, CommonMark, Nette, OpenSpout, Eloquent Power Joins, Carbon, and Axios packages within the existing declared constraints. Composer and npm audits report no advisories for the candidate lockfiles. Composer's PHP platform check confirms that locked packages permit the production PHP `8.4.28` target.

## Git and release workflow

See [Git, versioning, release, and deployment workflow](GIT_WORKFLOW.md). Production deploys a verified tag, never a branch.

The CI runs for `main`, `develop`, and tag `v1.3.0` passed. The release used Composer production dependencies and npm dependencies with no known security advisories at the time of release.
