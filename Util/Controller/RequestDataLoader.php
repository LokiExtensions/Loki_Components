<?php declare(strict_types=1);

namespace Loki\Components\Util\Controller;

use Magento\Framework\App\Request\Http;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\DataObject;
use RuntimeException;
use Loki\Components\Util\Ajax;
use Loki\Components\Util\Security\AjaxSignature;

class RequestDataLoader
{
    public function __construct(
        private readonly RequestInterface $request,
        private readonly Ajax $ajax,
        private readonly AjaxSignature $ajaxSignature,
        private readonly int $maximumUpdates = 100
    ) {
    }

    public function load(): array
    {
        /** @var Http $request */
        $request = $this->request;
        $data = $this->isMultipart($request)
            ? $this->loadMultipartPayload($request)
            : json_decode((string)$request->getContent(), true);

        if (empty($data) || false === is_array($data)) {
            throw new RuntimeException('Not a valid request');
        }

        $this->validateSignature($data);

        return $this->sanitize($data);
    }

    private function isMultipart(Http $request): bool
    {
        $contentType = strtolower((string)$request->getHeader('Content-Type'));

        return str_starts_with($contentType, 'multipart/form-data');
    }

    /**
     * Multipart requests (like file uploads) send the regular JSON body as POST field `payload`
     */
    private function loadMultipartPayload(Http $request): mixed
    {
        if (empty($request->getPostValue()) && empty($request->getFiles()->toArray())) {
            throw new RuntimeException('The request exceeds the maximum upload size of the server');
        }

        $payload = $request->getPostValue('payload');
        if (false === is_string($payload) || $payload === '') {
            return null;
        }

        return json_decode($payload, true);
    }

    private function validateSignature(array $data): void
    {
        $input = [
            'handles' => $data['handles'] ?? [],
            'pageHandles' => $data['pageHandles'] ?? [],
            'request' => $data['request'] ?? [],
        ];

        // A missing binding is treated as a session binding by AjaxSignature, so it can not be used to lift it
        if (array_key_exists('binding', $data)) {
            $input['binding'] = $data['binding'];
        }

        $isValid = $this->ajaxSignature->verify($input, (string)($data['signature'] ?? ''));

        if (false === $isValid) {
            throw new RuntimeException('Payload was tampered with');
        }
    }

    public function mergeRequestParams(): void
    {
        $data = $this->load();
        if (empty($data['request'])) {
            return;
        }

        $requestData = new DataObject((array)$data['request']);

        /** @var HttpRequest $request */
        $request = $this->request;
        $requestUri = (string)$requestData->getRequestUri();
        if ($requestUri !== '') {
            $request->setRequestUri($requestUri);
        }
        $request->setRouteName((string)$requestData->getRouteName());
        $request->setModuleName((string)$requestData->getModuleName());
        $request->setControllerName((string)$requestData->getControllerName());
        $request->setControllerModule((string)$requestData->getControllerModule());
        $request->setActionName((string)$requestData->getActionName());

        $params = array_merge($this->request->getParams(), (array)$requestData->getParams());
        $this->request->setParams($params);
        $request->setParam('currentUri', $requestUri);
    }

    private function sanitize(array $requestData = []): array
    {
        if (false === $this->ajax->isAjax()) {
            throw new RuntimeException('Not an Alpine request');
        }

        $requiredFields = ['targets', 'handles', 'updates'];
        foreach ($requiredFields as $requiredField) {
            if (false === array_key_exists($requiredField, $requestData)) {
                throw new RuntimeException('No '.$requiredField.' in request');
            }
        }

        if (false === is_array($requestData['updates']) || count($requestData['updates']) > $this->maximumUpdates) {
            throw new RuntimeException('Too many updates in request');
        }

        if (isset($requestData['targets'])) {
            $requestData['targets'] = $this->sanitizeTargets($requestData['targets']);
        }

        if (isset($requestData['handles'])) {
            $requestData['handles'] = $this->sanitizeHandlers($requestData['handles']);
        }


        return $requestData;
    }

    private function sanitizeTargets(array $targets): array
    {
        return array_map(function ($target) {
            return preg_replace('/([^a-zA-Z0-9\-_.]+)/', '', (string)$target);
        }, $targets);
    }

    private function sanitizeHandlers(array $handlers): array
    {
        return array_map(function ($handler) {
            return preg_replace('/([^a-zA-Z0-9\-_]+)/', '', (string)$handler);
        }, $handlers);
    }
}
