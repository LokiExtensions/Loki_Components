<?php

declare(strict_types=1);

namespace Loki\Components\Controller\Index;

use Exception;
use InvalidArgumentException;
use Magento\Framework\Exception\LocalizedException;
use Loki\Components\Component\ComponentRegistry;
use Loki\Components\Util\Controller\ComponentUpdate;
use Loki\Components\Util\Controller\ComponentUpdateFactory;
use Loki\Components\ViewModel\Messages;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\CsrfAwareActionInterface;
use Magento\Framework\App\Request\InvalidRequestException;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\ResponseInterface;
use Magento\Framework\App\State as AppState;
use Magento\Framework\Controller\Result\Json as JsonResult;
use Magento\Framework\Controller\Result\JsonFactory as JsonResultFactory;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\View\Element\AbstractBlock;
use Magento\Framework\View\LayoutInterface;
use Loki\Components\Config\Config;
use Loki\Components\Controller\HtmlResult;
use Loki\Components\Controller\HtmlResultFactory;
use Loki\Components\Exception\NoBlockFoundException;
use Loki\Components\Exception\NoComponentFoundException;
use Loki\Components\Exception\RedirectException;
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
use RuntimeException;
use Magento\Framework\Message\ManagerInterface as MessageManager;

class Html implements HttpPostActionInterface, CsrfAwareActionInterface
{
    public function __construct(
        private readonly LayoutLoader $layoutLoader,
        private readonly RequestDataLoader $requestDataLoader,
        private readonly RepositoryDispatcher $repositoryDispatcher,
        private readonly TargetRenderer $targetRenderer,
        private readonly HtmlResultFactory $htmlResultFactory,
        private readonly JsonResultFactory $jsonResultFactory,
        private readonly MessageManager $messageManager,
        private readonly Config $config,
        private readonly AppState $appState,
        private readonly LoggerInterface $logger,
        private readonly ComponentRegistry $componentRegistry,
        private readonly ComponentUpdateFactory $componentUpdateFactory,
        private readonly FormKeyHeader $formKeyHeader,
        private readonly Messages $messages,
        private readonly RenderFlag $renderFlag,
        private readonly AllowedTargets $allowedTargets,
        private readonly CustomerSession $customerSession,
        private readonly RedirectUrl $redirectUrl,
        private readonly FormKey $formKey
    ) {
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

        $updates = $this->getComponentUpdates($data['updates'], $layout);
        $updates = $this->sortUpdates($updates);

        foreach ($updates as $update) {
            try {
                $debugMessage = 'Component update: '.$update->getComponent()->getName();
                $this->logger->debug($debugMessage);

                $this->repositoryDispatcher->dispatch(
                    $update->getComponent(),
                    $update->getComponentData(),
                );

            } catch (RedirectException $redirectException) {
                return $this->getJsonRedirect($redirectException);

            } catch (Exception $exception) {
                $this->logger->critical($exception);
                $this->addExceptionMessage($exception);
            }
        }

        $this->messages->syncMessages();

        try {
            $this->repositoryDispatcher->postDispatch($layout, $updates);
        } catch (RedirectException $redirectException) {
            return $this->getJsonRedirect($redirectException);
        }

        $htmlParts = [];
        if ($this->allowRendering($data)) {
            try {
                $targets = $this->allowedTargets->filter($data['targets'], $updates);
                $htmlParts = $this->targetRenderer->render($layout, $targets, isolated: true);

            } catch (RedirectException $redirectException) {
                return $this->getJsonRedirect($redirectException);
            }
        }

        return $this->getHtmlResult($htmlParts);
    }

