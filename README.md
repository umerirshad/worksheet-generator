# Worksheet Generator

Production-grade WordPress plugin planning project for extensible educational worksheet generators. The initial target is an original implementation of Word Scramble and Word Search functionality, informed by the supplied Education.com references without copying their code, branding, illustrations, or protected assets.

## Status

**Phase 1 — WordPress plugin foundation.** Implementation and developer-reported runtime regression testing are complete and approved for commit on `feature/plugin-foundation`. The commit remains pending. Generator algorithms, forms, PDF export, REST endpoints, themes, and admin settings are not implemented. The local handover is intentionally excluded from Git; when present, read `CODEX_HANDOVER.md` from the working directory.

## Implemented foundation

- Plugin bootstrap with compatibility checks, lifecycle hooks, and lightweight `WorksheetGenerator\` autoloading.
- Registry placeholders for `word-scramble` and `word-search`.
- `[worksheet_generator type="word-scramble"]` and `[worksheet_generator type="word-search"]` placeholder output.
- Centralized default-public `view_generator` policy with unknown actions/generators denied.
- Scoped, conditionally enqueued placeholder stylesheet.

## Planned initial release

- A shortcode usable in standard WordPress pages, Gutenberg shortcode blocks, and Elementor shortcode widgets.
- Shared title, multiline input, normalization, validation, case, theme, preview, answer-key, regeneration, print, and download concepts.
- Word Scramble and Word Search generators with deterministic result data, bounded algorithms, accessible responsive UI, and server-authorized PDF endpoints.
- Public access initially, with a centralized policy seam for later capabilities, memberships, and quotas.

Saved worksheets, user dashboards, premium themes, memberships, analytics, and additional generator types are deferred. They are not implied to work by this document.

## Documentation index

1. [Project overview](docs/01-PROJECT-OVERVIEW.md)
2. [Functional requirements](docs/02-FUNCTIONAL-REQUIREMENTS.md)
3. [Technical architecture](docs/03-TECHNICAL-ARCHITECTURE.md)
4. [Database design](docs/04-DATABASE-DESIGN.md)
5. [Access control](docs/05-ACCESS-CONTROL.md)
6. [Generator algorithms](docs/06-GENERATOR-ALGORITHMS.md)
7. [PDF and rendering](docs/07-PDF-AND-RENDERING.md)
8. [Admin settings](docs/08-ADMIN-SETTINGS.md)
9. [UI/UX specifications](docs/09-UI-UX-SPECIFICATIONS.md)
10. [Security and privacy](docs/10-SECURITY-AND-PRIVACY.md)
11. [Performance](docs/11-PERFORMANCE.md)
12. [Roadmap](docs/12-DEVELOPMENT-ROADMAP.md)
13. [Testing plan](docs/13-TESTING-PLAN.md)
14. [Extensibility](docs/14-EXTENSIBILITY.md)
15. [Decision log](docs/15-DECISION-LOG.md)
16. [Open questions](docs/16-OPEN-QUESTIONS.md)

## Architecture in brief

The proposed design has a thin WordPress integration layer around a registry of generator modules. Each module validates normalized input, creates a versioned result model, and exposes worksheet and answer-key layout data. Shared services handle policies, themes, layout, rendering, temporary output, and errors. A shortcode mounts isolated instances; REST routes are optional transport, never the authorization boundary by themselves.

## Future setup

Phase 1 implementation and runtime testing are complete according to developer-reported evidence. The next project operation is independent Git review and an explicitly authorized commit; do not begin Phase 2. No dependencies have been installed and no automatic activation was performed.

## Fresh-clone recovery

`CODEX_HANDOVER.md` is a local-only ignored document and may be absent from a fresh clone. Read current Git status/history, existing implementation, permanent documentation in `README.md`, `AGENTS.md`, and `docs/`, and any existing test evidence. Reconstruct only verified state. Establish the local exclusion with `git check-ignore -v CODEX_HANDOVER.md`; if the clone does not contain the project rule, add `/CODEX_HANDOVER.md` to that clone's `.git/info/exclude` without changing tracked files. Then create a concise local handover from verified facts only. Never fabricate prior work or test results.
