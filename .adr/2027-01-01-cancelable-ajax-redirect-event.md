# Announce AJAX redirects with a cancelable event

- Date: 2027-01-01
- Status: Accepted

## Context
A component update can answer with a redirect, which `ajax-queue.phtml` followed immediately. Some integrations must finish work on the current page first, for example paying an order in an embedded payment form.

## Decision
Before following the `redirect` of a response, `ajax-queue.phtml` dispatches `loki-components.ajax.before-redirect` on `document`, with the target in `detail.url`. A listener that calls `preventDefault()` takes over: the page is not redirected. Redirects of an expired session (`ajaxExpired`) are not announced and can't be cancelled.

## Consequences
- Backward compatibility: none broken; without listeners the redirect happens as before.
- Templates and layout: `view/base/templates/script/ajax-queue.phtml` changed; overrides in themes don't dispatch the event.

## Upgrade notes
Themes that override `ajax-queue.phtml` should apply the same change.
