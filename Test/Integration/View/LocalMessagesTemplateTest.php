<?php declare(strict_types=1);

namespace Loki\Components\Test\Integration\View;

use Loki\Components\Util\Block\BlockRenderer;
use Magento\Framework\App\ObjectManager;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\LayoutInterface;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\AppIsolation;
use PHPUnit\Framework\TestCase;

#[AppArea('frontend')]
#[AppIsolation(true)]
class LocalMessagesTemplateTest extends TestCase
{
    private const BLOCK_NAME = 'loki-components.utils.local-messages';
    private const TEMPLATE = 'Loki_Components::utils/local-messages.phtml';

    public function testRendersIdBasedOnAncestorBlock(): void
    {
        $ancestorBlock = $this->createBlock('loki-components.test.ancestor');
        $this->createBlock(self::BLOCK_NAME, self::TEMPLATE);

        $html = ObjectManager::getInstance()->create(BlockRenderer::class)->html($ancestorBlock, self::BLOCK_NAME);

        $this->assertStringContainsString('id="loki-components-test-ancestor-messages"', $html);
    }

    public function testRendersUniqueIdsForDifferentAncestors(): void
    {
        $this->createBlock(self::BLOCK_NAME, self::TEMPLATE);
        $blockRenderer = ObjectManager::getInstance()->create(BlockRenderer::class);

        $html1 = $blockRenderer->html($this->createBlock('loki-components.test.ancestor1'), self::BLOCK_NAME);
        $html2 = $blockRenderer->html($this->createBlock('loki-components.test.ancestor2'), self::BLOCK_NAME);

        $this->assertStringContainsString('id="loki-components-test-ancestor1-messages"', $html1);
        $this->assertStringContainsString('id="loki-components-test-ancestor2-messages"', $html2);
    }

    public function testRendersIdWithoutAncestorBlock(): void
    {
        $html = $this->createBlock(self::BLOCK_NAME, self::TEMPLATE)->toHtml();

        $this->assertStringContainsString('id="loki-components-utils-local-messages"', $html);
        $this->assertStringNotContainsString('id=""', $html);
    }

    private function createBlock(string $name, string $template = ''): Template
    {
        $layout = ObjectManager::getInstance()->get(LayoutInterface::class);
        $block = $layout->createBlock(Template::class, $name, ['data' => ['template' => $template]]);
        $this->assertInstanceOf(Template::class, $block);

        return $block;
    }
}
