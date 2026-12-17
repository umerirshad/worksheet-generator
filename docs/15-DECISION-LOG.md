# Architecture Decision Log

Status values: `PROPOSED` means approval is still required; `DEVELOPER APPROVED` means accepted for the current technical phase; `ACCEPTED` means approved and implemented; `SUPERSEDED` means replaced. Decisions marked `PROPOSED` remain unresolved.

## ADR-001 — Modular namespaced plugin

- **Context:** multiple generators and a small maintenance team need shared behavior without enterprise complexity.
- **Options:** procedural monolith; full framework; pragmatic namespaced modules.
- **Recommendation:** pragmatic namespaced OOP modules, registry, WordPress adapters, PSR-4-style autoloading.
- **Reasoning:** clear seams and testability with low operational overhead.
- **Consequences:** requires disciplined contracts and an approved dependency policy.
- **Status:** DEVELOPER APPROVED for Phase 1 foundation; implementation is on the feature branch.
- **Reconsider if:** team size, hosting, or integration requirements justify a different runtime.

## ADR-002 — No initial custom tables

- **Context:** previews/regenerations are temporary and no saved/usage feature is confirmed.
- **Options:** create all proposed tables; posts/meta; no tables initially.
- **Recommendation:** options for settings and no custom tables until a feature needs them.
- **Reasoning:** minimizes privacy, migration, and operational cost.
- **Consequences:** saved worksheets and atomic quotas require later schema work.
- **Status:** DEVELOPER APPROVED for Phase 1; no tables are created by the foundation.
- **Reconsider if:** saved worksheets or quotas are approved.

## ADR-003 — Shared result/layout model

- **Context:** preview, print, worksheet PDF, and answer PDF must agree.
- **Options:** separate render logic; browser snapshot export; validated shared model.
- **Recommendation:** validated versioned result/layout model consumed by all renderers.
- **Reasoning:** prevents stale/mismatched exports and supports renderer substitution.
- **Consequences:** layout model must be expressive and security-reviewed.
- **Status:** DEVELOPER APPROVED as the future rendering contract direction; no PDF implementation is included in Phase 1.
- **Reconsider if:** feasibility prototype proves a required format cannot be represented safely.

## ADR-004 — Server-authorized PDF endpoint

- **Context:** future protected downloads and quotas cannot rely on browser code.
- **Options:** client-only PDF; server-only; hybrid preview plus server export.
- **Recommendation:** hybrid UX with server-authorized export.
- **Reasoning:** security and consistency while retaining responsive preview.
- **Consequences:** hosting memory/extensions and temporary-file handling matter.
- **Status:** DEVELOPER APPROVED as the future protected-download direction; no protected download endpoint exists in Phase 1.
- **Reconsider if:** launch explicitly excludes protected downloads and accepts client export risk.

## ADR-005 — Feasibility prototype before PDF library lock

- **Context:** library rendering, licensing, Unicode, SVG, and memory fit are unknown.
- **Options:** choose mPDF/Dompdf/TCPDF immediately; prototype candidates.
- **Recommendation:** prototype against real layout fixtures before selection.
- **Reasoning:** avoids premature dependency and licensing lock-in.
- **Consequences:** PDF phase has an explicit discovery task.
- **Status:** DEVELOPER APPROVED; renderer selection remains deferred to Phase 2.
- **Reconsider if:** client supplies a mandated compatible library.
