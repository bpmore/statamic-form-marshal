# Changes

## 1.0.0

- Limited custom rule packs to Pro and kept the bundled field rules available in Free.
- Added a report reminder for short custom visitor messages.

- Added Pro previews, exact-count confirmation and queued redaction and deletion of stored submissions.
- Added a metadata-only CSV and recent value-hit totals in the report.
- Added opt-in retention by form and site with a purge dry run.

- Added Pro acknowledgements for high-risk personal information and expiring exceptions for health information forms.
- Added approval history, fields that need review, and expiry notices for approvers.
- Updated the scan command to fail when a health information form lacks a valid exception.

- Added server-side blocking and a public form status tag.
- Added Pro value rejection, redaction and metadata-only incident logging.

- Added a read-only Statamic report, per-site submission counts, editor findings and a configurable Control Panel notice.
- Added the Statamic scan command and a rebuildable verdict cache.

- Extracted the shared field classifier and nine value detectors from Form Marshal for WordPress 0.8.0.
- Added local YAML and JSON policy files with vocabulary, risk levels, medical record patterns and settings.
- Recorded reproducible WordPress results for 41 synthetic forms.
