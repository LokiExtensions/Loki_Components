<?php declare(strict_types=1);

namespace Loki\Components\Test\Integration\Template;

use Loki\Components\Util\Controller\LayoutLoader;
use Magento\Framework\App\ObjectManager;
use Magento\Framework\View\Element\AbstractBlock;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\AppIsolation;
use PHPUnit\Framework\TestCase;

#[AppArea('adminhtml')]
class AdminAjaxQueueTemplateTest extends TestCase
{
    #[AppIsolation(true)]
    public function testFormKeyIsNotSentViaUrl(): void
    {
        $layout = ObjectManager::getInstance()->get(LayoutLoader::class)->load(['loki_components'], [], true);
        $block = $layout->getBlock('loki-components.script.ajax-queue');
        $this->assertInstanceOf(AbstractBlock::class, $block);

        $html = (string)$block->toHtml();
        $this->assertStringNotContainsString('form_key=', $html);
        $this->assertStringContainsString("'X-Magento-Form-Key': formKey", $html);
    }
}
