<?php declare(strict_types=1);

namespace Loki\Components\Util\Controller;

use Laminas\Stdlib\Parameters;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\DataObject;
use RuntimeException;
use Loki\Components\Exception\StaleSignatureException;
use Loki\Components\Util\Ajax;
use Loki\Components\Util\Security\AjaxSignature;

class RequestDataLoader
{
    private const UNSIGNED_PARAMS = ['isAjax', 'form_key'];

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

        if (true === $isValid) {
            return;
        }

        $scopeHash = $data['scopeHash'] ?? null;
        if (is_string($scopeHash) && $scopeHash !== ''
            && false === hash_equals($this->ajaxSignature->getScopeHash($input), $scopeHash)) {
            throw new StaleSignatureException('Payload signature is outdated');
        }

        throw new RuntimeException('Payload was tampered with');
    }

    public function mergeRequestParams(): void
    {
        $this->loadAndMergeRequestParams();
    }

    public function loadAndMergeRequestParams(): array
    {
        $data = $this->load();
        if (empty($data['request'])) {
            return $data;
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

        $this->restrictToSignedParams($request, (array)$requestData->getParams());
        $request->setParam('currentUri', $requestUri);

        return $data;
    }

    /**
     * Only signed parameters (plus a few technical ones) are allowed, so that a request can not sneak in extra
     * parameters via the query string or POST body
     */
    private function restrictToSignedParams(HttpRequest $request, array $signedParams): void
    {
        $allowedUnsignedParams = array_flip(self::UNSIGNED_PARAMS);
        $unsignedParams = array_intersect_key($request->getParams(), $allowedUnsignedParams);

        $request->setQuery(new Parameters(array_intersect_key($request->getQuery()->toArray(), $allowedUnsignedParams)));
        $request->setPost(new Parameters(array_intersect_key($request->getPost()->toArray(), ['payload' => true])));
        $request->clearParams();
        $request->setParams(array_merge($signedParams, $unsignedParams));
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

        $requestData['pageHandles'] ??= [];
        $requestData['request'] ??= [];
        foreach (['targets', 'handles', 'pageHandles', 'updates', 'request'] as $arrayField) {
            if (false === is_array($requestData[$arrayField])) {
                throw new RuntimeException('Invalid '.$arrayField.' in request');
            }
        }

        if (count($requestData['updates']) > $this->maximumUpdates) {
            throw new RuntimeException('Too many updates in request');
        }

        $requestData['targets'] = $this->sanitizeNames($requestData['targets'], '/([^a-zA-Z0-9\-_.]+)/');
        $requestData['handles'] = $this->sanitizeNames($requestData['handles'], '/([^a-zA-Z0-9\-_]+)/');

        return $requestData;
    }

    private function sanitizeNames(array $names, string $disallowedCharacters): array
    {
        $sanitizedNames = [];
        foreach ($names as $name) {
            if (is_string($name) || is_int($name)) {
                $sanitizedNames[] = (string)preg_replace($disallowedCharacters, '', (string)$name);
            }
        }

        return $sanitizedNames;
    }
}
