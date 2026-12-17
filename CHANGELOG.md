# Changelog

All notable changes are documented here. The project has not reached an implementation release.

## [Unreleased]

### Added

- Phase 0 requirements, architecture, database, access, algorithm, rendering, UI, security, performance, roadmap, testing, extensibility, decision, and open-question documentation.
- Persistent Codex workflow and scope instructions.
- Phase 1 foundation bootstrap, namespace autoloader, lifecycle guards, generator registry placeholders, shortcode placeholders, centralized default-public policy, and scoped conditional frontend stylesheet.
- Phase 1 runtime compatibility correction: deferred generator label/message translation until shortcode rendering to prevent WordPress 6.7 early-translation notices.
- Phase 1 final i18n correction: moved built-in translations into lazy callbacks with literal gettext arguments, preserved string/callback extension definitions, escaped resolved text once, and hardened unknown authorization denials.
- Phase 1 final runtime approval: developer reported all TC-01 through TC-13 regression checks passing, including Elementor editor/frontend rendering, debug-log cleanliness, and browser-console cleanliness.
- Phase 0.1 documentation corrections: requirement classifications, complete security IDs and test mappings, Phase 1 authorization foundation, concurrency-safe future quota design, fresh-clone recovery, revised roadmap, estimates, and expanded testing matrix.

### Still pending

- Generator algorithms, forms, PDF export, REST endpoints, themes, admin settings, saved worksheets, quotas, and membership integrations remain pending.
- No dependency, database change, automatic activation, or production release was made.
