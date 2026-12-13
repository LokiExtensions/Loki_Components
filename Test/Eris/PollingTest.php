<?php
declare(strict_types=1);

namespace Loki\Components\Test\Eris;

use Eris\Generators;
use Eris\TestTrait;
use Loki\Components\Controller\Index\Polling;
use Loki\Components\Polling\PollingHandlerInterface;
use Loki\Components\Polling\PollingHandlerListing;
use Loki\Components\Util\Controller\FormKeyHeader;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

class PollingTest extends TestCase
{
    use TestTrait;

    public function testFailuresDoNotChangeTheOrderOrDataOfSuccessfulHandlers(): void
    {
        $this->forAll(Generators::vector(5, Generators::bool()))->then(function (array $failures): void {
            $handlers = [];
            $expected = [];
            foreach ($failures as $index => $fails) {
                $handler = $this->createStub(PollingHandlerInterface::class);
                if ($fails) {
                    $handler->method('execute')->willThrowException(new RuntimeException());
                } else {
                    $message = ['message' => (string)$index];
                    $handler->method('execute')->willReturn([$message]);
                    $expected[] = $message;
                }
                $handlers[] = $handler;
            }

            $json = $this->createMock(Json::class);
            $json->expects($this->once())->method('setData')->with($this->identicalTo($expected))->willReturnSelf();
            $factory = $this->createStub(JsonFactory::class);
            $factory->method('create')->willReturn($json);
            $controller = new Polling(
                $factory,
                new PollingHandlerListing($handlers),
                $this->createStub(FormKeyHeader::class),
                new NullLogger()
            );
            $controller->execute();
        });
    }
}
