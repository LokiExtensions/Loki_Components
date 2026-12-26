<?php declare(strict_types=1);

namespace Loki\Components\Test\Integration\Util\Block;

use Loki\Components\Util\Block\ImageRenderer;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\App\ObjectManager;
use Magento\Framework\App\State as AppState;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\LayoutInterface;
use Magento\TestFramework\Fixture\AppArea;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[AppArea('frontend')]
class ImageRendererTest extends TestCase
{
    public function testIconReturnsInlineSvgWithDefaultSize(): void
    {
        $svg = $this->getImageRenderer()->icon($this->getBlock(), 'xmark');

        $this->assertStringStartsWith('<svg', $svg);
        $this->assertStringContainsString('width="20"', $svg);
        $this->assertStringContainsString('height="20"', $svg);
        $this->assertStringContainsString('x-ignore=""', $svg);
        $this->assertStringNotContainsString('<?xml', $svg);
    }

    public function testIconSizeAndAttributesCanBeConfigured(): void
    {
        $block = $this->getBlock(['icons' => ['xmark' => ['size' => 32]]]);
        $svg = $this->getImageRenderer()->icon($block, 'xmark', ['class' => 'text-red']);

        $this->assertStringContainsString('width="32"', $svg);
        $this->assertStringContainsString('height="32"', $svg);
        $this->assertStringContainsString('class="text-red"', $svg);
    }

    public function testIconWithAssetId(): void
    {
        $svg = $this->getImageRenderer()->icon($this->getBlock(), 'Loki_Components::images/xmark');
        $this->assertStringStartsWith('<svg', $svg);
    }

    public function testRepeatedIconRendersUseEachBlocksSizeAndAttributes(): void
    {
        $renderer = $this->getImageRenderer();
        $first = $renderer->icon(
            $this->getBlock(['icons' => ['xmark' => ['size' => 32]]]),
            'xmark',
            ['class' => 'first']
        );
        $second = $renderer->icon($this->getBlock(), 'xmark');

        $this->assertStringContainsString('width="32"', $first);
        $this->assertStringContainsString('height="32"', $first);
        $this->assertStringContainsString('class="first"', $first);
        $this->assertStringContainsString('width="20"', $second);
        $this->assertStringContainsString('height="20"', $second);
        $this->assertStringNotContainsString('class="first"', $second);
    }

    public function testGetByUrl(): void
    {
        $this->assertSame(
            '<img src="https://example.com/logo.png" alt="Logo" loading="lazy" />',
            $this->getImageRenderer()->getByUrl('https://example.com/logo.png', ['alt' => 'Logo'])
        );
    }

    public function testGetByUrlEscapesAttributeValues(): void
    {
        $html = $this->getImageRenderer()->getByUrl('https://example.com/logo.png', ['alt' => 'A "quoted" <b> & co']);

        $this->assertStringContainsString('&quot;quoted&quot;', $html);
        $this->assertStringContainsString('&lt;b&gt;', $html);
        $this->assertStringContainsString('&amp;', $html);
        $this->assertStringNotContainsString('"quoted"', $html);
        $this->assertStringNotContainsString('<b>', $html);
    }

    public function testGetByUrlEscapesSrc(): void
    {
        $html = $this->getImageRenderer()->getByUrl('https://example.com/logo.png" onerror="alert(1)');

        $this->assertStringNotContainsString('" onerror="', $html);
        $this->assertStringContainsString('&quot;', $html);
    }

    public function testGetByUrlNeutralisesJavascriptSrc(): void
    {
        $html = $this->getImageRenderer()->getByUrl('javascript:alert(1)');

        $this->assertStringNotContainsString('javascript:', $html);
    }

    public function testGetByUrlDropsInvalidAttributeNames(): void
    {
        $html = $this->getImageRenderer()->getByUrl('https://example.com/logo.png', [
            'onx" y' => 'foo',
            '@click' => 'open',
            ':class' => 'cssClass',
        ]);

        $this->assertStringNotContainsString('onx', $html);
        $this->assertStringContainsString('@click="open"', $html);
        $this->assertStringContainsString(':class="cssClass"', $html);
    }

    public function testGetByUrlSkipsNonScalarAndHandlesBooleanAttributes(): void
    {
        $html = $this->getImageRenderer()->getByUrl('https://example.com/logo.png', [
            'data-list' => ['a', 'b'],
            'hidden' => true,
            'disabled' => false,
            'title' => null,
        ]);

        $this->assertSame('<img src="https://example.com/logo.png" hidden loading="lazy" />', $html);
    }

    public function testIconEscapesAttributeValues(): void
    {
        $svg = $this->getImageRenderer()->icon($this->getBlock(), 'xmark', ['class' => 'a"b<c']);

        $this->assertStringContainsString('class="a&quot;b&lt;c"', $svg);
    }

    public function testGetWithUnknownImageReturnsImageTag(): void
    {
        $this->assertStringStartsWith('<img src="/media/foo.png"', $this->getImageRenderer()->get('/media/foo.png'));
    }

    public function testGetByAssetIdOfNonSvgReturnsImageTag(): void
    {
        $html = $this->getImageRenderer()->getByAssetId('Magento_Theme::favicon.ico', ['alt' => 'Favicon']);

        $this->assertStringStartsWith('<img src="', $html);
        $this->assertStringContainsString('favicon.ico', $html);
        $this->assertStringContainsString('alt="Favicon"', $html);
    }

