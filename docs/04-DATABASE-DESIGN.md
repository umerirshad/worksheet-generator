# Database Design

## Default persistence rule

Initial previews, regenerations, guest inputs, and PDFs are temporary and create no database record. WordPress options/settings APIs store configuration. Existing WordPress users are reused; no parallel account table is proposed.

## Table evaluation

| Candidate | Recommendation | Reason |
|---|---|---|
| `{prefix}wsg_worksheets` | Defer until saved worksheets are approved | A custom table is appropriate for immutable/reopenable puzzle artifacts, but unnecessary for the public MVP. Posts/meta would add editorial behavior and complex serialized state. |
| `{prefix}wsg_usage` | Defer until quotas are approved | A narrow custom ledger supports atomic counters and period indexes better than user meta/options. |
| `{prefix}wsg_activity_logs` | Do not create initially | Logs risk personal-data accumulation and are not required for core generation. Use redacted transient/application logging; add a table only for an approved audit requirement. |
| `{prefix}wsg_reservations` | Not initially; re-evaluate with quotas | A reservation table is needed only if quotas are reserved before potentially long PDF work and cannot be represented safely in usage rows. |

## Saved worksheet design (future phase, proposed)

If approved, use `{prefix}wsg_worksheets` with dynamic prefix and a migration version:

| Column | Type/role |
|---|---|
| `id` | `BIGINT UNSIGNED` primary key |
| `user_id` | `BIGINT UNSIGNED` indexed owner; guests not persisted by default |
| `generator_type` | short sanitized slug, indexed |
| `title` | bounded text |
| `input_json` | long text containing validated original input only |
| `settings_json` | long text, validated settings |
| `result_json` | long text containing exact output, answers, coordinates |
| `theme_snapshot_json` | long text snapshot of used theme settings |
| `schema_version` / `algorithm_version` | bounded version strings |
| `created_at` / `modified_at` | UTC `DATETIME`, indexed as needed |

The owner plus ID query is the primary access pattern; add `(user_id, modified_at)` and `(generator_type, modified_at)` only when measured queries require them. No public ID alone may authorize access. Store exact generated output and algorithm/schema versions so reopening never regenerates a different puzzle. Snapshot theme configuration so deleting or changing a theme does not alter a saved worksheet; optionally mark the theme unavailable for future edits.

## Usage design (future phase, proposed)

Prefer a counter/ledger plus reservation state only after quota semantics are approved. A row should identify a privacy-conscious subject key, generator scope, quota period key, operation type, idempotency key, reservation status, consumed count, expiry, and timestamps, with a unique key sufficient for atomic conflict-safe reservation. Authorization must precede reservation. Transactions/row locks or an equivalent atomic database operation must prevent check-then-increment races. Recovery must release expired pending reservations and preserve finalized operations. Do not store raw IP addresses by default. Guest identifiers need an approved privacy/retention design and are inherently weaker than authenticated user IDs. Do not create these tables for Phase 0 or the initial public release.

## Migrations and deletion

Use `$wpdb->prefix`, `$wpdb->prepare()`, and a stored schema version. `dbDelta()` is useful but has strict SQL formatting and does not safely express every index/constraint change; test every migration on supported MySQL/MariaDB versions and write explicit follow-up migrations where needed. Deletion must cover user erasure, saved content, quota records, temporary files, and options according to retention. Register WordPress personal-data exporter/eraser callbacks if personal data is stored.

## Query, cache, and privacy rules

No database write on preview/regenerate in the MVP. Never cache a response containing another user's result or protected PDF. Avoid storing student names; if a teacher includes them in input, treat content as potentially personal data and delete it under the approved policy.
