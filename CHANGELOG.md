# Changelog

## [Unreleased]

### Added

- Worksheet validation now identifies duplicate words and phrases by source line, checks English letters and spaces, and explains corrections beside the affected field. Word Scramble checks for distinct letters. Word Search checks individual word length against the selected grid.

- Both generators start with an instructional worksheet. Either sample control loads matching words and a labelled student worksheet. Editing the words or search settings clears an incompatible preview.

- Shared input contracts, bounded normalization/validation, generator capability metadata, renderer-neutral result/layout seams, and a stateless REST validation route.
- Separate Word Scramble and Word Search shortcode interfaces with scoped responsive styling, accessible validation feedback, sample/reset controls, and isolated frontend state.
- Explicitly labelled unsolved demonstration fixtures; puzzle generation, printing, and PDF actions remain unavailable.
- Corrected live theme, title, and letter-case presentation; added trusted local theme illustrations, proportional Letter/A4 preview paper sizing, and clearer example/validation messages.
- Initial Worksheet Generator plugin foundation with namespaced autoloading, lifecycle compatibility checks, and duplicate-safe initialization.
- Placeholder registry and shortcodes for Word Scramble and Word Search.
- Centralized public authorization policy with deny-by-default handling for unknown actions and generators.
- Frontend styles and scripts load only on pages with a generator and are shared across shortcode instances.

### Fixed

- Shortcode forms initialize when Elementor inserts or refreshes a widget. Validation becomes available after initialization, and third-party generator placeholders retain their registered label and message.

- Reset, edits, and sample loading invalidate pending validation. Late responses cannot replace current feedback or unlock a newer submission.

- Deferred built-in translations until shortcode rendering to avoid WordPress 6.7 early-translation notices.
- Added literal gettext arguments in lazy callbacks for reliable translation extraction.
- Escaped built-in and extension-provided display values once at render time.

### Security and compatibility

- Added PHP 8.1 and WordPress 6.5 compatibility checks.
- Added direct-access guards, bounded namespace autoloading, shortcode type validation, and safe lifecycle behavior without database changes.
