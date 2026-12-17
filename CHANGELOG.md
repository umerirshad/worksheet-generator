# Changelog

## [Unreleased]

### Added

- Initial Worksheet Generator plugin foundation with namespaced autoloading, lifecycle compatibility checks, and duplicate-safe initialization.
- Placeholder registry and shortcodes for Word Scramble and Word Search.
- Centralized public authorization policy with deny-by-default handling for unknown actions and generators.
- Scoped, conditionally loaded frontend placeholder stylesheet.

### Fixed

- Deferred built-in translations until shortcode rendering to avoid WordPress 6.7 early-translation notices.
- Added literal gettext arguments in lazy callbacks for reliable translation extraction.
- Escaped built-in and extension-provided display values once at render time.

### Security and compatibility

- Added PHP 8.1 and WordPress 6.5 compatibility checks.
- Added direct-access guards, bounded namespace autoloading, shortcode type validation, and safe lifecycle behavior without database changes.
