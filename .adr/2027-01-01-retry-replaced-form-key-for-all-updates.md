# Retry every component update once when the server replaces the form key

- Date: 2027-01-01
- Status: Accepted

## Context
Logging in during a visit can leave the browser with more than one `form_key` cookie holding different values. The next component update is then rejected with HTTP 400 "Invalid Form Key", before the server can ask for a page reload because of outdated signatures. Recovery with the replacement key existed only for the lazy load of payment methods.

## Decision
`ajax-queue.phtml` retries every rejected update once with the key from the `X-Magento-Form-Key` response header. A rejected request is not processed, so sending it again does not repeat any action.

## Consequences
- Backward compatibility: none broken.
- Templates and layout: `view/base/templates/script/ajax-queue.phtml` changed; overrides in themes keep the old behavior.
- Behavior: a form key mismatch on the storefront recovers without an error message.

## Upgrade notes
Themes that override `ajax-queue.phtml` should apply the same change.
