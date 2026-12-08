# Changelog

## 0.2.0 - 2026-12-08

- `prepare()` on every API: build requests without sending them (`PendingRequest`), send them with your own
  client (concurrently, from a queue...) and `parse()` the response into the typed result or exception.
- Lists and maps of models never contain null entries.

## 0.1.0 - 2026-12-08

First public release. Unofficial; the API may change before 1.0.

- HubSpot API version 2026-09, generated from HubSpot's OpenAPI specs: 71 APIs, 730 operations, 869 models.
- CRM objects (contacts, companies, deals, tickets, custom objects...) through one generic API with shortcuts.
- Lazy pagination (`listAll()`, `searchAll()`), multipart uploads and imports, form and text bodies.
- Typed exceptions; rate limit state on every response; no automatic retry (opt-in `RetryPolicy::safe()`).
- Authentication: service keys, private app tokens, OAuth with automatic token refresh (`HubSpot::oauth()`).
- Webhook signature verification (v3, v2, v1).
- Response models type fields as nullable except `id`: HubSpot omits fields its specs declare required.
