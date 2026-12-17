# Extensibility

New generators should implement a stable contract: metadata (slug, labels, settings schema), normalization/validation, `generate()`, result schema/version, layout blocks, answer-key blocks, and test fixtures. Register through a registry rather than conditionals scattered across controllers. The shared UI renders generic fields plus generator-specific schema-driven controls only where safe.

Shared services own input limits, policy checks, theme resolution, layout, print/PDF adapters, errors, and telemetry hooks. A generator owns only its domain algorithm and result invariants. Adding Crossword, Matching, Fill in the Blanks, Missing Letters, or Vocabulary must not require changing access/quota or PDF endpoint authorization.

Version every result schema and algorithm. Saved artifacts retain exact output and theme snapshots. If a future algorithm fixes a bug, old artifacts remain reproducible; new generation uses the new version. Add migration only when a saved artifact can be safely transformed.

Use documented filters/actions sparingly and with stable names; do not expose unvalidated arbitrary render callbacks or arbitrary HTML. Optional membership integrations should implement a provider adapter behind the policy service. Optional renderer adapters should be selected by capability/configuration and never make a library mandatory in the core domain.
