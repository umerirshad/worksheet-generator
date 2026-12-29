# Changelog

## [Unreleased]

### Changed

- Restrict worksheet titles and footer branding to English ASCII letters, digits, spaces and supported punctuation. Previously accepted Unicode branding now falls back to Worksheet Studio. WordPress interface translations remain supported.
- Keep the last valid preview title and show accessible feedback for unsupported characters, including pasted line breaks. Both REST routes return `title_unsupported_characters` for these drafts.

### Added

- Customize worksheet footer text and choose a predefined text color for both generators with the `wsg_worksheet_branding` filter.
- Keep branding consistent across theme changes and continuation sheets, with improved control contrast and footer wrapping at enlarged text sizes.
- Generate Word Search puzzles from custom words and phrases or a six-word sample. Choose rows and columns independently from 5 to 20, enable diagonals and shuffle with the same settings.
- Read the grid and ordered word bank on responsive, numbered sheets. Wide grids support keyboard scrolling, and longer banks continue on additional sheets.
- Generate and shuffle Word Scramble worksheets with blank answer lines, extra writing space for longer entries and continuous numbering.
- Use independent shortcodes with live titles, three themes, letter-case controls, sample generation and Reset. Desktop settings stay visible when the panel fits.
- Generate both worksheet types through the same REST route. Keep standalone validation available with feedback by input line.

### Fixed

- Show the Word bank heading once on each sheet with entries and hide it on grid-only sheets.
- Preserve the current worksheet when a generation response is malformed. Ignore late responses after a widget is removed.
- Refresh CSS and JavaScript independently when their files change in local and development environments or when script debugging is enabled.
- Preserve compatible results and pending generation during presentation edits. Ignore stale responses after Reset, sample replacement or incompatible changes.
- Keep applicable validation messages visible, discard stale title errors and keep overlong title drafts off the worksheet.
- Keep preview controls and worksheet content within narrow widgets. Recalculate layout after resizing and initialize dynamically inserted shortcode forms.
- Defer built-in translations until rendering and escape display values at output.

### Security and compatibility

- Recheck permission for the submitted validation request and isolate student output from later changes to source data.
- Register shared frontend assets and enqueue them when rendering a shortcode.
- Check access through a central policy, bound generation work and return only student data in generation responses.
- Keep generated worksheets temporary. Printing, worksheet and answer key PDF downloads, and answer key previews remain unavailable.
- Added PHP 8.1 and WordPress 6.5 compatibility checks.
- Added direct-access guards, bounded namespace autoloading, shortcode type validation, and safe lifecycle behavior without database changes.
