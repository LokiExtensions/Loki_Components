# Remove active content from inlined SVG icons

- Date: 2026-12-11
- Status: Accepted

## Context
`Loki\Components\Util\Block\ImageRenderer::getIconOutput()` reads an SVG file and returns its markup, which templates print inline into the page (for instance payment and shipping method icons in the checkout). Many of these SVG files come from third-party packages, such as payment provider modules. The markup was output as-is, so a `<script>` element, an event handler attribute like `onload` or a `javascript:` link inside a compromised or careless third-party SVG would run in the storefront, including on payment pages.

## Decision
`ImageRenderer::parseSvgAttributes()` now sanitizes the parsed SVG before the attributes of the caller are applied:

- `<script>` and `<foreignObject>` elements are removed, in any namespace;
- all attributes whose name starts with `on` (event handlers) are removed;
- `href`, `xlink:href`, `to`, `from` and `values` attributes are removed when their value (ignoring whitespace and control characters, case-insensitive) contains `javascript:`, `vbscript:` or `data:text/html`.

`<style>` elements, internal `#id` references and normal links are kept, so regular icons render unchanged. Only the file content is sanitized: attributes passed by the caller (like Alpine.js `@click`) are trusted template input and are left alone. A generic HTML sanitizer was not used, because it would require a new dependency and could break valid SVG markup.

## Consequences
- Backward compatibility: no API change.
- Changed method signatures: none (only private methods were added).
- Templates and layout: none.
- Configuration, DB schema, DI, events, API: `composer.json` now declares `ext-dom` and `ext-simplexml`, which were already needed by Magento.
- Behavior: SVG files that contain scripts, event handlers or script URLs are rendered without them.

## Upgrade notes
SVG icons that relied on inline scripts or event handler attributes no longer have them; move such behavior into the template (for instance with Alpine.js attributes passed to the renderer).
