# Keep polling redirects on the current origin

- Date: 2026-12-13
- Status: Accepted

## Context
Polling handlers can request navigation after a delay. Checking the URL scheme alone does not keep the shopper on the storefront that initiated the poll.

## Decision
`view/base/templates/script/polling.phtml` resolves the destination against the current page and accepts only HTTP or HTTPS URLs with the same origin. The delayed navigation uses the absolute URL that passed validation rather than resolving the original value again.

## Consequences
Relative links continue to work. A different scheme, host or port prevents navigation and suppresses the associated redirect warning. Handlers that previously redirected to another origin must use a separate navigation flow. Theme overrides of this template need the same validation.
