# Functional Requirements

## Shared requirements

| ID | Requirement | Status | Phase |
|---|---|---|---|
| FR-CORE-001 | Accept a custom worksheet title. | Client Confirmed | 3 |
| FR-CORE-002 | Accept multiline one-word-or-phrase-per-line input, normalize it, and report count and validation errors. | Client Confirmed | 3 |
| FR-CORE-003 | Offer uppercase/lowercase output and a selectable worksheet theme. | Client Confirmed / theme detail Pending Confirmation | 3/6 |
| FR-CORE-004 | Generate worksheet and answer-key result models, preview both, and regenerate without losing input. | Client Confirmed | 3 |
| FR-CORE-005 | Provide worksheet/answer-key PDF download and print actions with responsive accessible UI. | Client Confirmed | 7 |
| FR-CORE-006 | Keep preview and exported output consistent, including branding configuration. | Client Confirmed / branding detail Pending Confirmation | 7 |
| FR-CORE-007 | Support multiple shortcode instances without CSS, events, state, or IDs colliding. | Client Confirmed | 1/3 |

## Word Scramble

| ID | Requirement | Status |
|---|---|---|
| FR-SCRAMBLE-001 | Shuffle letters while preserving a correct answer mapping and repeated-character counts. | Client Confirmed |
| FR-SCRAMBLE-002 | Avoid an unchanged result when a different permutation exists; define behavior for one-character and identical-character words. | Client Confirmed / edge detail Pending Confirmation |
| FR-SCRAMBLE-003 | Define phrase whitespace, punctuation/special-character, and duplicate-line policy. | Client Confirmed / policy Pending Confirmation |
| FR-SCRAMBLE-004 | Display blank answer lines and a separate answer key. | Client Confirmed |
| FR-SCRAMBLE-005 | Handle long words/page overflow and keep regeneration deterministic per result. | Client Confirmed |

**Proposed initial policy:** trim surrounding whitespace; remove internal spaces for scramble processing while retaining the original answer; reject empty lines; preserve letters and approved punctuation according to an explicit character policy; allow duplicate entries but retain line identity. Single-character and all-identical normalized words remain unchanged with an explanatory non-error result. Approval is required for the exact punctuation and Unicode policy.

## Word Search

| ID | Requirement | Status |
|---|---|---|
| FR-SEARCH-001 | Accept configurable width and height, validate capacity, and explain impossible layouts. | Client Confirmed |
| FR-SEARCH-002 | Place words horizontally and vertically, optionally diagonally, with matching intersections and no conflicting collisions. | Client Confirmed / diagonal detail Pending Confirmation |
| FR-SEARCH-003 | Use longest-word-first placement, bounded attempts, filler characters, word bank, coordinates, and answer highlighting. | Client Confirmed |
| FR-SEARCH-004 | Regenerate without stale coordinates and fail gracefully without freezing the browser. | Client Confirmed |
| FR-SEARCH-005 | Document backward placement and accidental duplicate occurrences as explicit design decisions. | Client Confirmed / policy Pending Confirmation |

**Proposed initial policy:** normalize spaces out of searchable tokens while retaining display answers; use a stable alphabet; allow forward and backward directions only after approval; optionally detect unintended occurrences in the completed grid and retry within a budget. The reference 17-word maximum is a reference observation, not an enforced product limit.

## Access, usage, and non-functional requirements

| ID | Requirement | Status | Phase |
|---|---|---|---|
| FR-ACCESS-001 | Centralize independent action permissions for public, logged-in, capability, role, generator, membership, and premium-theme policies. | Client Confirmed foundation; later options Proposed | 1 and optional future |
| FR-ACCESS-002 | Authorize protected generation, saved-resource, and download endpoints server-side with ownership checks. | Client Confirmed | 1/7 and optional future |
| FR-USAGE-001 | Support configurable unlimited/calendar/user/generator/membership quotas when usage is enabled. | Deferred / Proposed future | Optional future |
| FR-USAGE-002 | Define counted download, idempotency, retries, concurrency, reservation expiry, timezone/DST, guest identity, and cache behavior. | Proposed future design | Optional future |
| NFR-SEC-001 | Validate, sanitize, escape, authorize, verify CSRF controls, use prepared SQL, and prevent unsafe PDF resources. | Client Confirmed security requirement | 1–9 |
| NFR-SEC-002 | Minimize, retain, export, and erase personal data according to an approved privacy policy. | Client Confirmed security requirement | 1/8/9 |
| NFR-SEC-003 | Ensure every protected endpoint has server-side authorization, ownership checks where applicable, and an explicit REST permission callback. | Client Confirmed security requirement | 1/7/9 |
| NFR-SEC-004 | Reject arbitrary HTML, SVG, local paths, remote resources, and unsafe media inputs during server-side rendering. | Client Confirmed security requirement | 2/7/9 |
| NFR-SEC-005 | Bound request size, algorithm work, PDF resource use, retries, and rate-sensitive operations to prevent resource exhaustion. | Client Confirmed security requirement | 1/3/9 |
| NFR-PERF-001 | Bound input, algorithm work, PDF resources, retries, and memory; load assets conditionally. | Client Confirmed performance requirement | 1–9 |
| NFR-PERF-002 | Measure proposed p95 generation/PDF and asset budgets before release. | Proposed target | 9/10 |
| NFR-REL-001 | Activation, deactivation, uninstall, stale-state, renderer failure, upgrades, and migrations must be safe and tested. | Client Confirmed release requirement | 1/8/10 |

## Traceability summary

| Requirement family | Acceptance authority | Primary tests |
|---|---|---|
| Core | Shared pipeline and consistency criteria above | Individual mappings in [13-TESTING-PLAN.md](13-TESTING-PLAN.md) |
| Scramble | Multiset, mapping, unavoidable permutation, and overflow criteria | Individual mappings in [13-TESTING-PLAN.md](13-TESTING-PLAN.md) |
| Search | Coordinate, collision, capacity, bounded-failure criteria | Individual mappings in [13-TESTING-PLAN.md](13-TESTING-PLAN.md) |
| Access/usage | [05-ACCESS-CONTROL.md](05-ACCESS-CONTROL.md) policy and quota rules | Individual mappings in [13-TESTING-PLAN.md](13-TESTING-PLAN.md) |
| Security/performance/reliability | [10-SECURITY-AND-PRIVACY.md](10-SECURITY-AND-PRIVACY.md) and [11-PERFORMANCE.md](11-PERFORMANCE.md) | Individual mappings in [13-TESTING-PLAN.md](13-TESTING-PLAN.md) |

## Acceptance criteria

Each requirement must map to an acceptance criterion and test case before implementation. The baseline acceptance criteria are: valid input generates an internally consistent result; invalid or impossible input returns actionable errors; repeated requests cannot use stale result data; protected endpoints re-authorize; print/PDF data comes from the same result/layout model; and all edge cases in [the algorithm plan](06-GENERATOR-ALGORITHMS.md) are covered.

## Unconfirmed client requirements

Exact visual identity, paper default, language/locales, maximum input sizes, supported characters, duplicate policy, search directions, browser support, saved worksheet behavior, and quota policy require approval. See [16-OPEN-QUESTIONS.md](16-OPEN-QUESTIONS.md).
