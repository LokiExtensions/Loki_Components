# Isolate polling handler failures

- Date: 2026-12-13
- Status: Accepted

## Context
Independent handlers share one polling request. A single failure previously prevented the browser from receiving results from every handler.

## Decision
`Loki\Components\Controller\Index\Polling::execute()` catches failures per handler, logs them on the server and continues processing the remaining handlers. The response includes only successful results in the existing merge order.

## Consequences
If all handlers fail, the response contains the same empty array as a poll with no handlers. Integrators should use server logs to diagnose missing results rather than expecting an error response. Code constructing `Polling` directly must supply a fourth constructor argument of type `Psr\Log\LoggerInterface`.
