# Worksheet Generator

Worksheet Generator is a WordPress plugin foundation for educational worksheet generators. The current release provides the extensible plugin shell and safe placeholder views for Word Scramble and Word Search.

## Status

Version `0.1.0` is an unreleased development version. The foundation, shortcode integration, authorization policy seam, internationalization handling, and responsive placeholder styling are implemented. Worksheet algorithms, forms, PDF export, REST operations, themes, and admin settings are not yet available.

## Requirements

- WordPress 6.5 or newer
- PHP 8.1 or newer

## Installation

1. Copy the `worksheet-generator` directory into `wp-content/plugins/`.
2. Activate **Worksheet Generator** from the WordPress Plugins screen.
3. Add one of the supported shortcodes to a page or compatible shortcode widget.

The plugin does not create pages, roles, database tables, scheduled events, or settings during foundation activation.

## Shortcodes

```text
[worksheet_generator type="word-scramble"]
[worksheet_generator type="word-search"]
```

Each shortcode renders an accessible placeholder stating that the selected generator is under development. Missing or unsupported generator types return a safe validation message.

## Extension hooks

- `wsg_registered_generators` filters generator definitions before registration. Definitions may provide source strings or lazy callbacks for `label` and `message`. Callback-provided translations should use the extension's own text domain and return raw text; the plugin escapes the result at render time.
- `wsg_generator_access_policy` filters the decision for supported generator actions. Unknown actions and generator identifiers remain denied.

Extensions should validate their definitions, avoid executing translation calls during plugin load, and avoid returning HTML from display callbacks.

## Current limitations

The foundation does not yet generate puzzles or provide worksheet forms, previews, answer keys, printing, PDF downloads, saved worksheets, quotas, membership integrations, analytics, or additional generator types. These capabilities require later development and testing.
