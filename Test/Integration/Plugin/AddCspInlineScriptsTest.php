<?php declare(strict_types=1);

namespace Loki\Components\Test\Integration\Plugin;

use Magento\Framework\Interception\PluginListInterface;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\LayoutInterface;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\AppIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yireo\CspUtilities\Plugin\AddCspInlineScripts as CspUtilitiesPlugin;
use Yireo\CspUtilities\Util\ReplaceInlineScripts;

#[AppArea('frontend')]
#[AppIsolation(true)]
class AddCspInlineScriptsTest extends TestCase
{
    public function testLegacyPluginIsNotRegisteredOnTemplate(): void
    {
        $pluginList = Bootstrap::getObjectManager()->get(PluginListInterface::class);
        $pluginInfo = $pluginList->get(Template::class, []);

        $this->assertArrayNotHasKey('Loki_Components::addCspInlineScripts', $pluginInfo);
    }

    #[DataProvider('getAllowedBlockNames')]
    public function testInlineScriptsOfStaticScriptBlocksAreReplaced(string $blockName): void
    {
        $html = $this->getPlugin(true)->afterToHtml($this->createBlock($blockName), '<script>foo</script>');

        $this->assertStringStartsWith('<!-- replaced -->', $html);
    }

    public static function getAllowedBlockNames(): array
    {
        return [
            ['loki-components.script.ajax-queue'],
            ['loki-components.script.component-extender'],
            ['loki-components.script.component-type.base'],
            ['loki-components.script.local-storage'],
        ];
    }

    #[DataProvider('getOtherBlockNames')]
    public function testInjectedScriptsInOtherBlocksAreNotTrusted(string $blockName): void
    {
        $html = '<div><script>alert(1)</script></div>';

        $this->assertSame($html, $this->getPlugin(false)->afterToHtml($this->createBlock($blockName), $html));
    }

    public static function getOtherBlockNames(): array
    {
        return [
            ['loki-components.utils.local-messages'],
            ['loki-components.test.dummy-html'],
            ['loki-components.script.unknown'],
            ['loki-test.script.local-storage'],
        ];
    }

    private function getPlugin(bool $expectReplace): CspUtilitiesPlugin
    {
        $replaceInlineScripts = $this->createMock(ReplaceInlineScripts::class);
        $replaceInlineScripts->expects($expectReplace ? $this->once() : $this->never())
            ->method('replace')
            ->willReturnCallback(fn (string $html) => '<!-- replaced -->' . $html);

        // Created via the ObjectManager, so that the allowedBlocks of etc/di.xml are used
        return Bootstrap::getObjectManager()->create(CspUtilitiesPlugin::class, [
            'replaceInlineScripts' => $replaceInlineScripts,
        ]);
    }

    private function createBlock(string $name): Template
    {
        $layout = Bootstrap::getObjectManager()->get(LayoutInterface::class);
        $block = $layout->createBlock(Template::class, $name);
        $this->assertInstanceOf(Template::class, $block);

        return $block;
    }
}
