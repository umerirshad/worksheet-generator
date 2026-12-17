# Worksheet Generator — Codex Instructions

## Scope

This repository is the `worksheet-generator` WordPress plugin. The current authorized work is Phase 1 foundation implementation on `feature/plugin-foundation`; later phases remain blocked. Before any implementation, read `README.md`, `CODEX_HANDOVER.md` when present, the relevant documents in `docs/`, and this file. Use [the decision log](docs/15-DECISION-LOG.md) and [open questions](docs/16-OPEN-QUESTIONS.md) as the authority for unresolved choices.

## Architectural boundaries

- Keep the `wsg_` prefix for PHP symbols, hooks, options, REST namespaces, database tables, and browser-facing identifiers unless a documented exception is approved.
- Use namespaced PHP classes, a small composition root, and PSR-4-style autoloading when implementation begins. Do not add a framework or mandatory membership integration without approval.
- Keep generator algorithms, validation, rendering/layout, authorization, quota accounting, and WordPress adapters separately testable.
- Keep preview and PDF output driven by one validated layout model. Never trust browser-generated puzzle data for a protected endpoint.
- Use dynamic `$wpdb->prefix`; never hard-code a table prefix.

## Security and privacy

- Validate and normalize every request value, then escape at the output context.
- Use nonces for CSRF mitigation and capabilities/centralized policy checks for authorization. A nonce is never permission.
- Every REST route has an explicit `permission_callback`; protected downloads authorize ownership and policy on the server.
- Use prepared SQL, bounded input sizes, bounded algorithm attempts, safe temporary files, and allowlisted fonts/themes/assets. Never permit arbitrary HTML, SVG, local paths, or remote URLs in PDF generation.
- Avoid storing worksheet content, IP addresses, or personal information unless an approved feature requires it. Plan WordPress personal-data exporter/eraser support before persistence.

## Naming and code standards

Use WordPress Coding Standards, strict comparisons, guard clauses, translatable strings, PHPDoc for non-trivial logic, and focused classes. Public identifiers use `wsg_`; generator identifiers use stable slugs such as `word-scramble` and `word-search`. Do not introduce global CSS selectors or unscoped JavaScript events.

## Workflow and testing

- Inspect the base diff and current Git status before editing. Preserve unrelated work.
- Implement only the explicitly approved roadmap phase. Do not refactor unrelated code or begin the next phase automatically.
- Add or update tests and documentation in the same phase. Run static, unit, integration, REST/security, browser, PDF, accessibility, and performance checks appropriate to the change.
- Record actual commands and results; never fabricate a pass. Unrun cases remain `NOT RUN`.
- No automatic commits, pushes, branches, dependency installation, database changes, activation/deactivation, or destructive operations.

## Mandatory session and phase workflow

- At the beginning of every Codex session, read `AGENTS.md`, `CODEX_HANDOVER.md`, the relevant technical documentation, and the current Git status. Reconcile the documented state with the repository before making changes.
- Remain in the explicitly authorized phase. Never automatically begin the next phase, even when the current phase appears complete.
- Update `CODEX_HANDOVER.md` after every phase and after every significant implementation milestone, runtime test, bug fix, architecture change, Git commit, branch change, pull-request merge, unresolved blocker, or explicit session-closure request.
- Before reporting a phase complete, verify that the handover reflects the latest repository state. Distinguish implementation completed, runtime testing completed, and phase fully approved.
- If work is interrupted, record partial progress and exact remaining tasks. At the end of every phase report, explicitly state whether `CODEX_HANDOVER.md` was updated.
- Keep the handover concise and current; replace obsolete state instead of accumulating conversation history.

## Handover minimum contents

Every handover must contain: current phase and task; completed phases; implementation summary; created/modified files; architecture decisions; database changes; dependencies added/removed; executed tests and actual results; pending tests; known issues; outstanding decisions; current branch; latest verified commit hash; working-tree status; next recommended task; and exact session-recovery instructions.

`CODEX_HANDOVER.md` is a local-only working document. It is excluded through `.git/info/exclude` and must never be staged, committed, or force-added. Verify the exclusion before reporting it. Never mark a test passed without actual execution and verification.

## Documentation and handover

Update the authoritative document when a decision changes, then update traceability, tests, roadmap, and `CODEX_HANDOVER.md`. Keep the handover concise: current phase, completed work, decisions, open questions, modified files, tests, risks, and exact next task. A new session should read the handover first, verify Git status, then inspect only the documents relevant to the requested phase.

If `CODEX_HANDOVER.md` is absent in a fresh clone, do not treat that as evidence that work was never done. Reconcile current Git status and history, existing implementation, permanent `README.md`/`docs/` documentation, and existing test evidence. Reconstruct only verified facts. Establish the local-only exclusion with `git check-ignore -v CODEX_HANDOVER.md` and add `/CODEX_HANDOVER.md` only to that clone's `.git/info/exclude` if needed; never alter tracked files, fabricate history, or claim unverified tests.

## Current Phase 1 boundary

Phase 1 implementation is authorized only on `feature/plugin-foundation`: bootstrap, lightweight namespace autoloading, lifecycle guards, registry placeholders, shortcode integration, scoped placeholder CSS, conditional asset registration/loading, centralized default-public authorization policy, and related documentation/tests. Do not implement generator algorithms/forms, PDF/SVG rendering, REST endpoints without an immediate Phase 1 requirement, themes, admin settings, tables, saved worksheets, quotas, memberships, analytics, dashboards, or additional generators. Do not install dependencies, create Composer configuration, activate/deactivate anything automatically, modify outside this plugin directory, or create Git commits/branches/tags/pushes. After Phase 1, restore a phase-specific boundary before further work.
