# Generator Algorithms

## Shared pipeline

1. Bound request bytes, line count, line length, and total characters.
2. Normalize line endings, trim outer whitespace, reject empty entries, normalize approved Unicode/case, and retain an original answer/display value.
3. Validate generator settings and create a fresh request/result ID and algorithm version.
4. Generate a result with bounded work, validate invariants, and return either a result model or a safe error.
5. Render worksheet and answer key from the same result; never regenerate during rendering.

## Word Scramble model and flow

Each item should contain stable line ID, original input, normalized answer, display answer, scrambled token, and answer-line metadata. Tokenize according to the approved character policy. Shuffle a character multiset using a cryptographically suitable or server-approved random source; retry up to a small bound until the permutation differs from the normalized token where a different permutation exists. For one-character or all-identical tokens, unchanged output is mathematically unavoidable and is a valid edge result. Duplicate lines retain distinct IDs and answer mapping.

Phrase spaces and punctuation are open decisions. The reference observation removes spaces for the scrambled display; the proposed model preserves the original answer separately. Do not silently discard punctuation or Unicode. Long words must wrap or trigger a documented layout error before export.

**Acceptance criteria:** character multiset is conserved; every item maps to exactly its answer; no avoidable unchanged scramble; duplicate inputs remain distinguishable; regeneration changes layout/result when possible; no unbounded loop.

## Word Search model and flow

Represent a grid as bounded rows/columns, a word bank, and placements containing word ID, normalized token, start/end coordinates, and direction. Validate dimensions and token length first. Sort placement candidates longest-first, optionally prioritize fewer candidate paths, and attempt permitted directions using a bounded randomized/backtracking strategy. A candidate is valid when all cells are in bounds and every occupied cell is empty or has the same character. Fill remaining cells from an approved alphabet. Optionally scan for unintended target occurrences and retry within a budget.

Backward placement is an open decision. If enabled, include reverse horizontal, vertical, and diagonal directions in both placement and answer key. Phrase spaces are proposed to be removed for search tokens while the word bank preserves a readable answer.

Capacity is not simply total cells: intersections, directions, duplicate words, and accidental-occurrence policy affect solvability. On bounded exhaustion, return a clear “increase grid or reduce words” error rather than freezing or returning a partial puzzle. The reference maximum of 17 words is a configurable observation, not a product invariant.

**Acceptance criteria:** all placed coordinates reproduce the word; no conflicts; grid dimensions are exact; answer highlighting uses stored coordinates; impossible cases fail within the time budget; same result data drives both previews and exports.

## Edge and failure scenarios

Empty input, blank lines, oversized input, invalid case, unsupported characters, duplicate entries, single-character and identical-character scramble words, words longer than either grid dimension, zero/negative/huge dimensions, tightly packed grids, no legal direction, and renderer overflow must each produce deterministic, localized, actionable errors. Never expose internal random seeds, stack traces, or raw request payloads.
