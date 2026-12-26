# Loki_Components

<!-- badges.specs.start -->
<div class="github-specs-badges">

![Magento version](https://img.shields.io/badge/Magento-2.4.6%20%7C%202.4.9-orange)
![PHP version](https://img.shields.io/badge/PHP-8.2%E2%80%938.5-777BB4)
![License](https://img.shields.io/badge/License-OSL--3.0-blue)
![Latest Version](https://img.shields.io/packagist/v/loki/magento2-components)

</div>
<!-- badges.specs.end -->


**This is the main Magento 2 module for Loki Components, as is being used by the Loki Checkout suite. Loki Components are a combination of Alpine.js (JavaScript) and PHP (Magento): The package offers enhanced Alpine.js components that automate AJAX calls to be handled in the backend, complete with filtering, validation, updating multiple HTML elements at once, and much more.**

## Installation
Install this package via composer:

```bash
composer require loki/magento2-components
```

Next, enable this module:
```bash
bin/magento module:enable Loki_Components
```
## Usage
See [loki-extensions.com/docs/components](https://loki-extensions.com/docs/components)

For a lazy-loaded block using `ComponentViewModel` or a subclass, set the
boolean layout argument `lazy_load_minimal_data` to `true` to send only identity,
targets, and queue settings in the placeholder. Enable it only if the
placeholder and its Alpine initializer can run without the full component data
and the first AJAX request is safe without the initial value. The first request
still runs the normal update workflow. Leave the argument unset if the first
request must post the component's initial value or if the placeholder needs
custom JS data.

## Current status

<!-- badges.test.start -->
<div class="github-pipeline-badges">

![Static Tests](https://img.shields.io/github/actions/workflow/status/LokiExtensions/Loki_Components/static-tests.yml?label=static-tests)
![Unit Tests](https://img.shields.io/github/actions/workflow/status/LokiExtensions/Loki_Components/unit-tests.yml?label=unit-tests)
![Integration Tests](https://img.shields.io/github/actions/workflow/status/LokiExtensions/Loki_Components/integration-tests.yml?label=integration-tests)
![Playwright](https://img.shields.io/github/actions/workflow/status/LokiExtensions/Loki_Components/playwright.yml?label=playwright)
![DI Compilation](https://img.shields.io/github/actions/workflow/status/LokiExtensions/Loki_Components/compile.yml?label=compile)

</div>
<!-- badges.test.end -->
