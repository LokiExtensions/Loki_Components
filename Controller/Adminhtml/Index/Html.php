<?php

declare(strict_types=1);

namespace Loki\Components\Controller\Adminhtml\Index;

use Exception;
use InvalidArgumentException;
use RuntimeException;
use Loki\Components\Component\ComponentInterface;
use Loki\Components\Component\ComponentRegistry;
use Loki\Components\Util\Controller\ComponentUpdate;
use Loki\Components\Util\Controller\ComponentUpdateFactory;
use Loki\Components\ViewModel\Messages;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\CsrfAwareActionInterface;
use Magento\Framework\App\Request\InvalidRequestException;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\ResponseInterface;
use Magento\Framework\App\State as AppState;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Controller\Result\Json as JsonResult;
use Magento\Framework\Controller\Result\JsonFactory as JsonResultFactory;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\View\Element\AbstractBlock;
use Magento\Framework\View\LayoutInterface;
use Loki\Components\Config\Config;
use Loki\Components\Controller\HtmlResult;
use Loki\Components\Controller\HtmlResultFactory;
use Loki\Components\Exception\NoBlockFoundException;
use Loki\Components\Exception\NoComponentFoundException;
use Loki\Components\Exception\RedirectException;
use Loki\Components\Util\Controller\AdminAclResolver;
use Loki\Components\Util\Controller\AllowedTargets;
use Loki\Components\Exception\StaleSignatureException;
use Loki\Components\Util\Controller\FormKeyHeader;
use Magento\Framework\Data\Form\FormKey;
use Loki\Components\Util\Controller\LayoutLoader;
use Loki\Components\Util\Controller\RepositoryDispatcher;
use Loki\Components\Util\Controller\RenderFlag;
use Loki\Components\Util\Controller\RequestDataLoader;
use Loki\Components\Util\Controller\TargetRenderer;
use Loki\Components\Util\Security\RedirectUrl;
use Psr\Log\LoggerInterface;

class Html extends Action implements HttpPostActionInterface, CsrfAwareActionInterface
{
    public const ADMIN_RESOURCE = 'Loki_Components::index';

    public function __construct(
        Context $context,
        private readonly LayoutLoader $layoutLoader,
        private readonly RequestDataLoader $requestDataLoader,
        private readonly RepositoryDispatcher $repositoryDispatcher,
        private readonly TargetRenderer $targetRenderer,
        private readonly HtmlResultFactory $htmlResultFactory,
        private readonly JsonResultFactory $jsonResultFactory,
        private readonly Config $config,
        private readonly AppState $appState,
        private readonly LoggerInterface $logger,
        private readonly ComponentRegistry $componentRegistry,
        private readonly AuthorizationInterface $authorization,
        private readonly Messages $messages,
        private readonly ComponentUpdateFactory $componentUpdateFactory,
        private readonly RenderFlag $renderFlag,
        private readonly AllowedTargets $allowedTargets,
        private readonly AdminAclResolver $adminAclResolver,
        private readonly FormKeyHeader $formKeyHeader,
        private readonly RedirectUrl $redirectUrl,
        private readonly FormKey $formKey
    ) {
        parent::__construct($context);
    }

    public function execute(): ResultInterface|ResponseInterface
    {
        try {
            $data = $this->requestDataLoader->loadAndMergeRequestParams();
        } catch (StaleSignatureException) {
            return $this->getStaleSignatureResult();
        } catch (RuntimeException $exception) {
            return $this->getInvalidRequestResult($exception->getMessage());
        }

        try {
            $layout = $this->layoutLoader->load($data['handles'], $data['pageHandles'], true);
        } catch (RedirectException $redirectException) {
            return $this->getJsonRedirect($redirectException);
        }

        $updates = $this->enrichUpdates($data['updates'], $layout);
        $updates = $this->sortUpdates($updates);

        foreach ($updates as $update) {
            $aclResource = $this->adminAclResolver->resolve($update['block'], $this->getRequest());
            if (null === $aclResource || false === $this->authorization->isAllowed($aclResource)) {
                return $this->getAccessDeniedResult();
            }
        }

        foreach ($updates as $update) {
            try {
                $this->repositoryDispatcher->dispatch(
                    $update['component'],
                    $update['update'] ?? null
                );
            } catch (RedirectException $redirectException) {
                return $this->getJsonRedirect($redirectException);

            } catch (Exception $exception) {
                $this->logger->critical($exception);
                $this->addExceptionMessage($exception);
            }
        }

        $this->messages->syncMessages();

        $componentUpdates = $this->getComponentUpdates($updates);

        try {
            $this->repositoryDispatcher->postDispatch($layout, $componentUpdates);
        } catch (RedirectException $redirectException) {
            return $this->getJsonRedirect($redirectException);
        }

        if ($this->allowRendering($data)) {
            try {
                $targets = $this->allowedTargets->filter($data['targets'], $componentUpdates);
                $htmlParts = $this->targetRenderer->render($layout, $this->filterTargetsByAcl($layout, $targets));
            } catch (RedirectException $redirectException) {
                return $this->getJsonRedirect($redirectException);
            }

        } else {
            $htmlParts = [];
        }

        return $this->getHtmlResult($htmlParts);
    }

