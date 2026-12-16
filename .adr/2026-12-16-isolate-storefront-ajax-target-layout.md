# Isolate the storefront AJAX target layout

- Date: 2026-12-16
- Status: Accepted

## Context
An AJAX component update can change which layout handles apply. The shared layout can already contain updates for the old state. Changing the handle list does not discard those updates, so the response can render stale block arguments. For example, a checkout address can retain the Swiss postcode placeholder after switching to the United States.

## Decision
`Loki\Components\Controller\Index\Html::execute()` renders response targets with an isolated layout after saving component updates. The layout is still rebuilt from the applicable handles, but it no longer reuses the shared layout's accumulated updates.

## Consequences
Storefront AJAX responses render the layout for the updated state. Target validation, public method signatures and the admin AJAX rendering path are unchanged. Storefront layout observers should act on the layout supplied by the event rather than assume it is the shared instance.
