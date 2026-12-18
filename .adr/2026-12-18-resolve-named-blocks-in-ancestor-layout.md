# Resolve named blocks in the ancestor layout

- Date: 2026-12-18
- Status: Accepted

## Context
Storefront AJAX targets render in a fresh Magento layout. `BlockRenderer::get()` looked up named child fragments in the shared layout instead, so fragments such as payment rows and validation messages could be absent from the response.

## Decision
Resolve the named block in the caller's ancestor layout. Do not fall back to the shared layout when the block is missing.

## Consequences
Storefront AJAX rendering retains layout isolation and resolves fragments from the same layout as the target. No public method signature or request validation changes.
