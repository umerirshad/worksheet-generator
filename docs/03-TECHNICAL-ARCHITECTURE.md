# Technical Architecture

## Recommendation

Use a pragmatic, namespaced object-oriented plugin with a small bootstrap/composition root and PSR-4-style autoloading. Keep WordPress APIs at adapters/controllers and keep generator logic framework-independent where practical. Do not use a full application framework or mandatory membership dependency.

## Proposed layers

```mermaid
flowchart TD
  WP[WordPress hooks / shortcode / REST] --> App[Application services]
  App --> Policy[Authorization and usage policy]
  App --> Input[Normalization and validation]
  App --> Registry[Generator registry]
  Registry --> Scramble[Word Scramble module]
  Registry --> Search[Word Search module]
  Scramble --> Model[Versioned result and layout model]
  Search --> Model
  Model --> Preview[Escaped preview renderer]
  Model --> PDF[Server PDF adapter]
  WP --> Settings[Settings adapter]
  Settings --> Themes[Theme repository]
```

Core contracts should cover `GeneratorInterface`, normalized input/result value objects, `LayoutRendererInterface`, `PdfRendererInterface`, `AuthorizationPolicyInterface`, `UsageManagerInterface`, `ThemeRepositoryInterface`, and `ResultRepositoryInterface`. Phase 1 implements the authorization policy contract with a default public provider; usage, saved-result, membership, and premium-theme providers remain deferred. Interfaces are seams, not invitations to create speculative implementations.

## WordPress integration

Register the `[worksheet_generator type="word-scramble"]` and `word-search` shortcode through one controller. Validate the type against the registry. The same output must work in pages, Gutenberg shortcode blocks, and Elementor shortcode widgets. Instance IDs are generated per mount; all DOM selectors and events are instance-scoped. Assets enqueue conditionally when the shortcode is rendered, with a safe fallback for cached pages if later approved.

REST may transport generation and PDF requests, but each route is registered on `rest_api_init`, has a schema, validation callbacks, and an explicit `permission_callback`. WordPress documents that permission callbacks are required and should perform capability/authorization checks: [REST route reference](https://developer.wordpress.org/reference/functions/register_rest_route/) and [endpoint handbook](https://developer.wordpress.org/rest-api/extending-the-rest-api/adding-custom-endpoints/).

## Directory proposal (not created in Phase 0)

```text
worksheet-generator/
├── worksheet-generator.php
├── uninstall.php
├── composer.json                 # only after dependency approval
├── includes/                     # bootstrap and WordPress adapters
│   ├── Admin/
│   ├── Api/
│   ├── Application/
│   ├── Domain/
│   │   ├── Generator/
│   │   ├── Layout/
│   │   ├── Policy/
│   │   └── Theme/
│   ├── Infrastructure/
│   └── Support/
├── assets/js/                    # scoped frontend/admin modules
├── assets/css/
├── templates/
├── languages/
├── tests/{Unit,Integration,Rest,Browser,Performance}/
└── docs/
```

## Lifecycle and errors

Activation should check requirements and run only approved, versioned migrations. Deactivation should not delete data. Uninstall should be opt-in and remove only plugin-owned options, tables, and files according to the approved retention policy. Use typed domain errors mapped to safe user-facing messages and structured, redacted logs. Never expose stack traces, raw input, or personal data.

## Internationalization

Use a stable text domain, translate user-visible strings, and avoid assuming English A–Z for algorithms unless the approved locale policy says so. Font and right-to-left requirements affect PDF feasibility and must be resolved before release.
