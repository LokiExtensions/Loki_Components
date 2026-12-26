<?php declare(strict_types=1);

namespace Loki\Components\Test\Unit\Observer;

use Loki\Components\Component\Component;
use Loki\Components\Component\ComponentFactory;
use Loki\Components\Component\ComponentRegistry;
use Loki\Components\Config\XmlConfig;
use Loki\Components\Config\XmlConfig\Definition\ComponentDefinition;
use Loki\Components\Observer\AddHtmlAttributesToComponentBlock;
use Loki\Components\Test\Unit\Mock\BlockMock;
use Loki\Components\Util\Ajax;
use Loki\Components\Util\AppMode;
use Loki\Components\Util\Block\GetElementId;
use Loki\Components\Util\Component\JsDataProvider;
use Loki\Components\Util\IdConvertor;
use Magento\Framework\DataObject;
use Magento\Framework\Event;
use Magento\Framework\Event\Observer;
use PHPUnit\Framework\TestCase;

class AddHtmlAttributesToComponentBlockTest extends TestCase
{
    use BlockMock;

    public function testDoesNotReadHtmlForUnregisteredBlock(): void
    {
        $html = " \n<div>Unregistered</div>\n";
        $transport = $this->getMockBuilder(DataObject::class)
            ->setConstructorArgs([['html' => $html]])
            ->addMethods(['getHtml', 'setHtml'])
            ->getMock();
        $transport->expects($this->never())->method('getHtml');
        $transport->expects($this->never())->method('setHtml');

        $this->execute($this->getObserverWithoutComponentRetrieval(), 'unregistered.block', $transport);

        $this->assertSame($html, $transport->getData('html'));
    }

    public function testDoesNotRetrieveComponentWithoutAMatchingTag(): void
    {
        $observer = $this->getObserverWithoutComponentRetrieval();
        foreach ([" \n", '<!-- leading comment --><div></div>'] as $html) {
            $transport = new DataObject(['html' => $html]);
            $this->execute($observer, 'registered.block', $transport);
            $this->assertSame($html, $transport->getHtml());
        }
    }

    private function execute(
        AddHtmlAttributesToComponentBlock $observer,
        string $blockName,
        DataObject $transport
    ): void {
        $event = new Event(['block' => $this->getBlockMock($blockName), 'transport' => $transport]);
        $observer->execute(new Observer(['event' => $event]));
    }

    private function getObserverWithoutComponentRetrieval(): AddHtmlAttributesToComponentBlock
    {
        $config = $this->createMock(XmlConfig::class);
        $config->method('getComponentDefinitions')->willReturn([
            new ComponentDefinition('registered.block', Component::class),
        ]);
        $registry = $this->getMockBuilder(ComponentRegistry::class)
            ->setConstructorArgs([$config, $this->createMock(ComponentFactory::class), new IdConvertor()])
            ->onlyMethods(['getComponentFromBlock'])
            ->getMock();
        $registry->expects($this->never())->method('getComponentFromBlock');

        return new AddHtmlAttributesToComponentBlock(
            $registry,
            $this->createMock(JsDataProvider::class),
            $this->createMock(Ajax::class),
            $this->createMock(AppMode::class),
            new GetElementId(new IdConvertor())
        );
    }
}
