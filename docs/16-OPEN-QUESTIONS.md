# Open Questions and Approvals

These are genuine decisions, not silently assumed requirements. They are grouped by the earliest phase that truly needs them.

## A. Decisions required before Phase 1

1. Which minimum WordPress/PHP versions, database engines, hosting limits, supported browsers, and accessibility baseline must the foundation support?
2. Approve ADR-001 (modular namespaced architecture), ADR-003 (shared result/layout model), and the Phase 1 default public action-based authorization policy.
3. Confirm the initial shortcode names and generator slugs: `[worksheet_generator type="word-scramble"]` and `word-search`.
4. Confirm that no custom tables, membership integrations, quotas, saved worksheets, analytics, or premium themes are Phase 1 dependencies.

## B. Decisions required before specific later phases

1. Before Phase 2/7: paper default (A4/Letter), margins, orientation, fonts, RTL/CJK needs, theme image policy, and worksheet/answer-key file/page arrangement.
2. Before Phase 4: scramble whitespace, punctuation, Unicode normalization, duplicate-line behavior, and exact display of phrases/answers.
3. Before Phase 5: backward directions, diagonal default, width/height bounds, duplicate words, accidental occurrence policy, and treatment of the reference maximum.
4. Before Phase 6: original branding, logo rights, colors, fonts, and approved theme designs.
5. Before Phase 8: which settings are required for the implemented features and the administrator capability model.
6. Before any quota phase: whether worksheet and answer-key downloads share quota, counted operation, retry/re-download policy, guest identity, retention, period boundaries, idempotency, and reservation recovery.
7. Before saved worksheets: ownership, retention, personal-data export/erasure, exact output versioning, and theme snapshots.

## C. Client decisions required before production release

1. Approve the original UI/branding and user-facing copy, supported locales, browser matrix, accessibility target, PDF/print behavior, and launch scope.
2. Confirm the public access model and whether any registered-user or role restrictions are required at launch.
3. Accept the release acceptance criteria, security review, runtime test evidence, performance results, privacy behavior, and support/retention policy.

## D. Optional future commercial decisions

1. Registered-user-only configuration, role restrictions, and membership provider selection.
2. Download quotas and reservation persistence.
3. Saved worksheets, dashboards, analytics, assignments, premium themes, and additional generators.
4. WooCommerce Memberships/Subscriptions, Paid Memberships Pro, MemberPress, ARMember, or custom provider integrations.

## Developer approvals

1. Accept ADR-001 through ADR-005, including no initial tables and a PDF feasibility prototype.
2. Approve the revised MVP boundary, release gates, and effort/uncertainty estimates.
3. Approve the security model: Phase 1 default public policy, server-side endpoint authorization, safe allowlists, no arbitrary PDF resources, and no raw content logging.
4. Approve proposed performance budgets as targets to benchmark, not guarantees.
5. Approve whether REST is the initial transport or whether a shortcode/form transport is preferred while retaining the same application services.

Until answered, record any implementation choice as an explicit proposed default in the decision log and do not present it as confirmed.
