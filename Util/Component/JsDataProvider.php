<?php declare(strict_types=1);

namespace Loki\Components\Util\Component;

use Loki\Components\Util\Block\GetElementId;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Loki\Components\Component\ComponentInterface;
use Loki\Components\Component\ComponentViewModel;
use Loki\Components\Util\CamelCaseConvertor;
use Loki\Components\Util\IdConvertor;

class JsDataProvider implements ArgumentInterface
{
    public function __construct(
        private readonly GetElementId $getElementId,
        private readonly IdConvertor $idConvertor,
        private readonly CamelCaseConvertor $camelCaseConvertor,
    ) {
    }

    public function getComponentData(ComponentInterface $component): array
    {
        $data = $this->getComponentIdentityAndTargets($component);
        $block = $component->getBlock();
        $data['validators'] = $component->getValidators();
        $data['filters'] = $component->getFilters();

        $viewModel = $component->getViewModel();
        $viewModelData = $viewModel->getJsData();
        if ($viewModelData !== []) {
            $data = array_merge($data, $viewModelData);
        }

        // @doc
        $blockData = $block->getJsData();
        if (is_array($blockData)) {
            $data = array_merge($data, $blockData);
        }

        return $data;
    }

    public function getLazyPlaceholderData(ComponentInterface $component): array
    {
        $viewModel = $component->getViewModel();
        if (!$viewModel instanceof ComponentViewModel) {
            return $this->getComponentData($component);
        }

        $data = [
            ...$this->getComponentIdentityAndTargets($component),
            'lazyLoad' => true,
            'lazyUpdate' => $viewModel->isLazyUpdate(),
            'lazyUpdateTimeout' => $viewModel->getLazyUpdateTimeout(),
            'skipQueue' => $viewModel->isSkipQueue(),
        ];

        $blockData = (array)$component->getBlock()->getJsData();
        $overrides = array_intersect_key($blockData, $data + ['skipAjax' => false]);

        return array_replace($data, $overrides);
    }

    public function getComponentName(ComponentInterface $component): string
    {
        $block = $component->getBlock();
        $componentName = $block->getJsComponentName();
        if (!empty($componentName)) {
            return $componentName;
        }

        $viewModel = $component->getViewModel();
        $componentName = $viewModel->getJsComponentName();
        if ($componentName !== null && $componentName !== '' && $componentName !== '0') {
            return $componentName;
        }

        return 'LokiComponent';
    }

    public function getComponentId(ComponentInterface $component): string
    {
        $block = $component->getBlock();

        return $this->camelCaseConvertor->toCamelCase($block->getNameInLayout());
    }

    private function getComponentIdentityAndTargets(ComponentInterface $component): array
    {
        $block = $component->getBlock();

        return [
            'id' => $this->getComponentId($component),
            'name' => $this->getComponentName($component),
            'targets' => $this->getTargets($component),
            'blockId' => $block->getNameInLayout(),
            'elementId' => $this->getElementId->execute($block),
        ];
    }

    private function getTargets(ComponentInterface $component): array
    {
        $block = $component->getBlock();
        $targetNames = (array)$block->getTargets();

        $viewModel = $component->getViewModel();
        $targetNames = array_merge($targetNames, (array)$viewModel->getTargets());

        $targetNames = $this->convertDomIds($targetNames);
        $targetNames = array_unique($targetNames);

        return array_values($targetNames);
    }

    private function convertDomIds(array $domIds): array
    {
        foreach ($domIds as $domIdIndex => $domId) {
            $domIds[$domIdIndex] = $this->idConvertor->toElementId($domId);
        }

        return $domIds;
    }
}
