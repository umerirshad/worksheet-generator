# PDF and Rendering

## Recommendation

Build a feasibility prototype before selecting a library. Use a shared, sanitized layout model with preview, print CSS, and server PDF adapters. Protected downloads must be generated or authorized server-side; client-side PDF is not a security boundary.

## Options

| Approach | Strengths | Risks/decision |
|---|---|---|
| Browser SVG/CSS | Fast visual feedback and crisp grid | Browser differences, print settings, bypassable export; useful preview source, not sole protected export |
| jsPDF/svg2pdf.js | Client convenience | Asset/version drift and client-only restrictions; prototype only unless requirements accept it |
| Dompdf | Pure PHP, LGPL-2.1, HTML/CSS workflow, PHP 7.1+ documented | CSS/SVG/layout limits, memory, remote-content risk; official docs recommend carefully restricted remote hosts ([docs](https://dompdf.net/documentation), [license](https://dompdf.net/download)) |
| mPDF | UTF-8 HTML-oriented and broad Unicode support | GPLv2 licensing, memory and extension requirements; verify current release/license fit ([requirements](https://github.com/mpdf/mpdf), [license](https://mpdf.github.io/about-mpdf/license.html)) |
| TCPDF | Mature server PDF feature set | API/maintenance and license evaluation required; prototype against actual worksheet layouts |
| Hybrid | Shared model plus browser preview/server PDF | More adapters, but best consistency/security balance |

No library is locked in. The prototype must compare A4/Letter, Unicode, SVG/theme backgrounds, long titles/words, multi-page output, answer highlights, memory, and security. Record exact library versions and licenses only after verification.

## Layout contract

The model defines paper size (default pending approval), printable margins, header/footer branding, title wrapping, font sizes, grid cell scale, word-bank layout, answer-key placement, page breaks, and theme snapshot. Preview, print, and PDF consume this model; PDF generation never accepts arbitrary HTML, CSS, SVG, local paths, or remote URLs from the client.

Validate submitted result data by recomputing or verifying it against normalized input and generator algorithm. Allowlist theme IDs, font IDs, image asset IDs, dimensions, and colors. Use fixed server-owned templates, no remote fetching, safe temporary directories, cleanup in success/failure paths, and `no-store` headers for protected outputs.

## Overflow rules

Long titles wrap within a fixed region; long words wrap or fail validation; grids scale down to a minimum cell/font size or paginate according to approved design. Answer keys must remain legible and coordinate highlights must not be clipped. Themes must not reduce contrast or printable area below the configured minimum.

## Open choices

Paper default, printer margins, page orientation, font licensing, RTL/CJK support, theme image policy, and whether answer keys are separate pages require approval. Do not claim PDF support until the prototype and browser/printer matrix pass.
