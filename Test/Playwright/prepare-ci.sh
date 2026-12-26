#!/usr/bin/env bash
set -euo pipefail

fixture="$(dirname "$0")/fixtures/Polling"
target=app/code/LokiTest/Polling
if [[ -L app/code || -L app/code/LokiTest || -e "$target" || -L "$target" ]]; then
    echo "Install the polling fixture in a disposable Magento checkout." >&2
    exit 1
fi
mkdir -p app/code/LokiTest
cp -R "$fixture" "$target"
bin/magento module:enable LokiTest_Polling
bin/magento setup:upgrade --keep-generated
