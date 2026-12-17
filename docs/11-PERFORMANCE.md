# Performance Plan

These are proposed budgets, not benchmark results. They must be measured in the target environment during Phase 9, with final runtime verification in Phase 10.

| Area | Proposed target |
|---|---|
| Initial generator UI assets | <= 150 KB compressed plugin JS/CSS excluding fonts |
| Client validation/generation for normal input | <= 100 ms p95; never block the main thread with unbounded work |
| Server generation without PDF | <= 500 ms p95 for approved normal limits |
| PDF generation | <= 3 s p95 and bounded memory under prototype limits |
| Database writes for public preview/regenerate | zero |
| Search attempts | fixed attempt/backtracking budget and hard execution timeout |
| Frontend instance overhead | no global listeners or assets on pages without shortcode |

Load assets only where a shortcode is present, with a documented cache-safe fallback if later required. Keep result state local until a feature explicitly persists it. Use efficient grid arrays, longest-first placement, precomputed candidates, and immediate failure on impossible dimensions. Database indexes should match owner/time and quota-period queries; saved/admin lists paginate.

CDN/page caches must not cache personalized or protected PDF responses. Avoid repeated PDF generation through short-lived, authorization-aware idempotency/cache keys only if privacy and invalidation are safe. Clean temporary files on all paths and schedule bounded cleanup only after an approved persistence design.

Actual hosting memory, PHP limits, extensions, concurrency, and CDN behavior are unknown. Do not present the budgets as verified performance.
