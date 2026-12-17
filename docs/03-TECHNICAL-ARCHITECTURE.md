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

## Phase 1 implemented foundation

The current implementation contains `worksheet-generator.php` plus `includes/Autoloader.php`, `Plugin.php`, `Activator.php`, `Deactivator.php`, `Assets.php`, `GeneratorRegistry.php`, `AuthorizationPolicy.php`, and `ShortcodeController.php`. The bootstrap defines version/path constants, registers lifecycle callbacks, and initializes once on `plugins_loaded`. The registry contains only the two approved placeholder identifiers with lazy callbacks for built-in source strings. The shortcode controller validates `type`, resolves and escapes labels/messages only while returning markup during normal post-render execution, assigns unique instance IDs, and delegates access to the policy. No generator algorithm, form, REST route, database table, or PDF service exists yet.

Implemented extension hooks:

- `wsg_registered_generators`: filters an array of generator definitions before registration. Arguments: definitions array, registry object. Return: array. Callers may provide strings for `label` and `message`, which are escaped at render time, or lazy callbacks that return translated raw text using the extension's own text domain. IDs are sanitized and duplicate IDs are rejected. Callback results are escaped once by the shortcode controller; callbacks must not return pre-escaped HTML or perform work before invocation during rendering.
- `wsg_generator_access_policy`: filters the boolean action decision. Arguments: allowed boolean, action string, generator ID, context array. Return: boolean. Extensions must not treat this filter as a substitute for endpoint authorization and must not grant unknown actions/generators.

Placeholder output customization is intentionally not exposed as a hook until a real rendering contract exists. The asset manager registers `wsg-frontend` on `wp_enqueue_scripts` and also safely registers it at shortcode render time for dynamic/page-builder contexts, then enqueues it only when a shortcode renders. CSS is scoped under `.wsg-generator`; no JavaScript or jQuery is required.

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

### Translation lifecycle

The bootstrap and `plugins_loaded` initialization are translation-independent. `GeneratorRegistry::register_defaults()` creates lazy callbacks whose literal `__()` arguments are not executed during registration. `ShortcodeController::render()` invokes the callback and escapes its translated raw text only when a shortcode is rendered, which occurs after normal WordPress initialization. This supports gettext extraction, avoids double translation/escaping, and avoids WordPress 6.7+ just-in-time translation notices while preserving internationalization. Future constructors and registration callbacks must follow the same rule: do not execute `__()`, `esc_html__()`, or related translation functions before `init` unless the call is explicitly deferred.

Third-party extensions can preserve the existing string definition shape or provide a lazy callback such as `static function () { return __( 'Their label', 'their-text-domain' ); }`. The callback owns the extension's text domain; the controller owns final HTML escaping.

This follows the WordPress 6.7 internationalization guidance to defer translation calls until `init` or later: [Internationalization improvements in 6.7](https://make.wordpress.org/core/2024/10/21/i18n-improvements-6-7/).
