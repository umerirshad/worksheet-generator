# Admin Settings

Expose only implemented features. All settings require a capability such as `manage_options`, use Settings API registration, sanitize on save, validate bounds/enums, and never accept executable markup or arbitrary paths.

| Section / setting | Field, default, validation | Phase |
|---|---|---|
| General: enabled generators | checkbox list, `word-scramble` and `word-search` | 9 |
| General: default title | text, empty/site name fallback, bounded and sanitized | 9 |
| Generators: input limits | integers, documented safe bounds | 9 |
| Scramble: character policy | enum, approved locale/Unicode policy only | 4/9 |
| Search: default width/height | positive integers within bounds | 5/9 |
| Search: diagonal/backward defaults | booleans, only if algorithm supports them | 5/9 |
| Themes: enabled/default theme | allowlisted IDs; no arbitrary asset URLs | 6/9 |
| PDF: paper/margins/fonts | enums/bounded values; only prototype-approved options | 7/9 |
| Branding: title/logo/color | text/media ID/color; capability and safe media validation | 6/9 |
| Access: policy mode | enum public/login/capability/provider; inactive providers unavailable | 8/9 |
| Usage: quota rules | structured bounded values; only when quota service exists | 8/9 |
| Data/privacy: retention and uninstall | explicit booleans/durations; conservative defaults | 1/9 |
| Advanced: logging/debug | enum, off by default; never raw worksheet content | 10 |

Settings for saved worksheets, membership providers, reservations, premium themes, analytics, or library-specific renderer options must not appear before their features and integrations are implemented and approved. Settings changes must invalidate relevant caches and preserve saved theme snapshots.
