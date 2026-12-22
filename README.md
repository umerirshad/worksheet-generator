# Worksheet Generator

Worksheet Generator creates student Word Scramble worksheets in WordPress. Its separate Word Search interface offers settings validation and a sample puzzle.

## Status

Version `0.1.0` is an unreleased development version.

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

Each shortcode starts with an empty preview. In Word Scramble, enter up to 20 English words or phrases and select **Create Worksheet**, or load the sample. Phrases scramble as one continuous sequence of letters. **Shuffle** keeps the question order and changes each arrangement when another is possible. Title, theme and letter case update the paper immediately. Longer worksheets continue on numbered pages. Refreshing the page clears the worksheet.

Word Search retains its 12 × 12 sample and validates custom settings. In both forms, feedback identifies the original input line and preserves the words for correction.

## Extension hooks

- `wsg_registered_generators` filters generator definitions before registration. Definitions may provide source strings or lazy callbacks for `label` and `message`. Callback-provided translations should use the extension's own text domain and return raw text; the plugin escapes the result at render time.
- `wsg_generator_access_policy` filters the decision for supported generator actions. Unknown actions and generator identifiers remain denied.

Extensions should validate their definitions, avoid executing translation calls during plugin load, and avoid returning HTML from display callbacks.

## Current limitations

The plugin does not yet generate custom Word Search grids or provide answer-key previews, printing, PDF downloads, saved worksheets, quotas, membership integrations, analytics, or admin settings.