    public function testGetByAssetIdRejectsInvalidAssetId(): void
    {
        $this->expectException(RuntimeException::class);
        $this->getImageRenderer()->getByAssetId('not-an-asset-id');
    }

    public function testGetByFileRejectsNonSvgFile(): void
    {
        $this->expectException(RuntimeException::class);
        $this->getImageRenderer()->getByFile('/tmp/foo.png');
    }

    public function testMissingIconFileOnlyReturnsCommentInDeveloperMode(): void
    {
        $output = $this->getImageRenderer()->getIconOutput('/does/not/exist.svg');

        $appState = ObjectManager::getInstance()->get(AppState::class);
        if ($appState->getMode() === AppState::MODE_DEVELOPER) {
            $this->assertSame('<!-- Source file "/does/not/exist.svg" does not exist -->', $output);
            return;
        }

        $this->assertSame('', $output);
    }

    public function testErrorCommentCannotBeClosedEarly(): void
    {
        $output = $this->getImageRenderer()->getIconOutput('/does/not/--><script>x</script>.svg');

        $this->assertStringNotContainsString('--><script>', $output);
    }

    public function testIconOutputDoesNotReadNonSvgFiles(): void
    {
        $output = $this->getImageRenderer()->getIconOutput($this->getDirectoryList()->getRoot().'/app/etc/env.php');

        $this->assertStringNotContainsString('crypt', $output);
        $this->assertStringNotContainsString('<?php', $output);
        $this->assertStringNotContainsString('<svg', $output);
    }

    public function testSvgWithExternalEntityIsNotExpanded(): void
    {
        $file = $this->getDirectoryList()->getPath(DirectoryList::VAR_DIR).'/loki-components-xxe-test.svg';
        file_put_contents($file, '<?xml version="1.0"?><!DOCTYPE svg [<!ENTITY xxe SYSTEM "file:///etc/passwd">]>'
            .'<svg xmlns="http://www.w3.org/2000/svg"><text>&xxe;</text></svg>');

        try {
            $output = $this->getImageRenderer()->getIconOutput($file);
        } finally {
            unlink($file);
        }

        $this->assertStringNotContainsString('root:', $output);
    }

    public function testSvgActiveContentIsRemoved(): void
    {
        $output = $this->renderSvgFile(
            '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" onload="alert(1)">'
            .'<script>alert(2)</script>'
            .'<g ONclick="alert(3)"><a xlink:href=" java&#x09;script:alert(4)"><path d="M0 0h10"/></a></g>'
            .'<a href="javascript:alert(5)"><path d="M0 0h10"/></a>'
            .'<foreignObject><div xmlns="http://www.w3.org/1999/xhtml" onclick="alert(6)">x</div></foreignObject>'
            .'<set attributeName="href" to="javascript:alert(7)"/>'
            .'<animate attributeName="href" values="data:text/html,alert(8)"/>'
            .'</svg>',
            ['class' => 'icon']
        );

        $this->assertStringStartsWith('<svg', $output);
        $this->assertStringContainsString('class="icon"', $output);
        $this->assertStringNotContainsString('alert', $output);
        $this->assertStringNotContainsString('<script', $output);
        $this->assertStringNotContainsString('foreignObject', $output);
        $this->assertDoesNotMatchRegularExpression('/\son[a-z]+=/i', $output);
    }

    public function testSvgWithoutActiveContentIsKeptIntact(): void
    {
        $output = $this->renderSvgFile(
            '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" viewBox="0 0 10 10">'
            .'<style>.a{fill:red}</style><path id="p" class="a" d="M0 0h10" opacity="0.5"/>'
            .'<use xlink:href="#p"/><a href="https://example.com/"><circle r="1"/></a></svg>'
        );

        $this->assertStringContainsString('<style>.a{fill:red}</style>', $output);
        $this->assertStringContainsString('opacity="0.5"', $output);
        $this->assertStringContainsString('xlink:href="#p"', $output);
        $this->assertStringContainsString('href="https://example.com/"', $output);
    }

    public function testCallerAttributesAreNotSanitized(): void
    {
        $output = $this->renderSvgFile(
            '<svg xmlns="http://www.w3.org/2000/svg"><path d="M0 0h10"/></svg>',
            ['@click' => 'open = true']
        );

        $this->assertStringContainsString('@click="open = true"', $output);
    }

    private function renderSvgFile(string $svgContents, array $attributes = []): string
    {
        $file = $this->getDirectoryList()->getPath(DirectoryList::VAR_DIR).'/loki-components-sanitize-test.svg';
        file_put_contents($file, $svgContents);

        try {
            return $this->getImageRenderer()->getIconOutput($file, $attributes);
        } finally {
            unlink($file);
        }
    }

    private function getBlock(array $data = []): Template
    {
        $block = ObjectManager::getInstance()->get(LayoutInterface::class)->createBlock(Template::class, '', ['data' => $data]);
        $this->assertInstanceOf(Template::class, $block);

        return $block;
    }

    private function getDirectoryList(): DirectoryList
    {
        return ObjectManager::getInstance()->get(DirectoryList::class);
    }

    private function getImageRenderer(): ImageRenderer
    {
        return ObjectManager::getInstance()->create(ImageRenderer::class);
    }
}
