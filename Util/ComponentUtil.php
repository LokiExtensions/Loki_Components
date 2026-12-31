<?php declare(strict_types=1);

namespace Loki\Components\Util;

use Magento\Framework\App\Area;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\State;
use Magento\Framework\Data\Form\FormKey as FormKeyModel;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\UrlFactory;
use Magento\Framework\View\Element\AbstractBlock;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Loki\Components\Util\Security\AjaxSignature;

class ComponentUtil implements ArgumentInterface
{
    public function __construct(
        private readonly UrlFactory $urlFactory,
        private readonly RequestInterface $request,
        private readonly FormKeyModel $formKey,
        private readonly IdConvertor $idConvertor,
        private readonly AjaxSignature $ajaxSignature,
        private readonly State $appState,
        private readonly array $excludedRequestParams = []
    ) {
    }

    /**
     * @param string $blockName
     * @return string
     * @deprecated Use IdConvertor instead
     */
    public function convertToElementId(string $blockName): string
    {
        return $this->idConvertor->toElementId($blockName);
    }

    /**
     * @deprecated Use convertToElementId() instead
     */
    public function getElementIdByBlockName(string $blockName): string
    {
        return $this->idConvertor->toElementId($blockName);
    }

    public function getHandles(AbstractBlock $block): array
    {
        return $block->getLayout()->getUpdate()->getHandles();
    }

    public function getPageHandles(AbstractBlock $block): array
    {
        /** @var \Magento\Framework\View\Model\Layout\Merge $update */
        $update = $block->getLayout()->getUpdate();
        $pageLayout = $update->getPageLayout();
        if (false === is_string($pageLayout) || $pageLayout === '') {
            return [];
        }

        return [$pageLayout];
    }

    public function getRequestData(): array
    {
        /** @var Http $request */
        $request = $this->request;

        return $this->scrub([
            'params' => $this->filterParams($this->getPublicParams($request)),
            'route_name' => $request->getRouteName(),
            'module_name' => $request->getModuleName(),
            'controller_module' => $request->getControllerModule(),
            'controller_name' => $request->getControllerName(),
            'action_name' => $request->getActionName(),
            'request_uri' => $request->getRequestUri(),
        ]);
    }

    /**
     * POST values and the form key end up in the page HTML (and possibly the full page cache), so leave them out
     */
    private function getPublicParams(Http $request): array
    {
        $params = array_merge($request->getQuery()->toArray(), (array)$request->getUserParams());
        unset($params['form_key']);

        return $params;
    }

    /**
     * Remove params that are ignored by the full page cache key (like marketing params) or that are internal,
     * so that they can not be planted into the signed data of cached pages. An entry ending with "*" is a prefix
     */
    private function filterParams(array $params): array
    {
        foreach (array_keys($params) as $paramName) {
            if ($this->isExcludedParam((string)$paramName)) {
                unset($params[$paramName]);
            }
        }

        return $params;
    }

    private function isExcludedParam(string $paramName): bool
    {
        foreach ($this->excludedRequestParams as $excludedParam) {
            $excludedParam = (string)$excludedParam;
            if ($excludedParam === '') {
                continue;
            }

            if (str_ends_with($excludedParam, '*')) {
                if (str_starts_with($paramName, substr($excludedParam, 0, -1))) {
                    return true;
                }

                continue;
            }

            if ($paramName === $excludedParam) {
                return true;
            }
        }

        return false;
    }

    /**
     * Replace invalid UTF-8 (like "?foo=%FF") because it can not be JSON encoded
     */
    private function scrub(mixed $value): mixed
    {
        if (is_string($value)) {
            return mb_scrub($value, 'UTF-8');
        }

        if (false === is_array($value)) {
            return $value;
        }

        $scrubbed = [];
        foreach ($value as $key => $subValue) {
            $scrubbed[is_string($key) ? mb_scrub($key, 'UTF-8') : $key] = $this->scrub($subValue);
        }

        return $scrubbed;
    }

    public function getComponentUpdateData(AbstractBlock $block): array
    {
        return [
            'handles' => $this->getHandles($block),
            'pageHandles' => $this->getPageHandles($block),
            'request' => $this->getRequestData(),
            'binding' => $this->isPublicPage($block) ? AjaxSignature::BINDING_PUBLIC : AjaxSignature::BINDING_SESSION,
        ];
    }

    public function getSignature(AbstractBlock $block): string
    {
        return $this->ajaxSignature->sign(
            $this->getComponentUpdateData($block)
        );
    }

    public function getScopeHash(AbstractBlock $block): string
    {
        return $this->ajaxSignature->getScopeHash(
            $this->getComponentUpdateData($block)
        );
    }

    public function getPostUrl(): string
    {
        return $this->urlFactory->create()->getUrl('loki_components/index/html');
    }

    public function getPollingUrl(): string
    {
        return $this->urlFactory->create()->getUrl('loki_components/index/polling');
    }

    public function getFormHtml(AbstractBlock $block): string
    {
        /** @var AbstractBlock $formBlock */
        $formBlock = $block->getLayout()->getBlock('loki-components.form_html');
        return $formBlock
            ->setData('source_block', $block)
            ->toHtml();
    }

    public function getFormKey(): string
    {
        return $this->formKey->getFormKey();
    }

    /**
     * A public page might end up in the full page cache, so it should not contain anything bound to the session
     */
    public function isPublicPage(AbstractBlock $block): bool
    {
        if ($this->getAreaCode() !== Area::AREA_FRONTEND) {
            return false;
        }

        return $block->getLayout()->isCacheable();
    }

    private function getAreaCode(): string
    {
        try {
            return (string)$this->appState->getAreaCode();
        } catch (LocalizedException) {
            return '';
        }
    }
}
