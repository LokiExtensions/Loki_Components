<?php

declare(strict_types=1);

namespace LokiTest\Polling;

use Loki\Components\Polling\PollingHandlerInterface;

class EmptyHandler implements PollingHandlerInterface
{
    public function execute(): array
    {
        return [];
    }
}
