<?php declare(strict_types=1);

namespace Loki\Components\Test\Unit\Util\Block;

use Loki\Components\Util\Block\ImageRenderer;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\App\State as AppState;
use Magento\Framework\Escaper;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Directory\ReadInterface;
use Magento\Framework\View\Asset\File as AssetFile;
use Magento\Framework\View\Asset\Repository as AssetRepository;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class ImageRendererTest extends TestCase
{
    public function testRendersOfOneResolvedSourceShareAReadButKeepTheirOwnAttributes(): void
    {
        $directory = $this->createMock(ReadInterface::class);
        $directory->method('isFile')->willReturn(true);
        $reads = [];
        $directory->method('readFile')->willReturnCallback(static function (string $path) use (&$reads): string {
            $reads[] = $path;

            return match ($path) {
                'icon.svg' => '<svg width="20" class="source" onload="unsafe"><script>unsafe</script><path id="icon"/></svg>',
                'other.svg' => '<svg><path id="other"/></svg>',
            };
        });
        $asset = $this->createMock(AssetFile::class);
        $asset->method('getSourceFile')->willReturn('/magento/icon.svg');
        $assets = $this->createMock(AssetRepository::class);
        $assets->method('createAsset')->with('Vendor_Module::icon.svg')->willReturn($asset);
        $renderer = $this->createRenderer($directory, $assets);

        $first = $renderer->getByAssetId('Vendor_Module::icon.svg', [
            'width' => 32,
            'class' => 'first',
            'id' => 'first-icon',
            '@click' => 'open = "a<b&c"',
        ]);
        $second = $renderer->getByFile('icon.svg', ['width' => 48, 'class' => 'second']);
        $third = $renderer->getIconOutput('/magento/icon.svg');
        $other = $renderer->getByFile('other.svg');

        self::assertSame(
            '<svg width="32" class="first" id="first-icon" @click="open = &quot;a&lt;b&amp;c&quot;" x-ignore=""><path id="icon"/></svg>',
            trim($first, " \f\n\r\t\v\x00")
        );
        self::assertSame('<svg width="48" class="second" x-ignore=""><path id="icon"/></svg>', trim($second, " \f\n\r\t\v\x00"));
        self::assertSame('<svg width="20" class="source" x-ignore=""><path id="icon"/></svg>', trim($third, " \f\n\r\t\v\x00"));
        self::assertSame('<svg x-ignore=""><path id="other"/></svg>', trim($other, " \f\n\r\t\v\x00"));
        self::assertSame(['icon.svg', 'other.svg'], $reads);
    }

    public function testFailedSourceReadCanBeRetried(): void
    {
        $directory = $this->createMock(ReadInterface::class);
        $directory->method('isFile')->willReturn(true);
        $attempt = 0;
        $directory->expects(self::exactly(2))->method('readFile')->with('icon.svg')->willReturnCallback(
            static function () use (&$attempt): string {
                if (++$attempt === 1) {
                    throw new RuntimeException('Read failed');
                }

                return '<svg/>';
            }
        );
        $renderer = $this->createRenderer($directory, $this->createStub(AssetRepository::class));

        self::assertSame('', $renderer->getIconOutput('icon.svg'));
        self::assertSame('<svg x-ignore=""/>', trim($renderer->getIconOutput('icon.svg'), " \f\n\r\t\v\x00"));
    }

    private function createRenderer(ReadInterface $directory, AssetRepository $assets): ImageRenderer
    {
        $filesystem = $this->createStub(Filesystem::class);
        $filesystem->method('getDirectoryRead')->willReturn($directory);
        $directoryList = $this->createStub(DirectoryList::class);
        $directoryList->method('getRoot')->willReturn('/magento');
        $appState = $this->createStub(AppState::class);
        $appState->method('getMode')->willReturn(AppState::MODE_PRODUCTION);

        return new ImageRenderer($filesystem, $assets, $directoryList, $appState, new Escaper());
    }
}
