<?php
declare(strict_types=1);

namespace Loki\Components\ViewModel;

use Loki\Components\Util\Ajax;
use Magento\Framework\Escaper;
use Magento\Framework\Message\Manager as MessageManager;
use Magento\Framework\Message\MessageInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Framework\View\Element\Message\InterpretationStrategyInterface;
use Magento\Framework\View\Element\Message\MessageConfigurationsPool;

class Messages implements ArgumentInterface
{
    private const JSON_FLAGS = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;

    /**
     * Tags that are kept in messages without a renderer, matching the tags allowed by the x-safe-html directive
     */
    private const ALLOWED_TAGS = ['a', 'b', 'br', 'em', 'i', 'p', 'span', 'strong'];

    private array $messages = [];

    public function __construct(
        private readonly MessageManager $messageManager,
        private readonly InterpretationStrategyInterface $interpretationStrategy,
        private readonly Ajax $ajax,
        private readonly Escaper $escaper,
        private readonly MessageConfigurationsPool $messageConfigurationsPool
    ) {
    }

    public function syncMessages(): void
    {
        $messageCollection = $this->messageManager->getMessages(true);
        foreach ($messageCollection->getItems() as $message) {
            /** @var MessageInterface $message */
            $this->messages[] = [
                'type' => $message->getType(),
                'text' => $this->getText($message),
            ];
        }
    }

    public function getMessagesAsJson(): string
    {
        if (false === $this->ajax->isAjax()) {
            return (string)json_encode([], self::JSON_FLAGS);
        }

        $this->syncMessages();

        return (string)json_encode($this->messages, self::JSON_FLAGS);
    }

    /**
     * Messages with a configured renderer (like the EscapeRenderer of default messages) are escaped by it. Without a
     * renderer, the interpretation falls back to the raw text, which might contain user input
     */
    private function getText(MessageInterface $message): string
    {
        $text = (string)$this->interpretationStrategy->interpret($message);
        if ($this->hasRenderer($message)) {
            return $text;
        }

        return (string)$this->escaper->escapeHtml($text, self::ALLOWED_TAGS);
    }

    private function hasRenderer(MessageInterface $message): bool
    {
        $identifier = (string)$message->getIdentifier();
        if ($identifier === '') {
            return false;
        }

        return null !== $this->messageConfigurationsPool->getMessageConfiguration($identifier);
    }
}
