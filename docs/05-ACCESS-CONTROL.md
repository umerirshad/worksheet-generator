# Access Control and Usage Limits

## Phase 1 authorization foundation

Implement one centralized policy service with independent actions: view generator, generate, regenerate, preview, view answer key, download worksheet, download answer key, print, save, edit saved, delete saved, and access premium themes. Phase 1 implements the contract with a simple default public policy for the initial generator actions. Each action receives subject, generator, resource ownership, request context, and configuration, and returns allow/deny plus a safe reason.

Every server endpoint introduced in any phase must invoke the required policy before processing. REST routes also require an explicit `permission_callback`; a public callback may delegate to the default public policy, while protected actions must authenticate, authorize, and check ownership server-side. Browser controls only represent policy state and never enforce it.

The initial public policy is separate from optional registered-user configuration, role/capability restrictions, membership adapters, download quotas, and premium themes. Those are future policy providers or configuration layers, not Phase 1 dependencies. Membership adapters may eventually integrate WooCommerce Memberships/Subscriptions, Paid Memberships Pro, MemberPress, ARMember, or a custom provider, but none is mandatory or speculative implementation scope.

## Three protection boundaries

1. **Page protection** controls whether a visitor can load a page. It does not protect REST/PDF endpoints.
2. **Server endpoint authorization** is the real control for generation, saved resources, and downloads. It checks authentication, capability/policy, ownership, input, nonce/REST authentication, and quota on every request.
3. **Browser logic** improves UX only. Delivered JavaScript, hidden fields, local storage, buttons, print dialogs, screenshots, and page source can be inspected or bypassed. They cannot enforce membership, quota, or confidentiality.

## Usage limits (deferred future design)

Support unlimited, daily, weekly, monthly, lifetime, per-user, per-generator, combined, and per-membership policies. The client must decide whether worksheet and answer-key downloads share a quota; the recommended default is one combined download unit per successful authorized download, with an explicit operation type for reporting.

Define a counted download as an authorized request for which the server successfully generates and finalizes a valid PDF response before response delivery begins. This cannot prove that a device received or retained the file. Failed validation, denied authorization, server errors, and renderer failures do not count.

The future quota flow must be concurrency-safe and must never use check-then-increment:

1. Authenticate and authorize before reservation.
2. Require an idempotency key scoped to subject, operation, resource/result fingerprint, and policy period. Reject a key owned by another subject.
3. Atomically insert or lock a reservation and increment pending state only if capacity exists. Use a unique key/conflict-safe operation or transaction so concurrent tabs serialize.
4. Give the reservation an expiry. Recovery releases expired pending reservations but never finalized operations.
5. Generate within bounded time. Validation, authorization, renderer, timeout, or preparation failure marks the reservation failed/released without consuming quota.
6. On successful generation, atomically finalize the reservation before response delivery. Repeated identical keys return the recorded outcome; changed payloads with the same key are rejected.
7. Interrupted requests are reconciled by expiry/recovery. After finalization, re-download behavior follows the approved policy rather than guessing whether the device received bytes.

The server initiating a successful response cannot prove successful file receipt by the user's device. Do not create quota or reservation tables during Phase 0 or the initial public release merely to support this deferred feature; introduce purpose-built schema only when quotas are approved.

Use site timezone for calendar boundaries, store timestamps in UTC, calculate period keys with WordPress timezone rules, and test DST transitions. Guest limits are weaker and privacy-sensitive; avoid raw IP storage, document identifier retention, and accept that clearing cookies or changing networks can evade them. Set `Cache-Control: private, no-store` for protected responses and ensure page/CDN caches never serve personalized PDFs. Conflict-safe database operations and recovery behavior must be documented before quota implementation.

## Authorization requirements

Nonces mitigate CSRF but are not authorization. REST `permission_callback` and endpoint code must authorize independently. Resource IDs must be unguessable or ownership-checked; never trust user IDs, quota values, theme IDs, or result data from the browser. See [security](10-SECURITY-AND-PRIVACY.md) and [database design](04-DATABASE-DESIGN.md).
