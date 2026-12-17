# Security and Privacy

## Defensive controls

- Bound request bytes, lines, word lengths, grid dimensions, theme IDs, and PDF work before parsing.
- Normalize/validate input at the domain boundary; sanitize settings; escape every HTML, attribute, URL, JS, and PDF template context.
- Use capabilities and centralized policy for authorization, ownership checks for saved results, and nonces for CSRF. Never treat a nonce or hidden input as permission.
- REST routes require schemas, validation, authentication as appropriate, and explicit `permission_callback`; return `WP_Error`/REST responses rather than emitting raw output. WordPress guidance emphasizes this permission boundary: [routes and endpoints](https://developer.wordpress.org/plugins/rest-api/routes-endpoints/).
- Use prepared SQL and dynamic prefixes; do not interpolate identifiers or values from requests.
- Allowlist themes, fonts, media IDs, and colors. Reject arbitrary HTML, SVG, CSS, local file paths, remote image URLs, and remote stylesheets in PDF input.
- Use secure temporary files with cleanup, private/no-store headers, rate limits, bounded retries, and renderer time/memory safeguards.
- Keep logs redacted: no worksheet text, student names, tokens, raw IPs, or full request bodies. Avoid persistence by default.

## Privacy

Teachers may paste student names or other personal information. Treat all worksheet input as potentially personal data, minimize collection, do not log it, and delete temporary data promptly. If saved worksheets or usage subjects are introduced, document retention, access, export, erasure, breach response, and processor/vendor implications. Add WordPress privacy-policy text plus personal-data exporter/eraser callbacks for stored personal data.

## Threat scenarios

Test XSS through title/word/theme fields; CSRF on generation and deletion; cross-user worksheet IDs; quota bypass via retries/tabs/guest changes; cache leakage; PDF SSRF/file disclosure; memory/CPU exhaustion; dependency vulnerabilities; and unauthorized answer keys. Rate limiting is defense in depth, not a replacement for authorization.

## Uninstall

Never delete data on deactivation. Uninstall only plugin-owned data when the approved opt-in policy permits it, using explicit table/options/file targets and preserving unrelated WordPress data. Document recovery limitations before destructive deletion.
