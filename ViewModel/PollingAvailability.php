<?php

declare(strict_types=1);

namespace Loki\Components\ViewModel;

use Loki\Components\Polling\PollingHandlerListing;
use Magento\Framework\ObjectManager\Config\Compiled;
use Magento\Framework\ObjectManager\ConfigInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;

class PollingAvailability implements ArgumentInterface
{
    public function __construct(private readonly ConfigInterface $diConfig)
    {
    }

    public function hasHandlers(): bool
    {
        // Resolving the listing can construct session-backed handlers during page rendering.
        $type = $this->diConfig->getPreference(PollingHandlerListing::class);
        $handlers = $this->diConfig->getArguments($type)['handlers'] ?? [];
        if ($this->diConfig instanceof Compiled) {
            $handlers = $handlers['_vac_'] ?? $handlers['_v_'] ?? [];
        }

        return $handlers !== [];
    }
}
