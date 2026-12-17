# Testing Plan

All cases are **NOT RUN**. No implementation exists in Phase 0. Every row has one requirement ID; when one scenario verifies multiple requirements, separate rows are used for bidirectional traceability.

| Test ID | Requirement ID | Preconditions | Test data | Execution steps | Expected outcome | Priority | Phase | Status |
|---|---|---|---|---|---|---|---|---|
| TC-CORE-001 | FR-CORE-001 | Foundation and form exist | Custom title | Enter title; generate | Title is validated, displayed, and retained | P1 | 3 | NOT RUN |
| TC-CORE-002 | FR-CORE-002 | Input validation exists | Valid lines, blank lines, oversized line | Submit each fixture | Normalized count is correct; invalid input receives an actionable error | P1 | 3 | NOT RUN |
| TC-CORE-003 | FR-CORE-003 | Case and theme controls exist | Uppercase, lowercase, Theme A/B | Generate in each case; switch theme | Output case changes correctly and selected theme is applied | P1 | 3/6 | NOT RUN |
| TC-CORE-004 | FR-CORE-004 | Shared result model exists | Valid generator input | Create; inspect worksheet and answer-key tabs | Both views derive from one synchronized result; inputs remain after regeneration | P1 | 3 | NOT RUN |
| TC-CORE-005 | FR-CORE-005 | Print/download controls exist | Normal worksheet | Preview; print; request both PDFs | Controls are accessible and authorized output actions are available | P1 | 7 | NOT RUN |
| TC-CORE-006 | FR-CORE-006 | Preview and renderer fixture exist | Normal and long fixture | Compare preview, print, worksheet PDF, answer PDF | Content and layout are consistent within approved tolerance | P1 | 7 | NOT RUN |
| TC-CORE-007 | FR-CORE-007 | Two shortcode mounts exist | Two instances with different inputs | Generate and regenerate only instance A | No IDs, CSS, events, or state leak between instances | P1 | 1/3 | NOT RUN |
| TC-SCRAMBLE-001 | FR-SCRAMBLE-001 | Scramble module exists | `letter`, `banana`, duplicate `cat` | Generate; compare character multisets and mappings | Every multiset is conserved and each line maps to its answer | P1 | 4 | NOT RUN |
| TC-SCRAMBLE-002 | FR-SCRAMBLE-002 | Scramble retry bound exists | `a`, `aaa`, `abcd` | Generate multiple results | Unavoidable unchanged cases are handled; avoidable unchanged output is retried within bound | P1 | 4 | NOT RUN |
| TC-SCRAMBLE-003 | FR-SCRAMBLE-003 | Approved character policy exists | Phrase, punctuation, Unicode, duplicates | Normalize and generate | Policy is applied consistently and original answers remain correct | P1 | 4 | NOT RUN |
| TC-SCRAMBLE-004 | FR-SCRAMBLE-004 | Worksheet and answer renderers exist | Three valid words | Inspect worksheet blanks and answer key | Blank answer lines appear and answer key synchronizes with every item | P1 | 4 | NOT RUN |
| TC-SCRAMBLE-005 | FR-SCRAMBLE-005 | Layout model exists | Long title and long word | Generate and export | Word/title wraps or fails safely; no clipped output | P1 | 4/7 | NOT RUN |
| TC-SEARCH-001 | FR-SEARCH-001 | Search settings exist | Valid and zero/huge dimensions | Submit each | Dimensions/capacity are validated with actionable errors | P1 | 5 | NOT RUN |
| TC-SEARCH-002 | FR-SEARCH-002 | Placement engine exists | Horizontal, vertical, diagonal fixtures | Generate and inspect grid | Allowed directions place matching characters without collision | P1 | 5 | NOT RUN |
| TC-SEARCH-003 | FR-SEARCH-003 | Placement metadata exists | Longest-first collision fixture | Generate; inspect bank, filler, coordinates | Bank, filler, coordinates, and highlights match the result | P1 | 5 | NOT RUN |
| TC-SEARCH-004 | FR-SEARCH-004 | Bounded algorithm exists | Impossible grid and repeated regeneration | Generate impossible case; regenerate valid case | Failure is bounded/no freeze; regeneration has no stale coordinates | P1 | 5 | NOT RUN |
| TC-SEARCH-005 | FR-SEARCH-005 | Direction policy approved | Backward and accidental-occurrence fixtures | Generate and scan all directions | Behavior matches the approved policy and retries remain bounded | P1 | 5 | NOT RUN |
| TC-ACCESS-001 | FR-ACCESS-001 | Phase 1 policy service exists | Public action matrix | Invoke every action as guest and authorized subject | Each action delegates to the configured policy independently; default public policy allows only intended public actions | P1 | 1 | NOT RUN |
| TC-ACCESS-002 | FR-ACCESS-002 | Server endpoint exists | Guest, wrong owner, valid owner | Call generation/download/saved-resource endpoints | Authorization and ownership are enforced before processing | P1 | 1/7 | NOT RUN |
| TC-ACCESS-003 | NFR-SEC-003 | REST endpoint exists | Missing/invalid permission and nonce | Call endpoint with each condition | Explicit permission callback and server authorization deny unauthorized access | P1 | 1/7/9 | NOT RUN |
| TC-USAGE-001 | FR-USAGE-001 | Quota feature is approved and enabled | Daily/monthly/user/generator policy | Cross quota boundaries | Configured quota is applied to the correct subject and generator | P1 | Future | NOT RUN |
| TC-USAGE-002 | FR-USAGE-002 | Reservation design is implemented | Same/different idempotency keys, two tabs | Submit concurrent requests and retries | Authorization precedes atomic reservation; duplicates do not double count; expiry/recovery works | P1 | Future | NOT RUN |
| TC-PDF-001 | NFR-SEC-004 | Server renderer exists | HTML, SVG, local path, remote URL payloads | Submit each to PDF endpoint | Unsafe resources are rejected/ignored and no file access or SSRF occurs | P1 | 2/7/9 | NOT RUN |
| TC-PDF-002 | NFR-REL-001 | Renderer failure can be simulated | Forced renderer error/timeout | Request PDF | Safe error is returned, temporary data is cleaned, and quota is not consumed | P1 | 7/9 | NOT RUN |
| TC-PDF-003 | FR-CORE-006 | PDF fixture exists | A4/Letter, Unicode, long title, grid overflow | Render and compare | PDF content matches preview and failure is graceful when layout cannot fit | P1 | 2/7 | NOT RUN |
| TC-SECURITY-001 | NFR-SEC-001 | Input/output pipeline exists | XSS, CSRF, SQL-like strings | Submit/render/admin-save fixtures | Inputs are validated, outputs escaped, CSRF protected, and queries prepared | P1 | 1/3/9 | NOT RUN |
| TC-SECURITY-002 | NFR-SEC-002 | Privacy handlers exist if data persists | Student name and erasure/export request | Submit, export, erase | Content is minimized and privacy operations handle stored personal data | P1 | 8/9 | NOT RUN |
| TC-SECURITY-003 | NFR-SEC-005 | Resource limits exist | Huge request/grid, repeated requests | Send boundary and burst traffic | Request size, algorithm, renderer, retry, and rate limits prevent exhaustion | P1 | 1/3/9 | NOT RUN |
| TC-PERF-001 | NFR-PERF-001 | Assets and algorithms exist | Page with/without shortcode; normal/max input | Measure load and generation | Assets load conditionally and work remains bounded | P2 | 1/9 | NOT RUN |
| TC-PERF-002 | NFR-PERF-002 | Target environment is available | Approved performance fixture | Run p95 benchmark | Proposed budgets are measured and recorded, without claiming unrun results | P2 | 9/10 | NOT RUN |
| TC-REG-001 | NFR-REL-001 | Test WordPress site exists | Clean install, upgrade fixture, uninstall fixture | Activate, upgrade, deactivate, uninstall | Requirements checks, migrations, and cleanup are safe and scoped | P1 | 1/8/10 | NOT RUN |
| TC-REG-002 | FR-CORE-003 | Supported browsers available | Desktop/tablet/mobile; theme/case changes | Exercise controls at responsive widths | Case and theme controls remain usable and visually correct | P1 | 6/10 | NOT RUN |
| TC-REG-003 | FR-CORE-004 | Generated result exists | Edit input after preview | Edit; attempt download; create again | Stale preview/download is blocked until regeneration; inputs are not lost | P1 | 3 | NOT RUN |
| TC-REG-004 | FR-CORE-005 | Cache/CDN test environment exists | Cached page and protected PDF | Request as two users/guests | Page caching does not leak protected output; endpoint headers are private/no-store | P1 | 7/9 | NOT RUN |
| TC-REG-005 | NFR-REL-001 | Fresh clone or copied repository exists | Missing local handover | Inspect Git history/docs/tests; create local exclusion and handover | Recovery contains only verified facts and does not modify tracked files | P2 | 0/10 | NOT RUN |

## Bidirectional traceability rule

Every requirement in [02-FUNCTIONAL-REQUIREMENTS.md](02-FUNCTIONAL-REQUIREMENTS.md) must appear in at least one `Requirement ID` cell above. Every test `Requirement ID` must exist in that document. Every active requirement also has a roadmap phase in its requirement row and a test phase in this matrix. A test may not use slash-separated or abbreviated requirement IDs. All statuses remain `NOT RUN` until actual execution and verification.
