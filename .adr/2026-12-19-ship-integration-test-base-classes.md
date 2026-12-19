# Ship integration test base classes

- Date: 2026-12-19
- Status: Accepted

## Context
Dependent modules, such as LokiCheckout_Core, extend `Loki\Components\Test\Integration\LokiComponentsTestCase` and use the other helpers in `Test/Integration`. Since `.gitattributes` excluded the whole `/Test` folder from distribution archives, a dist install of this module left these classes out and the integration tests of dependent modules failed with `Class "Loki\Components\Test\Integration\LokiComponentsTestCase" not found`.

## Decision
Include `Test/Integration` in distribution archives as an exception to the test exclusion. The other test folders stay excluded.

## Consequences
Dependent modules can run their integration tests against a dist install of this module. The archive grows by the size of the integration test helpers and tests. No runtime behavior changes.
