<?php declare(strict_types=1);

namespace Loki\Components\Test\Unit\Controller\Index;

use Loki\Components\Controller\Index\Polling;
use Loki\Components\Polling\AbstractPollingHandler;
use Loki\Components\Polling\PollingHandlerInterface;
use Loki\Components\Polling\PollingHandlerListing;
use Loki\Components\Util\Controller\FormKeyHeader;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class PollingTest extends TestCase
{
    public function testMergesDataOfAllPollingHandlers(): void
    {
        $messageHandler = new class extends AbstractPollingHandler {
            public function execute(): array
            {
                return ['stock' => $this->getMessageData('warning', 'Low stock')];
            }
        };

        $otherHandler = $this->createStub(PollingHandlerInterface::class);
        $otherHandler->method('execute')->willReturn(['other' => ['foo' => 'bar']]);

        $this->assertSame(
            [
                'stock' => ['messageType' => 'warning', 'message' => 'Low stock'],
                'other' => ['foo' => 'bar'],
            ],
            $this->executeController([$messageHandler, $otherHandler])
        );
    }

    public function testLogsFailedHandlerAndReturnsOnlySuccessfulResults(): void
    {
        $before = $this->createStub(PollingHandlerInterface::class);
        $before->method('execute')->willReturn(['before' => true]);
        $failure = new \Error('Internal handler detail');
        $failed = $this->createStub(PollingHandlerInterface::class);
        $failed->method('execute')->willThrowException($failure);
        $after = $this->createStub(PollingHandlerInterface::class);
        $after->method('execute')->willReturn(['after' => true]);

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('error')->with(
            $this->anything(),
            ['handler' => $failed::class, 'exception' => $failure]
        );

        $this->assertSame(
            ['before' => true, 'after' => true],
            $this->executeController([$before, $failed, $after], $logger)
        );
    }

    public function testReturnsEmptyDataWithoutHandlers(): void
    {
        $this->assertSame([], $this->executeController([]));
    }

    public function testPollingHandlerListingHasNoRequiredHandlers(): void
    {
        $this->assertSame([], (new PollingHandlerListing())->getHandlers());
    }

    private function executeController(array $handlers, ?LoggerInterface $logger = null): array
    {
        $data = null;
        $json = $this->createStub(Json::class);
        $json->method('setData')->willReturnCallback(function ($value) use (&$data, $json) {
            $data = $value;
            return $json;
        });

        $jsonFactory = $this->createStub(JsonFactory::class);
        $jsonFactory->method('create')->willReturn($json);

        $controller = new Polling(
            $jsonFactory,
            new PollingHandlerListing($handlers),
            $this->createStub(FormKeyHeader::class),
            $logger ?? $this->createStub(LoggerInterface::class)
        );
        $this->assertSame($json, $controller->execute());

        return $data;
    }
}
