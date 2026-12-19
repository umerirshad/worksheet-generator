# Worksheet Generator

Worksheet Generator is a WordPress plugin foundation for educational worksheet generators. The current development version provides separate, responsive Word Scramble and Word Search form shells with shared server-side validation.

## Status

Version `0.1.0` is an unreleased development version. The foundation, shortcode integration, centralized authorization policy, shared input contracts, stateless REST validation, accessible frontend state handling, and responsive worksheet previews are implemented. Puzzle algorithms, PDF export, answer-key downloads, persistence, quotas, and admin settings are not yet available.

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

Each shortcode renders only its requested generator with isolated settings and preview state. The paper starts empty. Load a sample to display a matching student worksheet, or enter your own words and validate the settings. Changing sample words or grid settings clears the sample preview. Validation keeps your input on the page. If a word needs correction, the textarea receives focus and the message identifies its original line. Missing or unsupported generator types return a safe validation message.

## Extension hooks

- `wsg_registered_generators` filters generator definitions before registration. Definitions may provide source strings or lazy callbacks for `label` and `message`. Callback-provided translations should use the extension's own text domain and return raw text; the plugin escapes the result at render time.
- `wsg_generator_access_policy` filters the decision for supported generator actions. Unknown actions and generator identifiers remain denied.

Extensions should validate their definitions, avoid executing translation calls during plugin load, and avoid returning HTML from display callbacks.

## Current limitations

The plugin does not yet generate puzzles or provide answer-key previews, printing, PDF downloads, saved worksheets, quotas, membership integrations, analytics, or admin settings.
