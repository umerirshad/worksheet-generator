# Project Overview

## Purpose

Worksheet Generator will provide educators with configurable, printable worksheets. The initial confirmed scope contains Word Scramble and Word Search. The design must allow later generator modules without changing the shared form, policy, rendering, or export contracts.

## Requirement status vocabulary

- **Client Confirmed:** explicitly supplied project scope or requirement.
- **Reference Observed:** behavior visible on a supplied reference page; not automatically a client requirement.
- **Developer Approved:** an internal technical decision approved for the current plan.
- **Proposed:** a technical or product recommendation awaiting approval.
- **Deferred:** intentionally excluded from the initial release.
- **Pending Confirmation:** requires a client or developer decision.

## Environment findings

The plugin directory was empty at inspection. Git exists with an unborn `main` branch and no commits. PHP CLI 8.2.12 is available. WP-CLI is unavailable. No local `AGENTS.md`, WordPress installation, dependency manifest, or implementation naming convention was found. WordPress version, hosting extensions, web server, database version, supported browsers, and CI are unknown and must not be assumed.

## References and observations

The inspected pages show an options/theme workflow, title and one-item-per-line multiline input, case options, create/preview, worksheet and answer-key tabs, a scramble/regenerate control, downloads, and membership/save prompts. The scramble page recommends 20 items or fewer and describes spaces being removed from phrases. The search page exposes height, width, case, diagonals, says it reports when words do not fit, and states a 17-word maximum. These are **Reference Observed** behaviors from [word scramble](https://www.education.com/worksheet-generator/reading/word-scramble/) and [word search](https://www.education.com/worksheet-generator/reading/word-search/); only the two generator types and explicitly listed project requirements are **Client Confirmed**.

## Success definition

An approved MVP will generate correct, reproducible result data; show an accessible preview and answer key; produce consistent print/PDF output after feasibility validation; enforce all protected operations server-side; avoid unnecessary persistence; and pass the traceable test plan in [13-TESTING-PLAN.md](13-TESTING-PLAN.md).

## Explicit non-goals for Phase 0

No implementation, dependency installation, database mutation, membership integration, saved worksheets, analytics, or production deployment occurs in this phase.
