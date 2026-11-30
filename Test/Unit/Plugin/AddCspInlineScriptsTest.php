<?php declare(strict_types=1);

namespace Loki\Components\Test\Unit\Plugin;

use Loki\Components\Plugin\AddCspInlineScripts;
use Loki\Components\Test\Unit\Mock\BlockMock;
use PHPUnit\Framework\TestCase;
use Yireo\CspUtilities\Util\ReplaceInlineScripts;

class AddCspInlineScriptsTest extends TestCase
{
    use BlockMock;

    public function testDeprecatedPluginNoLongerTrustsScripts(): void
    {
        $replaceInlineScripts = $this->createMock(ReplaceInlineScripts::class);
        $replaceInlineScripts->expects($this->never())->method('replace');
        $replaceInlineScripts->expects($this->never())->method('replaceMarked');

        $plugin = new AddCspInlineScripts($replaceInlineScripts);
        $block = $this->getBlockMock('loki-components.script.foo');

        $this->assertSame('<script>foo</script>', $plugin->afterToHtml($block, '<script>foo</script>'));
        $this->assertSame('', $plugin->afterToHtml($block, null));
    }
}
