<?php

declare(strict_types=1);

namespace Loki\Components\Test\Unit\ViewModel;

use Loki\Components\Polling\PollingHandlerListing;
use Loki\Components\ViewModel\PollingAvailability;
use Magento\Framework\ObjectManager\Config\Compiled;
use Magento\Framework\ObjectManager\Config\Config;
use PHPUnit\Framework\TestCase;

class PollingAvailabilityTest extends TestCase
{
    public function testChecksDeveloperModeRegistrationsWithoutConstructingHandlers(): void
    {
        $config = new Config();
        $availability = new PollingAvailability($config);
        $this->assertFalse($availability->hasHandlers());

        $config->extend([
            PollingHandlerListing::class => [
                'arguments' => ['handlers' => ['test' => ['instance' => 'UninstantiableHandler']]],
            ],
        ]);
        $this->assertTrue($availability->hasHandlers());
    }

    public function testChecksCompiledRegistrationsIncludingListingPreference(): void
    {
        $config = new Compiled([
            'preferences' => [PollingHandlerListing::class => 'CustomListing'],
            'arguments' => [
                PollingHandlerListing::class => ['handlers' => ['_v_' => []]],
                'CustomListing' => ['handlers' => ['_vac_' => ['test' => ['_i_' => 'UninstantiableHandler']]]],
            ],
        ]);
        $this->assertTrue((new PollingAvailability($config))->hasHandlers());
    }

    public function testCompiledEmptyDefaultDoesNotEnablePolling(): void
    {
        $config = new Compiled([
            'arguments' => [PollingHandlerListing::class => ['handlers' => ['_v_' => []]]],
        ]);
        $this->assertFalse((new PollingAvailability($config))->hasHandlers());
    }
}
