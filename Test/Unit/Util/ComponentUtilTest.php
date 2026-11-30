<?php declare(strict_types=1);

namespace Loki\Components\Test\Unit\Util;

use Loki\Components\Util\ComponentUtil;
use Loki\Components\Util\IdConvertor;
use Loki\Components\Util\Security\AjaxSignature;
use Laminas\Stdlib\Parameters;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\State;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\UrlFactory;
use Magento\Framework\View\Element\AbstractBlock;
use Magento\Framework\View\LayoutInterface;
use PHPUnit\Framework\TestCase;

class ComponentUtilTest extends TestCase
{
    public function testExcludedParamsAreRemovedFromRequestData(): void
    {
        $componentUtil = $this->getComponentUtil(
            ['id' => '42', 'utm_source' => 'x', 'utm_medium' => 'y', 'gclid' => 'z', 'form_key' => 'k', 'utmost' => 'kept'],
            ['utm_*', 'gclid', 'form_key']
        );

        $this->assertSame(['id' => '42', 'utmost' => 'kept'], $componentUtil->getRequestData()['params']);
    }

    public function testParamsAreKeptWithoutExclusions(): void
    {
        $componentUtil = $this->getComponentUtil(['id' => '42', 'utm_source' => 'x']);

        $this->assertSame(['id' => '42', 'utm_source' => 'x'], $componentUtil->getRequestData()['params']);
    }

    public function testCacheableFrontendPageIsPublic(): void
    {
        $componentUtil = $this->getComponentUtil([], [], 'frontend');

        $this->assertTrue($componentUtil->isPublicPage($this->getBlock(true)));
        $this->assertSame(AjaxSignature::BINDING_PUBLIC, $componentUtil->getComponentUpdateData($this->getBlock(true))['binding']);
    }

    public function testNonCacheableFrontendPageIsBoundToTheSession(): void
    {
        $componentUtil = $this->getComponentUtil([], [], 'frontend');

        $this->assertFalse($componentUtil->isPublicPage($this->getBlock(false)));
        $this->assertSame(AjaxSignature::BINDING_SESSION, $componentUtil->getComponentUpdateData($this->getBlock(false))['binding']);
    }

    public function testAdminPageIsNeverPublic(): void
    {
        $componentUtil = $this->getComponentUtil([], [], 'adminhtml');

        $this->assertFalse($componentUtil->isPublicPage($this->getBlock(true)));
    }

    private function getComponentUtil(
        array $params,
        array $excludedRequestParams = [],
        string $areaCode = 'frontend'
    ): ComponentUtil {
        $request = $this->createMock(HttpRequest::class);
        $request->method('getQuery')->willReturn(new Parameters($params));
        $request->method('getUserParams')->willReturn([]);

        $appState = $this->createMock(State::class);
        $appState->method('getAreaCode')->willReturn($areaCode);

        return new ComponentUtil(
            $this->createMock(UrlFactory::class),
            $request,
            $this->createMock(FormKey::class),
            new IdConvertor(),
            $this->createMock(AjaxSignature::class),
            $appState,
            $excludedRequestParams
        );
    }

    private function getBlock(bool $isCacheable): AbstractBlock
    {
        $update = new class {
            public function getHandles(): array
            {
                return ['default'];
            }

            public function getPageLayout(): string
            {
                return '';
            }
        };

        $layout = $this->createMock(LayoutInterface::class);
        $layout->method('isCacheable')->willReturn($isCacheable);
        $layout->method('getUpdate')->willReturn($update);

        $block = $this->createMock(AbstractBlock::class);
        $block->method('getLayout')->willReturn($layout);

        return $block;
    }
}