    /**
     * @param array $updates
     * @param LayoutInterface $layout
     *
     * @return ComponentUpdate[]
     */
    private function getComponentUpdates(array $updates, LayoutInterface $layout): array
    {
        $componentUpdates = [];
        foreach ($updates as $updateIndex => $update) {
            if (!isset($update['blockName']) || !is_string($update['blockName'])) {
                continue;
            }

            try {
                $block = $this->getBlock($layout, $update['blockName']);
                $component = $this->componentRegistry->getComponentFromBlock($block);
            } catch (NoBlockFoundException|NoComponentFoundException $exception) {
                $this->logger->critical($exception);
                $this->addExceptionMessage($exception);
                continue;
            }

            if (true === $block->getData('require_customer_login') && false === $this->customerSession->isLoggedIn()) {
                $this->messageManager->addErrorMessage(__('Please log in to continue.'));
                continue;
            }

            $componentUpdate = $this->componentUpdateFactory->create([
                'block' => $block,
                'component' => $component,
                'componentData' => $update['update'] ?? null,
            ]);

            $componentUpdates[$updateIndex] = $componentUpdate;
        }

        return $componentUpdates;
    }

    /**
     * @param ComponentUpdate[] $updates
     *
     * @return ComponentUpdate[]
     */
    private function sortUpdates(array $updates): array
    {
        if (count($updates) < 2) {
            return array_values($updates);
        }

        $priorities = [];
        foreach ($updates as $key => $update) {
            $priorities[$key] = $update->getComponent()->getRepository()?->getPriority();
        }

        uasort($priorities, static fn (?int $a, ?int $b): int => $a <=> $b);

        return array_map(static fn (int|string $key): ComponentUpdate => $updates[$key], array_keys($priorities));
    }

    private function getBlock(LayoutInterface $layout, string $blockName): AbstractBlock
    {
        if ($blockName === '' || $blockName === '0') {
            throw new NoBlockFoundException('Block name not specified');
        }

        $block = $layout->getBlock($blockName);
        if (false === $block instanceof AbstractBlock) {
            throw new NoBlockFoundException('Block with name "'.$blockName.'" is not found');
        }

        return $block;
    }

    private function getHtmlResult(array $htmlParts = []): HtmlResult
    {
        $html = '';
        foreach ($htmlParts as $htmlPart) {
            $htmlPart = preg_replace("/\r\n|\r/", "\n", $htmlPart);
            $html .= $htmlPart."\n\n";
        }

        $htmlResult = $this->htmlResultFactory->create();
        $htmlResult->setContents('<html>'.PHP_EOL.'<body>'.PHP_EOL.$html.'</body>'.PHP_EOL.'</html>');

        return $htmlResult;
    }

    private function getInvalidRequestResult(string $message): HtmlResult
    {
        $result = $this->htmlResultFactory->create();
        $result->setHttpResponseCode(400);
        $result->setContents($message);

        return $result;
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

    private function addExceptionMessage(Exception $exception): void
    {
        if ($this->config->isDebug() && $this->appState->getMode() === AppState::MODE_DEVELOPER) {
            $traceLines = explode("\n", $exception->getTraceAsString());

            $this->messageManager->addComplexErrorMessage(
                'lokiComponentException',
                [
                    'message' => (string)$exception->getMessage(),
                    'trace' => $traceLines,
                    'code' => $exception->getCode(),
                    'file' => (string)$exception->getFile(),
                    'line' => (string)$exception->getLine(),
                ]
            );

            return;
        }

        if ($exception instanceof LocalizedException || $exception instanceof InvalidArgumentException) {
            $this->messageManager->addErrorMessage(__($exception->getMessage()));

            return;
        }

        $this->messageManager->addErrorMessage(
            __('Something went wrong while processing your request. Please try again.')
        );
    }

    public function createCsrfValidationException(
        RequestInterface $request
    ): ?InvalidRequestException {

        $result = $this->htmlResultFactory->create();
        $result->setHttpResponseCode(400);
        $result->setContents('Invalid Form Key. Please refresh the page');

        return new InvalidRequestException(
            $result,
            [__('The request is not valid.')]
        );
    }

    public function validateForCsrf(RequestInterface $request): ?bool
    {
        return $this->formKeyHeader->validate($request);
    }
}
