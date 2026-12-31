# Worksheet Generator

Create Word Scramble and Word Search worksheets in WordPress. Each generator has its own shortcode, settings and responsive student preview.

## Status

Version `0.1.0` is an unreleased Chicken Scratch deployment candidate. It is not production-certified; see [Current limitations](#current-limitations).

## Requirements

- WordPress 6.5 or newer
- PHP 8.1 or newer (PHP 8.1 runtime compatibility has not yet been verified)
- PHP DOM and mbstring extensions for PDF generation

## Installation

1. Copy the `worksheet-generator` directory into `wp-content/plugins/`.
2. Activate **Worksheet Generator** from the WordPress Plugins screen.
3. Add one of the supported shortcodes to a page or compatible shortcode widget.

Activation creates or upgrades the temporary snapshot and admission tables and schedules expiry cleanup. Deactivation unschedules cleanup but preserves stored data. The plugin does not create pages, roles, or settings.

## Shortcodes

```text
[worksheet_generator type="word-scramble"]
[worksheet_generator type="word-search"]
```

Place each shortcode in a Shortcode block on its own page, or use both on the same page. Each worksheet starts empty and works independently.

### Create a worksheet

Enter one English word or phrase per line and select **Create Worksheet**, or choose **Load sample** to generate a worksheet from example words. Use letters and spaces, with at least two letters per entry. Feedback identifies the original input lines so you can correct duplicates and other errors.

| Generator | Entries | Characters per entry, including spaces |
| --- | ---: | ---: |
| Word Scramble | 1–20 | Up to 30 |
| Word Search | 1–17 | Up to 20 |

**Word Scramble** mixes the letters of each entry, ignoring spaces. Each entry needs at least two distinct letters. Students write their answers on the blank lines. **Shuffle** preserves question order and changes each arrangement when another is possible.

**Word Search** lets you choose 5–20 rows and 5–20 columns independently. Words run right or down, with optional downward diagonals. Phrases appear without spaces in the grid and retain their spaces in the word bank. **Shuffle** generates a fresh puzzle with the same settings. If the words cannot be placed, try a larger grid or fewer words.

### Customize the preview

Choose Orbit, Botanical or Plain, switch between uppercase and lowercase, or edit the title (up to 48 characters). These changes preserve the puzzle. Editing entries or grid settings clears an incompatible worksheet. **Reset** restores the initial settings.

Worksheet content is English-only for V1.0. The optional title and footer accept ASCII letters, digits, ordinary spaces and the following punctuation

~~~text
- ' " . , : ; ! ? & ( ) / # +
~~~

Leading and trailing spaces are trimmed and repeated spaces count as one. Tabs, line breaks, accented letters, smart quotes and other unsupported characters produce a title error. The preview keeps the last valid heading while you correct the draft. Interface translations remain available through WordPress.

Long worksheets continue on numbered pages. The Word Search grid stays together. The word bank keeps your entry order and shows its heading on each page that contains entries. On narrow screens, scroll sideways within a wide grid to see every column.

## Extension hooks

- `wsg_registered_generators` filters generator definitions before registration. Definitions may provide source strings or lazy callbacks for `label` and `message`. Callback-provided translations should use the extension's own text domain and return raw text; the plugin escapes the result at render time.
- `wsg_generator_access_policy` filters the decision for supported generator actions. Unknown actions and generator identifiers remain denied.

Extensions should validate their definitions, avoid executing translation calls during plugin load, and avoid returning HTML from display callbacks.

### Worksheet footer branding

Use `wsg_worksheet_branding` in a site plugin to change the footer on both worksheets. The filter runs once per authorized built-in shortcode render. It receives the defaults and the generator ID (`word-search` or `word-scramble`). All continuation pages reuse that footer.

```php
add_filter(
	'wsg_worksheet_branding',
	static function ( $branding, $generator_id ) {
		$branding['text']  = 'Cedar Grove School';
		$branding['color'] = 'forest';
		return $branding;
	},
	10,
	2
);
```

For a generator-specific accent, replace the color assignment with `$branding['color'] = 'word-search' === $generator_id ? 'navy' : 'ink';`.

- `text` defaults to **Chicken Scratch**. Supply 1–32 characters using the title rules above, with at most 128 raw bytes. URL markers (`//`, `www.`, `http:`, `https:`, `data:`, `javascript:`) anywhere in the label trigger fallback.
- `color` accepts `default` (original gray), `navy`, `forest` or `ink`. Only the branding text changes color.
- Missing or invalid fields use their individual defaults. Returning a non-array or including unknown keys restores both defaults. Branding is set on the server and requires no changes to the shortcodes or generation requests.

## Current limitations

Worksheets and owner-bound PDF snapshots are temporary; snapshots expire after 30 minutes and are subject to admission limits. Word Scramble PDFs preserve the exact scrambled words shown in the generated preview. Word Search PDFs may use a different random layout than its preview. Both PDFs use the same snapshot until settings change or it expires.

This is a controlled deployment candidate, not a production certification. PHP 8.1 and WordPress 6.5 runtime compatibility, actual WordPress/Apache PDF delivery, and the historical snapshot 503 request stage remain unverified. Composer audit of the reconstructed dependency candidate reported no advisories, but the production dependency/security audit and LGPL legal review remain pending. See [THIRD-PARTY-NOTICES.txt](THIRD-PARTY-NOTICES.txt) for bundled notices. The plugin does not provide saved worksheets, membership integrations, analytics or an admin settings page.
