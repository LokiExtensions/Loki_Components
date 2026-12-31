# Reload the page when AJAX signatures are outdated

## Status
Accepted

## Context
The AJAX signature rendered into a page is bound to the area, store, login state, customer group and (for non-public pages) form key. When a visitor logs in or the customer group changes while a page is open, every further update on that page is rejected (issue #8). Matching the error text in the browser is fragile, and it can not tell an outdated signature apart from a tampered payload.

## Decision
- `AjaxSignature::getScopeHash()` returns an HMAC of the current scope, made with its own derived key. The page sends it as `scopeHash` next to `signature`.
- `scopeHash` is only a hint and grants no access: a payload is accepted on a valid signature only. When the signature is invalid and the scope hash differs from the current one, `RequestDataLoader` throws `StaleSignatureException`; otherwise, also when the hash is missing, the request stays a 400 `Payload was tampered with`.
- Both `Html` controllers answer with HTTP 409 `{"reload": true, "message": "..."}` and the current `X-Magento-Form-Key` header. Nothing is saved.
- `LokiAjaxQueue` reloads the page on this signal, at most once per 30 seconds (`sessionStorage` key `loki-stale-signature-reload`), and sends nothing more once a reload has started. Past that limit it shows the message.

The server does not return fresh signatures for the old page: signing data that failed verification would defeat the signature, and the rendered content is outdated anyway.

## Consequences
- The first action after a login or group change is lost: the page reloads and the visitor repeats it.
- Unsaved input is lost by the reload, on admin pages too.
- Pages cached before this change send no `scopeHash` and get the 400 response, without a reload.
- Both `Html` controllers require a `Magento\Framework\Data\Form\FormKey` constructor argument.