    private function enrichUpdates(array $updates, LayoutInterface $layout): array
    {
        $enrichedUpdates = [];
        foreach ($updates as $update) {
            if (!isset($update['blockName']) || !is_string($update['blockName'])) {
                continue;
            }

            try {
                $update['block'] = $this->getBlock($layout, $update['blockName']);
                $update['component'] = $this->componentRegistry->getComponentFromBlock($update['block']);
            } catch (NoBlockFoundException|NoComponentFoundException $exception) {
                $this->logger->critical($exception);
                continue;
            }

            $enrichedUpdates[] = $update;
        }

        return $enrichedUpdates;
    }

    private function sortUpdates(array $updates): array
    {
        if (count($updates) < 2) {
            return array_values($updates);
        }

        $priorities = [];
        foreach ($updates as $key => $update) {
            /** @var ComponentInterface $component */
            $component = $update['component'];
            $priorities[$key] = $component->getRepository()?->getPriority();
        }

        uasort($priorities, static fn (?int $a, ?int $b): int => $a <=> $b);

        return array_map(static fn (int|string $key): array => $updates[$key], array_keys($priorities));
    }

    private function getBlock(LayoutInterface $layout, string $blockName): AbstractBlock
    {
        if ($blockName === '' || $blockName === '0') {
            throw new NoBlockFoundException('Block name not specified');
        }

        $block = $layout->getBlock($blockName);
        if (false === $block instanceof AbstractBlock) {
            throw new NoBlockFoundException(
                'Block with name "' . $blockName . '" is not found'
            );
        }

        return $block;
    }

    private function getHtmlResult(array $htmlParts = []): HtmlResult
    {
        $html = '';
        foreach ($htmlParts as $htmlPart) {
            $htmlPart = preg_replace("/\r\n|\r/", "\n", $htmlPart);
            $html .= $htmlPart . "\n\n";
        }

        $htmlResult = $this->htmlResultFactory->create();
        $htmlResult->setContents($html);

        return $htmlResult;
    }

    private function getStaleSignatureResult(): JsonResult
    {
        $json = $this->jsonResultFactory->create();
        $json->setHttpResponseCode(409);
        $json->setHeader('X-Magento-Form-Key', $this->formKey->getFormKey());
        $json->setData([
            'reload' => true,
            'message' => (string)__('This page is outdated. Please reload the page.'),
        ]);

        return $json;
    }

    private function getJsonRedirect(RedirectException $redirectException): JsonResult
    {
        $message = $redirectException->getMessage();
        if ($message) {
            $this->messageManager->addErrorMessage($message);
        }

        $url = $this->redirectUrl->sanitize($redirectException->getUrl());
        if ($url === '') {
            $this->logger->warning('Unsafe redirect URL dropped: '.$redirectException->getUrl());
        }

        $json = $this->jsonResultFactory->create()->setData([
            'redirect' => $url,
        ]);

        if ($url !== '') {
            $json->setHeader('X-Loki-Redirect', $url);
        }

        return $json;
    }

    private function allowRendering(array $data): bool
    {
        return $this->renderFlag->allowRendering((array)$data['updates']);
    }

    /**
     * @return ComponentUpdate[]
     */
    private function getComponentUpdates(array $updates): array
    {
        $componentUpdates = [];
        foreach ($updates as $update) {
            $componentUpdates[] = $this->componentUpdateFactory->create([
                'block' => $update['block'],
                'component' => $update['component'],
                'componentData' => $update['update'] ?? null,
            ]);
        }

        return $componentUpdates;
    }

    private function getAccessDeniedResult(): JsonResult
    {
        $json = $this->jsonResultFactory->create();
        $json->setHttpResponseCode(403);
        $json->setData([
            'error' => true,
            'message' => (string)__('Access denied.'),
        ]);

        return $json;
    }

    private function filterTargetsByAcl(LayoutInterface $layout, array $targets): array
    {
        return array_values(array_filter($targets, function (string $target) use ($layout) {
            $block = $layout->getBlock($target);
            if (false === $block instanceof AbstractBlock) {
                return true;
            }

            $aclResource = $block->getData('acl_resource');
            if (false === is_string($aclResource) || $aclResource === '') {
                return true;
            }

            return $this->authorization->isAllowed($aclResource);
        }));
    }

    private function getInvalidRequestResult(string $message): HtmlResult
    {
        $result = $this->htmlResultFactory->create();
        $result->setHttpResponseCode(400);
        $result->setContents($message);

        return $result;
    }

    private function addExceptionMessage(Exception $exception): void
    {
        if ($exception instanceof LocalizedException || $exception instanceof InvalidArgumentException) {
            $this->messageManager->addErrorMessage(__($exception->getMessage()));

            return;
        }

        if ($this->config->isDebug() && $this->appState->getMode() === AppState::MODE_DEVELOPER) {
            $this->messageManager->addErrorMessage(
                $exception->getMessage().' ['.$exception->getFile().' line '.$exception->getLine().']'
            );

            return;
        }

        $this->messageManager->addErrorMessage(
            __('Something went wrong while processing your request. Please try again.')
        );
    }

    public function createCsrfValidationException(
        RequestInterface $request
    ): ?InvalidRequestException {
        return new InvalidRequestException($this->getResponse());
    }

    public function validateForCsrf(RequestInterface $request): ?bool
    {
        return $this->_processUrlKeys();
    }

    /**
     * The BackendValidator calls this method directly (instead of validateForCsrf()) for admin actions, so the form
     * key header needs to be applied here
     */
    public function _processUrlKeys()
    {
        $this->formKeyHeader->applyHeader($this->getRequest());

        return parent::_processUrlKeys();
    }
}
