<?php declare(strict_types=1);

namespace Loki\Components\Test\Unit\Util\Controller;

use Loki\Components\Component\Component;
use Loki\Components\Component\ComponentViewModelInterface;
use Loki\Components\Util\Controller\AllowedTargets;
use Loki\Components\Util\Controller\ComponentUpdate;
use Loki\Components\Util\DefaultTargets;
use Loki\Components\Util\IdConvertor;
use Magento\Framework\View\Element\Template;
use PHPUnit\Framework\TestCase;

class AllowedTargetsTest extends TestCase
{
    public function testConvertsDeclaredTargetsIntoBlockNames(): void
    {
        $targets = [
            'loki.checkout.shipping',
            'loki-checkout-billing',
            'loki-checkout-block-target',
            'loki-checkout-view-model-target',
            'loki-checkout-self',
            'loki-script-message-transfer',
        ];

        $this->assertSame([
            'loki.checkout.shipping',
            'loki.checkout.billing',
            'loki.checkout.block-target',
            'loki.checkout.view-model-target',
            'loki.checkout.self',
            'loki.script.message-transfer',
        ], $this->getAllowedTargets()->filter($targets, [$this->getComponentUpdate()]));
    }

    public function testDropsUndeclaredTargets(): void
    {
        $targets = ['customer_account_dashboard_info', 'loki.checkout.shipping', 'customer-account-navigation', 42, null];

        $this->assertSame(
            ['loki.checkout.shipping'],
            $this->getAllowedTargets()->filter($targets, [$this->getComponentUpdate()])
        );
    }

    public function testElementIdOnlyResolvesToTheDeclaredBlockName(): void
    {
        $this->assertSame(
            ['loki.checkout.shipping'],
            $this->getAllowedTargets()->filter(['loki-checkout-shipping', 'loki_checkout_shipping'], [$this->getComponentUpdate()])
        );
    }

    public function testRemovesDuplicates(): void
    {
        $this->assertSame(
            ['loki.checkout.shipping'],
            $this->getAllowedTargets()->filter(['loki.checkout.shipping', 'loki-checkout-shipping'], [$this->getComponentUpdate()])
        );
    }

    public function testOnlyAllowsDefaultTargetsWithoutUpdates(): void
    {
        $this->assertSame(
            ['loki.script.message-transfer'],
            $this->getAllowedTargets()->filter(['loki.checkout.shipping', 'loki-script-message-transfer'], [])
        );
    }

    public function testPreservesFirstAliasAndExactNamePrecedenceAcrossUpdates(): void
    {
        $allowedTargets = new AllowedTargets(new IdConvertor(), new DefaultTargets(['sales.total', 'cart.total']));
        $updates = [
            $this->createUpdateWithTargets(['sales_total', 'order.total', 'cart_total']),
            $this->createUpdateWithTargets(['order_total', 'cart-total']),
        ];

        $this->assertSame(
            ['order.total', 'sales.total', 'cart-total', 'order_total', 'cart.total'],
            $allowedTargets->filter([
                'order-total', 'sales-total', 'cart-total', 'order_total', 'cart.total', 'order.total', 'undeclared',
            ], $updates)
        );
    }

    public function testReplacesStringKeyedDeclarationsBeforeFilteringOrAssigningAliases(): void
    {
        $allowedTargets = new AllowedTargets(new IdConvertor(), new DefaultTargets([
            'replace' => 'previous.total',
            'remove' => 'unused.total',
            'current_total',
        ]));
        $updates = [$this->createUpdateWithTargets(['replace' => 'current.total', 'remove' => false])];

        $this->assertSame(
            ['current.total', 'current_total'],
            $allowedTargets->filter([
                'previous.total', 'previous-total', 'unused.total', 'unused-total', 'current-total', 'current_total',
            ], $updates)
        );
    }

    private function createUpdateWithTargets(array $targets): ComponentUpdate
    {
        $component = $this->createMock(Component::class);
        $component->method('getViewModel')->willReturn($this->createMock(ComponentViewModelInterface::class));
        $component->method('getTargets')->willReturn($targets);
        $block = $this->createMock(Template::class);

        return new ComponentUpdate($block, $component);
    }

    private function getAllowedTargets(): AllowedTargets
    {
        return new AllowedTargets(new IdConvertor(), new DefaultTargets(['loki.script.message-transfer']));
    }

    private function getComponentUpdate(): ComponentUpdate
    {
        $viewModel = $this->createMock(ComponentViewModelInterface::class);
        $viewModel->method('getTargets')->willReturn(['loki.checkout.view-model-target']);

        $component = $this->createMock(Component::class);
        $component->method('getName')->willReturn('loki.checkout.self');
        $component->method('getTargets')->willReturn(['loki.checkout.shipping', 'loki.checkout.billing']);
        $component->method('getViewModel')->willReturn($viewModel);

        $block = $this->createMock(Template::class);
        $block->method('getNameInLayout')->willReturn('loki.checkout.self');
        $block->method('__call')->willReturnCallback(fn (string $method) => match ($method) {
            'getTargets' => ['loki.checkout.block-target'],
            default => null,
        });

        return new ComponentUpdate($block, $component);
    }
}
