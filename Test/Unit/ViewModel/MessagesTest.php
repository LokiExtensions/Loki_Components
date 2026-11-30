<?php declare(strict_types=1);

namespace Loki\Components\Test\Unit\ViewModel;

use Loki\Components\Util\Ajax;
use Loki\Components\ViewModel\Messages;
use Magento\Framework\Escaper;
use Magento\Framework\Message\Collection;
use Magento\Framework\Message\Manager as MessageManager;
use Magento\Framework\Message\MessageInterface;
use Magento\Framework\View\Element\Message\InterpretationStrategyInterface;
use Magento\Framework\View\Element\Message\MessageConfigurationsPool;
use PHPUnit\Framework\TestCase;

class MessagesTest extends TestCase
{
    public function testReturnsEmptyJsonOutsideAjaxRequests(): void
    {
        $messageManager = $this->createMock(MessageManager::class);
        $messageManager->expects($this->never())->method('getMessages');

        $messages = $this->getMessages(
            $messageManager,
            $this->createMock(InterpretationStrategyInterface::class),
            $this->getAjax(false)
        );

        $this->assertSame('[]', $messages->getMessagesAsJson());
    }

    public function testReturnsInterpretedMessagesDuringAjaxRequests(): void
    {
        $message = $this->createMock(MessageInterface::class);
        $message->method('getType')->willReturn(MessageInterface::TYPE_ERROR);
        $message->method('getIdentifier')->willReturn(MessageInterface::DEFAULT_IDENTIFIER);

        $collection = $this->createMock(Collection::class);
        $collection->method('getItems')->willReturn([$message]);

        $messageManager = $this->createMock(MessageManager::class);
        $messageManager->expects($this->once())->method('getMessages')->with(true)->willReturn($collection);

        $interpretationStrategy = $this->createMock(InterpretationStrategyInterface::class);
        $interpretationStrategy->method('interpret')->with($message)->willReturn('Interpreted <b>error</b>');

        $messages = $this->getMessages($messageManager, $interpretationStrategy, $this->getAjax(true));

        $this->assertSame(
            [['type' => 'error', 'text' => 'Interpreted <b>error</b>']],
            json_decode($messages->getMessagesAsJson(), true)
        );
    }

    public function testMessagesCanNotCloseTheScriptElement(): void
    {
        $message = $this->createMock(MessageInterface::class);
        $message->method('getType')->willReturn(MessageInterface::TYPE_ERROR);
        $message->method('getIdentifier')->willReturn(MessageInterface::DEFAULT_IDENTIFIER);

        $collection = $this->createMock(Collection::class);
        $collection->method('getItems')->willReturn([$message]);

        $messageManager = $this->createMock(MessageManager::class);
        $messageManager->method('getMessages')->willReturn($collection);

        $text = '</script><script>alert(\'x\')</script>&amp;"';
        $interpretationStrategy = $this->createMock(InterpretationStrategyInterface::class);
        $interpretationStrategy->method('interpret')->willReturn($text);

        $json = $this->getMessages($messageManager, $interpretationStrategy, $this->getAjax(true))->getMessagesAsJson();

        $this->assertStringNotContainsString('<', $json);
        $this->assertStringNotContainsString('&', $json);
        $this->assertStringNotContainsString('\'', $json);
        $this->assertSame([['type' => 'error', 'text' => $text]], json_decode($json, true));
    }

    public function testSyncedMessagesAreKeptUntilRendered(): void
    {
        $message = $this->createMock(MessageInterface::class);
        $message->method('getType')->willReturn(MessageInterface::TYPE_SUCCESS);
        $message->method('getIdentifier')->willReturn(MessageInterface::DEFAULT_IDENTIFIER);

        $firstCollection = $this->createMock(Collection::class);
        $firstCollection->method('getItems')->willReturn([$message]);
        $emptyCollection = $this->createMock(Collection::class);
        $emptyCollection->method('getItems')->willReturn([]);

        $messageManager = $this->createMock(MessageManager::class);
        $messageManager->method('getMessages')->willReturnOnConsecutiveCalls($firstCollection, $emptyCollection);

        $interpretationStrategy = $this->createMock(InterpretationStrategyInterface::class);
        $interpretationStrategy->method('interpret')->willReturn('Saved');

        $messages = $this->getMessages($messageManager, $interpretationStrategy, $this->getAjax(true));
        $messages->syncMessages();

        $this->assertSame([['type' => 'success', 'text' => 'Saved']], json_decode($messages->getMessagesAsJson(), true));
    }

    public function testMessagesWithoutRendererAreEscaped(): void
    {
        $message = $this->createMock(MessageInterface::class);
        $message->method('getType')->willReturn(MessageInterface::TYPE_ERROR);
        $message->method('getIdentifier')->willReturn('unknownIdentifier');

        $collection = $this->createMock(Collection::class);
        $collection->method('getItems')->willReturn([$message]);

        $messageManager = $this->createMock(MessageManager::class);
        $messageManager->method('getMessages')->willReturn($collection);

        $text = '<span x-init="alert(1)">Invalid</span>';
        $interpretationStrategy = $this->createMock(InterpretationStrategyInterface::class);
        $interpretationStrategy->method('interpret')->willReturn($text);

        $escaper = $this->createMock(Escaper::class);
        $escaper->expects($this->once())
            ->method('escapeHtml')
            ->with($text, ['a', 'b', 'br', 'em', 'i', 'p', 'span', 'strong'])
            ->willReturn('<span>Invalid</span>');

        $messages = $this->getMessages($messageManager, $interpretationStrategy, $this->getAjax(true), $escaper);

        $this->assertSame([['type' => 'error', 'text' => '<span>Invalid</span>']], json_decode($messages->getMessagesAsJson(), true));
    }

    public function testMessagesWithRendererAreNotEscapedTwice(): void
    {
        $message = $this->createMock(MessageInterface::class);
        $message->method('getType')->willReturn(MessageInterface::TYPE_ERROR);
        $message->method('getIdentifier')->willReturn(MessageInterface::DEFAULT_IDENTIFIER);

        $collection = $this->createMock(Collection::class);
        $collection->method('getItems')->willReturn([$message]);

        $messageManager = $this->createMock(MessageManager::class);
        $messageManager->method('getMessages')->willReturn($collection);

        $interpretationStrategy = $this->createMock(InterpretationStrategyInterface::class);
        $interpretationStrategy->method('interpret')->willReturn('Already &amp; escaped');

        $escaper = $this->createMock(Escaper::class);
        $escaper->expects($this->never())->method('escapeHtml');

        $messages = $this->getMessages($messageManager, $interpretationStrategy, $this->getAjax(true), $escaper);

        $this->assertSame([['type' => 'error', 'text' => 'Already &amp; escaped']], json_decode($messages->getMessagesAsJson(), true));
    }

    private function getMessages(
        MessageManager $messageManager,
        InterpretationStrategyInterface $interpretationStrategy,
        Ajax $ajax,
        ?Escaper $escaper = null
    ): Messages {
        $configurationsPool = new MessageConfigurationsPool([
            MessageInterface::DEFAULT_IDENTIFIER => ['renderer' => 'escape_renderer'],
        ]);

        return new Messages(
            $messageManager,
            $interpretationStrategy,
            $ajax,
            $escaper ?? $this->createMock(Escaper::class),
            $configurationsPool
        );
    }

    private function getAjax(bool $isAjax): Ajax
    {
        $ajax = $this->createMock(Ajax::class);
        $ajax->method('isAjax')->willReturn($isAjax);

        return $ajax;
    }
}
