# Architecture Decision Log

Status values: `PROPOSED` means approval is still required; `ACCEPTED` means approved and implemented; `SUPERSEDED` means replaced. All decisions here are currently `PROPOSED` unless noted otherwise.

## ADR-001 — Modular namespaced plugin

- **Context:** multiple generators and a small maintenance team need shared behavior without enterprise complexity.
- **Options:** procedural monolith; full framework; pragmatic namespaced modules.
- **Recommendation:** pragmatic namespaced OOP modules, registry, WordPress adapters, PSR-4-style autoloading.
- **Reasoning:** clear seams and testability with low operational overhead.
- **Consequences:** requires disciplined contracts and an approved dependency policy.
- **Status:** PROPOSED.
- **Reconsider if:** team size, hosting, or integration requirements justify a different runtime.

## ADR-002 — No initial custom tables

- **Context:** previews/regenerations are temporary and no saved/usage feature is confirmed.
- **Options:** create all proposed tables; posts/meta; no tables initially.
- **Recommendation:** options for settings and no custom tables until a feature needs them.
- **Reasoning:** minimizes privacy, migration, and operational cost.
- **Consequences:** saved worksheets and atomic quotas require later schema work.
- **Status:** PROPOSED.
- **Reconsider if:** saved worksheets or quotas are approved.

## ADR-003 — Shared result/layout model

- **Context:** preview, print, worksheet PDF, and answer PDF must agree.
- **Options:** separate render logic; browser snapshot export; validated shared model.
- **Recommendation:** validated versioned result/layout model consumed by all renderers.
- **Reasoning:** prevents stale/mismatched exports and supports renderer substitution.
- **Consequences:** layout model must be expressive and security-reviewed.
- **Status:** PROPOSED.
- **Reconsider if:** feasibility prototype proves a required format cannot be represented safely.

## ADR-004 — Server-authorized PDF endpoint

- **Context:** future protected downloads and quotas cannot rely on browser code.
- **Options:** client-only PDF; server-only; hybrid preview plus server export.
- **Recommendation:** hybrid UX with server-authorized export.
- **Reasoning:** security and consistency while retaining responsive preview.
- **Consequences:** hosting memory/extensions and temporary-file handling matter.
- **Status:** PROPOSED.
- **Reconsider if:** launch explicitly excludes protected downloads and accepts client export risk.

## ADR-005 — Feasibility prototype before PDF library lock

- **Context:** library rendering, licensing, Unicode, SVG, and memory fit are unknown.
- **Options:** choose mPDF/Dompdf/TCPDF immediately; prototype candidates.
- **Recommendation:** prototype against real layout fixtures before selection.
- **Reasoning:** avoids premature dependency and licensing lock-in.
- **Consequences:** PDF phase has an explicit discovery task.
- **Status:** PROPOSED.
- **Reconsider if:** client supplies a mandated compatible library.
