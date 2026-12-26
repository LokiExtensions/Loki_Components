<?php declare(strict_types=1);

namespace Loki\Components\Test\Unit\Controller;

use Loki\Components\Component\Component;
use Loki\Components\Component\ComponentRepositoryInterface;
use Loki\Components\Controller\Adminhtml\Index\Html as AdminHtml;
use Loki\Components\Controller\Index\Html as FrontendHtml;
use Loki\Components\Util\Controller\ComponentUpdate;
use Magento\Framework\View\Element\AbstractBlock;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

class HtmlUpdateOrderTest extends TestCase
{
    public function testFrontendPrecomputesPrioritiesAndPreservesLegacyOrder(): void
    {
        $this->assertUpdateOrder(FrontendHtml::class);
    }

    public function testAdminPrecomputesPrioritiesAndPreservesLegacyOrder(): void
    {
        $this->assertUpdateOrder(AdminHtml::class);
    }

    public function testSortReindexesSingletonWithoutReadingPriority(): void
    {
        $component = $this->createMock(Component::class);
        $component->expects($this->never())->method('getRepository');

        foreach ([FrontendHtml::class, AdminHtml::class] as $controllerClass) {
            $update = $this->createUpdate($controllerClass, $component, 'single');
            $this->assertSame([], $this->sortUpdates($controllerClass, []));
            $this->assertSame([$update], $this->sortUpdates($controllerClass, [7 => $update]));
        }
    }

    private function assertUpdateOrder(string $controllerClass): void
    {
        $priorities = [
            'positive' => 4,
            'zero-first' => 0,
            'missing' => null,
            'negative' => -3,
            'zero-last' => 0,
        ];
        $updates = [];
        foreach ($priorities as $name => $priority) {
            $repository = null;
            if ($priority !== null) {
                $repository = $this->createMock(ComponentRepositoryInterface::class);
                $repository->expects($this->once())->method('getPriority')->willReturn($priority);
            }

            $component = $this->createMock(Component::class);
            $component->expects($this->once())->method('getRepository')->willReturn($repository);
            $updates[$name] = $this->createUpdate($controllerClass, $component, $name);
        }

        // The nullable comparison is not equivalent to sorting numeric priorities with a zero fallback.
        $this->assertSame([
            $updates['zero-first'],
            $updates['missing'],
            $updates['negative'],
            $updates['zero-last'],
            $updates['positive'],
        ], $this->sortUpdates($controllerClass, $updates));
    }

    private function createUpdate(
        string $controllerClass,
        Component $component,
        string $data
    ): ComponentUpdate|array {
        $block = $this->createMock(AbstractBlock::class);

        return $controllerClass === FrontendHtml::class
            ? new ComponentUpdate($block, $component, $data)
            : ['block' => $block, 'component' => $component, 'update' => $data];
    }

    private function sortUpdates(string $controllerClass, array $updates): array
    {
        $class = new ReflectionClass($controllerClass);

        return $class->getMethod('sortUpdates')->invoke($class->newInstanceWithoutConstructor(), $updates);
    }
}
