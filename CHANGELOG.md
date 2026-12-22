# Changelog

## [Unreleased]

### Added

- Longer Word Scramble entries have two writing lines and more space between questions. Page numbers are centered, and desktop settings stay in view when the full panel fits.

- Create and shuffle Word Scramble worksheets from custom or sample words. Phrases scramble as a single token. The student preview maintains blank answer lines and continues long worksheets on numbered pages.

- Worksheet validation now identifies duplicate words and phrases by source line, checks English letters and spaces, and explains corrections beside the affected field. Word Scramble checks for distinct letters. Word Search checks individual word length against the selected grid.

- Both generators start with an instructional worksheet. Either sample control loads matching words and a labelled student worksheet. Editing the words or search settings clears an incompatible preview.

- Shared input contracts, bounded normalization/validation, generator capability metadata, renderer-neutral result/layout seams, and a stateless REST validation route.
- Separate Word Scramble and Word Search shortcode interfaces with scoped responsive styling, accessible validation feedback, sample/reset controls, and isolated frontend state.
- A labelled Word Search demonstration grid and word bank. Printing and PDF actions remain unavailable.
- Corrected live theme, title, and letter-case presentation; added trusted local theme illustrations, proportional Letter/A4 preview paper sizing, and clearer example/validation messages.
- Initial Worksheet Generator plugin foundation with namespaced autoloading, lifecycle compatibility checks, and duplicate-safe initialization.
- Placeholder registry and shortcodes for Word Scramble and Word Search.
- Centralized public authorization policy with deny-by-default handling for unknown actions and generators.
- Frontend styles and scripts load only on pages with a generator and are shared across shortcode instances.

### Fixed

- Word Scramble keeps word errors visible when the title, theme, or letter case changes. Correcting a title while a request is pending preserves feedback for words that still need attention.
- Preview download controls fit on separate rows in narrow widgets, and Word Search settings fit narrow Elementor containers.

- Shortcode forms initialize when Elementor inserts or refreshes a widget. Validation becomes available after initialization, and third-party generator placeholders retain their registered label and message.

- Reset, edits, and sample loading invalidate pending validation. Late responses cannot replace current feedback or unlock a newer submission.

- Deferred built-in translations until shortcode rendering to avoid WordPress 6.7 early-translation notices.
- Added literal gettext arguments in lazy callbacks for reliable translation extraction.
- Escaped built-in and extension-provided display values once at render time.

### Security and compatibility

- Added PHP 8.1 and WordPress 6.5 compatibility checks.
- Added direct-access guards, bounded namespace autoloading, shortcode type validation, and safe lifecycle behavior without database changes.
