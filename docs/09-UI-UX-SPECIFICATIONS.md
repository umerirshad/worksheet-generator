# UI/UX Specifications

## Layout and states

Desktop uses a two-panel card: left Options/Theme tabs with title, multiline input, generator controls, Create and Reset; right preview with Worksheet/Answer Key tabs, Regenerate, downloads, and Print. Tablet stacks or narrows panels; mobile uses one column, full-width controls, sticky action area only if it does not obscure content. The exact visual design is original and requires client branding approval.

States include empty guidance, validating, loading with disabled duplicate actions, success preview, actionable validation/error, restricted access, quota exhausted, and renderer failure. Editing any input after a result exists marks it stale, disables downloads/print for that result, and requires Create; Reset clears local state after confirmation. Regenerate uses the current valid input and replaces both worksheet and answer key atomically.

## Accessibility and compatibility

Use real labels, fieldsets/legends, keyboard-operable tabs/buttons, visible focus, logical tab order, contrast, reduced-motion support, responsive text, and no color-only answer highlighting. Announce loading, validation, generation success, and errors through an appropriately scoped live region. Focus moves to the result heading after generation and to the first invalid field on validation failure. Test screen readers and keyboard-only flows.

CSS is scoped under an instance root and avoids generic global selectors. JS stores state per instance, uses namespaced events, and does not assume one shortcode per page. Use unique IDs and `aria-controls`. Elementor receives a self-contained shortcode output and conditionally loaded assets without editor-global assumptions.

## Preview/download consistency

The UI associates every action with a result ID and input fingerprint. A changed fingerprint invalidates old download controls. The server revalidates the request and result; it never trusts a hidden result or stale browser state. Print uses the same semantic layout data, with print CSS hiding controls and retaining answer-key selection explicitly.
