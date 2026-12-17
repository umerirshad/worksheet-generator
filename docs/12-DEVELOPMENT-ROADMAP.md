# Development Roadmap

Effort is indicative developer time for a small team, excluding client review, design production, infrastructure, and unknown PDF/library issues. Uncertainty is approximately ±30–50% until the target environment and visual requirements are approved. Security review and runtime testing are mandatory release gates.

| Phase | Objective / dependencies | Deliverable and completion gate | Estimate |
|---|---|---|---|
| 0 | Planning; current | Approved docs, decisions, traceability; no code | 2–4 days |
| 1 | Plugin foundation and authorization policy; minimum Phase 0 approvals | **Completed and developer-approved for commit:** bootstrap, namespaces, hooks, shortcode shell, i18n, conditional asset seam, activation checks, action-based default public policy, endpoint policy seam, static/unit tests, and final manual runtime regression | 4–7 days |
| 2 | PDF rendering feasibility prototype; Phase 1 | Layout fixtures, candidate comparison, license/memory/security report, go/no-go renderer recommendation | 3–6 days |
| 3 | Shared generator components; Phase 1 and 2 findings | Registry, normalized input/result models, shared validation, layout contracts, stale-state handling, transport, shared test fixtures | 4–7 days |
| 4 | Word Scramble; Phase 3 | Algorithm, case handling, answer mapping, blank lines, edge tests, preview | 3–5 days |
| 5 | Word Search; Phase 3 | Bounded placement, coordinates/highlighting, capacity errors, failure UX, algorithm tests | 5–9 days |
| 6 | Themes and branding; Phase 3, generator previews | Allowlisted themes, branding configuration, accessible styling, theme switching tests | 3–6 days |
| 7 | PDF export and printing; Phase 2 and 6 | Server adapter, authorized downloads, print consistency, overflow handling, browser/printer matrix | 5–10 days |
| 8 | Core admin settings; Phase 1 and implemented features | Settings API screens only for released features, validation/sanitization, migration/settings tests | 3–6 days |
| 9 | Security and performance review; Phases 1–8 | Threat review, static/security checks, resource/rate tests, cache review, performance benchmarks, remediation | 4–8 days |
| 10 | Runtime testing and release preparation; all previous phases | Supported WordPress/PHP/browser matrix, activation/upgrade/uninstall tests, accessibility, documentation, release checklist, explicit approval | 4–8 days |

## MVP boundary

Minimum release: Phases 1–10: public default policy, Word Scramble, Word Search, shared preview/answer key, approved themes/branding, print, server-authorized PDF downloads, core admin settings, security review, and runtime/release testing. Quotas, saved worksheets, memberships, dashboards, analytics, and additional generators are not release dependencies.

## Optional commercial phases

Registered-user restriction configuration: 3–6 days after the Phase 1 policy seam. Download quotas and concurrency-safe reservations: 5–10 days after approved semantics and storage design. Saved worksheets and ownership: 5–10 days after privacy/retention approval. Membership integration: 5–12 days per provider after a provider adapter contract. Analytics and dashboard: 4–9 days after privacy and product approval. Additional generators: 3–10 days each depending on algorithm/layout complexity.

Transparent breakdown: core foundation, shared components, Word Scramble, and Word Search: **16–28 days**; PDF feasibility: **3–6 days**; PDF production integration and printing: **5–10 days**; core admin settings: **3–6 days**; themes and branding: **3–6 days**; testing, security review, performance measurement, and remediation: **8–16 days**; optional commercial functionality: **17–47+ days**. These are additive at phase level; PDF feasibility is discovery and does not double-count production integration. Assumptions: one experienced WordPress developer, available test site, normal client feedback, and no custom design system or mandated library. Hosting, browser, accessibility, PDF, and membership uncertainty may increase the estimate.

Every phase requires relevant regression tests, actual runtime evidence where applicable, acceptance criteria from [02-FUNCTIONAL-REQUIREMENTS.md](02-FUNCTIONAL-REQUIREMENTS.md), and an updated local handover. Do not advance automatically; implementation completion, runtime testing completion, and phase approval are separate gates.

Phase 1 has passed all three gates: implementation completed, developer-reported runtime testing completed, and approval for commit received. Git staging/commit, merge, and push remain separate pending operations. Phase 2 remains blocked until those operations and a new explicit authorization are complete.
