# Changelog

All notable changes to this project will be documented in this file.

---

## [Unreleased]

### Added
- The registrations table supports filtering by contract sample category across year tabs and filtered exports.
- Customer exports support individual, selected and filtered customers in CSV and XLSX, with customer IDs and separate columns for primary and additional active email addresses.

### Fixed
- Fixed the customer email migration on MySQL and MariaDB. The generated primary marker now uses only deletion status and the primary flag, avoiding the cascading customer foreign key that caused MySQL error 1215 and MariaDB error 1901. The unique index pairs the marker with the customer ID. Interrupted migrations validate existing generated columns and indexes before resuming.
- Added customer email migration regression tests against the CI MySQL service, including partial upgrades, rollback and foreign key cascades.

## [1.5.0] - In development

### Added
- Centralized customer email management with a single primary address, case-insensitive duplicate prevention and safe soft-delete restoration.
- Database integrity constraints for active customer email addresses and primary designations.

### Changed
- Customer email statistics and the customer importer now use related email records; the legacy customer email column is removed by staged migrations.
- Customer email actions and imports enforce customer update/create permissions; imported email columns remain compatible with existing CSV files.

## [1.4.0] - 2026-12-26

### Added
- Added year tabs to the protocol list, based on protocol dates, with the current year selected by default and an all-years view.
- Added an optional protocol-activity year filter to the customer list.
- Added filtered customer and protocol totals and customer email-availability totals to the customer list.

### Fixed
- Fixed the role editor failing while formatting custom permissions.
- Automatic protocol numbering now uses the greatest valid numeric number for each year, including soft-deleted protocols, regardless of record order.

### Security
- Updated locked production PHP and frontend dependencies to address reported advisories without changing declared version constraints.

### Changed
- Replaced the Laravel starter README with Cence-specific application and development information.
- Added a repository, versioning, release, and production deployment workflow.
- Updated the customer email column heading and customer statistics wording in clear Greek.
- Established user-facing terminology and UX guidelines in `AGENTS.md`.

---

## [1.3.0] - 2026-11-27

### Added
- Added server-generated contract overview PDFs using Spatie Laravel PDF with the DOMPDF driver.
- Added an opt-in contract sample category flag to exclude linked protocol lines from laboratory-wide dashboard totals while keeping them in contract calculations.
- Added a dedicated laboratory sample statistics page with date, customer, customer-category, sample-category, and contract-link filters.

### Changed
- Updated CI to validate PHP changes against PHP 8.4, run the PHPUnit suite, install Filament's production CSS dependencies before building frontend assets, and compare release-tag Pint checks with the previous version tag.
- Raised the minimum supported PHP version to 8.4 to match the production runtime and locked dependencies.
- Updated Composer dependencies to address production security advisories.
- Updated npm dependencies within their declared version ranges to resolve frontend build-tool advisories.
- Contract budget summaries now use net forecasts after active revisions consistently across the overview and dashboard.
- The dashboard displays a positive remaining budget or an explicit overrun amount.
- Contract overview widgets now follow the Filament theme setting instead of the operating system color preference.
- Contract overview PDFs use a dedicated Greek-capable, table-based layout and preserve the selected protocol date range.
- Contract overview PDF access requires authentication and the existing contract-view permission.
- Laboratory-wide sample charts omit active protocol lines whose contract sample category is marked for exclusion; protocol records and contract totals remain unchanged.
- Sample statistics report received, valid, and invalid sample counts, monthly intake trends, and distributions by sample category, customer category, and customer, with optional same-period previous-year comparison.
- Qualified registration status and date columns in sample-statistics queries to avoid ambiguous-column errors in category breakdowns.
- Rebuilt the sample statistics presentation with Filament's native stats, charts, and tables, and aligned its navigation group with the existing Laboratory group.
- Tightened the responsive statistics filters, gave category charts full width with data-dependent heights, and suppressed year-over-year comparisons when the filtered prior period has no sample data.
- Fixed chart aspect ratios so monthly trends and category bars render at readable, distinct heights in the browser.
- Clarified that the dashboard's completed-sample count covers valid samples in active contracts across all dates, including categories excluded from laboratory-wide totals. The statistics contract split now recognizes a contract-sample link even when the registration's contract field is blank, and changing a registration's contract clears a sample category that belongs to another contract.
- Moved the dashboard completed-sample definition out of the stat card and into a footnote below the cards.
- Placed sample statistics as an independent item in the Reports navigation group and gave the page its own `view_sample_statistics` permission.
- Ordered the Reports navigation group before System so System remains the final group.
- Prefilled contract overview date filters from contract start through today and added quarter-focused quick periods.
- Kept Filament Shield custom permission keys in snake_case and added an additive migration that copies legacy custom-permission grants and prior statistics access to the canonical permission names.

---

## [1.2.0] - 2026-02-16
- Previous production release; superseded by `v1.3.0`.
