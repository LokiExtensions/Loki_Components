<?php declare(strict_types=1);

namespace Loki\Components\Test\Unit\Util\Controller;

use Loki\Components\Controller\Adminhtml\Index\Html as LokiHtmlController;
use Loki\Components\Test\Unit\Stub\AdminControllerStub;
use Loki\Components\Test\Unit\Stub\GenericAdminControllerStub;
use Loki\Components\Util\Controller\AdminAclResolver;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\Router\ActionList;
use Magento\Framework\DataObject;
use Magento\Framework\View\Element\AbstractBlock;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionException;

class AdminAclResolverTest extends TestCase
{
    public function testBlockAclResourceTakesPrecedence(): void
    {
        $resolver = $this->getResolver(AdminControllerStub::class);

        $this->assertSame('Vendor_Module::block', $resolver->resolve($this->getBlock('Vendor_Module::block'), $this->getRequest()));
    }

    public function testPageAclResourceIsUsedWithoutBlockAclResource(): void
    {
        $resolver = $this->getResolver(AdminControllerStub::class);

        $this->assertSame('Vendor_Module::page', $resolver->resolve($this->getBlock(), $this->getRequest()));
    }

    public function testActionListIsQueriedWithThePageRoute(): void
    {
        $actionList = $this->createMock(ActionList::class);
        $actionList->expects($this->once())
            ->method('get')
            ->with('Magento_Sales', 'adminhtml', 'order_create', 'index')
            ->willReturn(AdminControllerStub::class);

        $resolver = new AdminAclResolver($actionList, $this->createStub(LoggerInterface::class));
        $resolver->resolve($this->getBlock(), $this->getRequest('Magento_Sales', 'order_create', 'index'));
    }

    public function testDeniedWithoutAnyAclResource(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('warning')->with($this->stringContains('loki.test.block'));

        $resolver = $this->getResolver(null, $logger);

        $this->assertNull($resolver->resolve($this->getBlock(), $this->getRequest()));
    }

    public function testDeniedWithoutPageRoute(): void
    {
        $actionList = $this->createMock(ActionList::class);
        $actionList->expects($this->never())->method('get');

        $resolver = new AdminAclResolver($actionList, $this->createStub(LoggerInterface::class));

        $this->assertNull($resolver->resolve($this->getBlock(), $this->getRequest('', '', '')));
    }

    public function testDeniedWithGenericAdminResource(): void
    {
        $resolver = $this->getResolver(GenericAdminControllerStub::class);

        $this->assertNull($resolver->resolve($this->getBlock(), $this->getRequest()));
    }

    public function testDeniedWithLokiComponentsController(): void
    {
        $resolver = $this->getResolver(LokiHtmlController::class);

        $this->assertNull($resolver->resolve($this->getBlock(), $this->getRequest()));
    }

    public function testDeniedWithNonAdminController(): void
    {
        $resolver = $this->getResolver(DataObject::class);

        $this->assertNull($resolver->resolve($this->getBlock(), $this->getRequest()));
    }

    public function testDeniedWhenActionListFails(): void
    {
        $actionList = $this->createMock(ActionList::class);
        $actionList->method('get')->willThrowException(new ReflectionException('Broken'));

        $resolver = new AdminAclResolver($actionList, $this->createStub(LoggerInterface::class));

        $this->assertNull($resolver->resolve($this->getBlock(), $this->getRequest()));
    }

    private function getResolver(?string $className, ?LoggerInterface $logger = null): AdminAclResolver
    {
        $actionList = $this->createMock(ActionList::class);
        $actionList->method('get')->willReturn($className);

        return new AdminAclResolver($actionList, $logger ?? $this->createStub(LoggerInterface::class));
    }

    private function getBlock(?string $aclResource = null): AbstractBlock
    {
        $block = $this->createMock(AbstractBlock::class);
        $block->method('getData')->with('acl_resource')->willReturn($aclResource);
        $block->method('getNameInLayout')->willReturn('loki.test.block');

        return $block;
    }

    private function getRequest(
        string $controllerModule = 'Vendor_Module',
        string $controllerName = 'entity',
        string $actionName = 'edit'
    ): HttpRequest {
        $request = $this->createMock(HttpRequest::class);
        $request->method('getControllerModule')->willReturn($controllerModule);
        $request->method('getControllerName')->willReturn($controllerName);
        $request->method('getActionName')->willReturn($actionName);

        return $request;
    }
}
