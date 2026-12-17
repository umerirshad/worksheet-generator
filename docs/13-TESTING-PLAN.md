# Testing Plan

Most cases remain **NOT RUN**. Phase 1 static and isolated unit-style checks are recorded below as `STATIC PASS`; they do not prove WordPress integration, browser behavior, or runtime activation. Every row has one requirement ID; when one scenario verifies multiple requirements, separate rows are used for bidirectional traceability.

## Phase 1 executed verification

| Test ID | Requirement ID | Preconditions | Test data | Execution steps | Expected outcome | Priority | Phase | Status |
|---|---|---|---|---|---|---|---|---|
| TC-FOUNDATION-001 | NFR-SEC-001 | PHP CLI 8.2.12 available | All nine PHP files | Run `php -l` on every PHP file | No PHP syntax errors | P1 | 1 | STATIC PASS |
| TC-FOUNDATION-002 | FR-ACCESS-001 | Foundation classes loaded with minimal function stubs | Default generators, duplicate, unknown action/generator | Instantiate registry/policy; register defaults; evaluate decisions | Defaults register; duplicates reject; public view allows; unknown action/generator denies | P1 | 1 | STATIC PASS |
| TC-FOUNDATION-003 | FR-CORE-007 | Shortcode controller loaded with minimal function stubs | Two valid shortcode types | Render two instances | IDs differ and output contains the correct isolated generator identifiers | P1 | 1 | STATIC PASS |
| TC-FOUNDATION-004 | FR-CORE-002 | Shortcode controller loaded with minimal function stubs | Missing, malformed, and unsupported `type` attributes; escaped custom label | Render each input | Missing/invalid types return safe messages and dynamic labels are escaped | P1 | 1 | STATIC PASS |
| TC-FOUNDATION-005 | NFR-SEC-001 | Registry and shortcode classes loaded with minimal function stubs | Registry defaults before any render; translation-call counter | Initialize registry; confirm no translation call; render shortcode; confirm translation calls occur only during render | No translation function is called during registry initialization; translated output is produced at render time | P1 | 1 | STATIC PASS |
| TC-FOUNDATION-006 | NFR-SEC-001 | `xgettext` available | Built-in label/message callback definitions | Run `xgettext` with PHP `__`/`esc_html__` keywords; inspect the generated POT | Built-in labels/messages are extracted as literal `msgid` values; no dynamic definition strings are extracted | P1 | 1 | STATIC PASS |
| TC-FOUNDATION-007 | FR-ACCESS-001 | Policy filter stub can return true | Unknown action and unknown generator | Evaluate policy while filter attempts to allow | Unknown action/generator remains denied despite filter output | P1 | 1 | STATIC PASS |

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

## Manual WordPress runtime checklist

These checks require an actual WordPress 6.5+ test site. The final results below are **DEVELOPER-REPORTED PASS** and were not independently executed in this session:

1. Activate the plugin and verify no PHP warnings, fatal errors, unnecessary options, pages, tables, roles, or cron events are created.
2. Deactivate, reactivate, and verify the plugin remains safe and does not delete data.
3. Add `[worksheet_generator type="word-scramble"]` to a page; expect the accessible Word Scramble placeholder and stylesheet.
4. Add `[worksheet_generator type="word-search"]` to a page; expect the accessible Word Search placeholder and stylesheet.
5. Put both shortcodes on one page; expect two independent placeholders and no CSS/state collision.
6. Put repeated instances of one shortcode on a page; expect unique IDs and all placeholders rendered.
7. Use an unsupported type and omit `type`; expect safe user-facing messages without paths or internal errors.
8. Inspect unrelated pages and the generator page; expect the stylesheet only where the shortcode renders, including dynamically rendered/page-builder content where the environment supports it.
9. Test as an administrator and logged-out visitor; expect the default public `view_generator` policy to allow both placeholders.
10. Insert each shortcode into an Elementor shortcode widget; expect the same safe output and scoped styles.
11. Insert each shortcode into a Gutenberg shortcode block; expect the same safe output and scoped styles.
12. Review PHP logs and browser console during all checks; expect no warnings, fatal errors, or console errors.

## Developer-reported runtime results

These results were supplied by the developer and are recorded without replacing the individual test cases above. They are not independently executed in this session.

| Developer label | Mapped documentation coverage | Reported result |
|---|---|---|
| TC-01 Plugin activation | TC-REG-001 | PASS |
| TC-02 Deactivation/reactivation | TC-REG-001 | PASS |
| TC-03 Word Scramble shortcode | TC-FOUNDATION-003 | PASS |
| TC-04 Word Search shortcode | TC-FOUNDATION-003 | PASS |
| TC-05 Multiple generators | TC-FOUNDATION-003 | PASS |
| TC-06 Repeated instances and unique wrapper IDs | TC-FOUNDATION-003 | PASS |
| TC-07 Invalid generator handling | TC-FOUNDATION-004 | PASS |
| TC-08 Missing generator handling | TC-FOUNDATION-004 | PASS |
| TC-09 Conditional CSS loading | TC-PERF-001 | PASS |
| TC-10 Logged-out public access | TC-ACCESS-001 | PASS |
| TC-11 Gutenberg compatibility | TC-REG-002 | PASS |
| TC-12 Elementor editor and frontend compatibility | TC-REG-002 | PASS — developer-reported final regression |
| TC-13 PHP debug log — historical pre-fix | TC-FOUNDATION-005 | FAIL — 50 repeated early-translation notices |
| TC-13 PHP debug log — developer retest after lazy translation fix | TC-FOUNDATION-005 | PASS — no new entries reported |
| TC-13 PHP debug log and browser console — final regression | TC-FOUNDATION-005, TC-REG-002 | PASS — no new PHP notices/warnings or browser console errors reported |

Additional developer-reported final evidence: plugin deactivation/reactivation passed; all generator pages refreshed successfully; the previous early-translation notice remained resolved; no new debug-log entries were observed; browser console errors were absent; and Elementor frontend and editor rendering passed. These results are developer-reported evidence, not independently reproduced in this session.

## Bidirectional traceability rule

Every requirement in [02-FUNCTIONAL-REQUIREMENTS.md](02-FUNCTIONAL-REQUIREMENTS.md) must appear in at least one `Requirement ID` cell above. Every test `Requirement ID` must exist in that document. Every active requirement also has a roadmap phase in its requirement row and a test phase in this matrix. A test may not use slash-separated or abbreviated requirement IDs. Unexecuted tests remain `NOT RUN`; `STATIC PASS` is limited to the exact static or isolated command that was executed.
