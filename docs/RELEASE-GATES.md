# ChronoArchive release gates

The WordPress.org review correction uses stable metadata `2.1.1` and candidate branch `release/2.1.1-rc.1`. The submitted 2.1.0 baseline remains documented in PR #34. Record evidence from the draft pull request head. Earlier runs document development work and have their own distinct commits.

## Candidate checks

| Required result | Evidence |
| --- | --- |
| Reproducible, allowlisted ZIP with a single `chronoarchive/` root, stable metadata and license notices | `Release readiness` and the SHA256 in `Official Plugin Check on WordPress.org ZIP` |
| Official Plugin Check with zero errors and warnings across all default categories on the extracted ZIP | `Official Plugin Check on WordPress.org ZIP` |
| Strict Plugin repo checks for WordPress.org submission | `WordPress.org submission entry gate` |
| PHP syntax and compatibility, JavaScript syntax, package guard tests, and an inventory of direct SQL call sites | `Static checks` |
| Real WordPress/MariaDB coverage of shortcodes, widgets, post visibility, native query restrictions, cache and malformed input | `WordPress integration` |
| HTTP and Chromium navigation with plain and pretty permalinks, settings persistence, and timing for the seven archive modes | Latest WordPress/PHP 8.4 job in `WordPress integration` |
| Network and subsite capabilities, site-specific configuration, historical option fallback and retired CSS | `Multisite security` |
| Upgrade and rollback across the exact 2.1.0 package and the three pinned LAB beta source baselines in isolated installations | `Stable upgrade and rollback` |

Require completed successful jobs on the same candidate SHA. A skipped job or advisory scanner run cannot satisfy a gate. The stable artifact contains the ZIP, SHA256 and commit. Compare the SHA256 with the package reported by the runtime tests.

## Security evidence

All seven archive modes use WordPress query APIs. Grouped archives fetch posts in batches and count unique posts in PHP. Legacy callbacks that rewrite raw SQL fragments must migrate to scoped WordPress query hooks. See the [SQL review](SQL-REVIEW-REQUEST.md) and [repository security policy](../SECURITY.md).

The inherited shortcode, widget and custom CSS paths are covered by source review and defensive input and output assertions. The public CVE-2023-0178 advisory identifies the shortcode boundary. The public CVE-2023-49847 and CVE-2024-33598 descriptions omit the affected fields, so their precise disclosure-specific mapping remains unverified. Keep that limitation in the approval record. See the [source review](FINAL-XSS-AUDIT-2026-11-16.md).

## Maintainer acceptance

Follow the [2.1.1 WordPress.org review, migration and handoff](WPORG-REVIEW-2.1.1.md). The isolated transitions use historical source baselines. The maintainer verifies the actual installed LAB files and a restorable backup before changing the LAB. A human maintainer approves the WordPress.org submission after technical validation and LAB acceptance.
