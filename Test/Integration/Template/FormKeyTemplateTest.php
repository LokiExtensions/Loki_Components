<?php declare(strict_types=1);

namespace Loki\Components\Test\Integration\Template;

use Loki\Components\Util\Controller\LayoutLoader;
use Magento\Framework\App\ObjectManager;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\View\Element\AbstractBlock;
use Magento\Framework\View\LayoutInterface;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\AppIsolation;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[AppArea('frontend')]
class FormKeyTemplateTest extends TestCase
{
    #[AppIsolation(true)]
    #[DataProvider('getBlockNames')]
    public function testFormKeyIsNotRenderedInCacheablePages(string $blockName): void
    {
        $layout = $this->getLayout(['loki_components']);
        $this->assertTrue($layout->isCacheable());

        $this->assertStringNotContainsString($this->getFormKey(), $this->renderBlock($layout, $blockName));
    }

    #[AppIsolation(true)]
    #[DataProvider('getBlockNames')]
    public function testFormKeyIsRenderedInNonCacheablePages(string $blockName): void
    {
        $layout = $this->getLayout(['loki_components', 'loki_components_index_test']);
        $this->assertFalse($layout->isCacheable());

        $this->assertStringContainsString($this->getFormKey(), $this->renderBlock($layout, $blockName));
    }

    #[AppIsolation(true)]
    public function testFormKeyCookieIsGeneratedInTheBrowserOnCacheablePages(): void
    {
        $html = $this->renderBlock($this->getLayout(['loki_components']), 'loki-components.script.ajax-queue');

        $this->assertStringNotContainsString($this->getFormKey(), $html);
        $this->assertStringContainsString('crypto.getRandomValues', $html);
    }

    public static function getBlockNames(): array
    {
        return [
            'ajax queue' => ['loki-components.script.ajax-queue'],
            'base component type' => ['loki-components.script.component-type.base'],
        ];
    }

    private function getLayout(array $handles): LayoutInterface
    {
        return ObjectManager::getInstance()->get(LayoutLoader::class)->load($handles, [], true);
    }

    private function renderBlock(LayoutInterface $layout, string $blockName): string
    {
        $block = $layout->getBlock($blockName);
        $this->assertInstanceOf(AbstractBlock::class, $block);

        return (string)$block->toHtml();
    }

    private function getFormKey(): string
    {
        return ObjectManager::getInstance()->get(FormKey::class)->getFormKey();
    }
}
