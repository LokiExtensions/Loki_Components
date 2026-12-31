<?php declare(strict_types=1);

namespace Loki\Components\Test\Integration\Util\Controller;

use Laminas\Http\Headers;
use Laminas\Stdlib\Parameters;
use Loki\Components\Exception\StaleSignatureException;
use Loki\Components\Util\Controller\RequestDataLoader;
use Loki\Components\Util\Security\AjaxSignature;
use Magento\Customer\Model\Context as CustomerContext;
use Magento\Framework\App\Http\Context as HttpContext;
use Magento\Framework\App\ObjectManager;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\AppIsolation;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Loki\Components\Util\Ajax;

#[AppArea('frontend')]
class RequestDataLoaderTest extends TestCase
{
    public function testLoadWithoutValidAjaxHeader()
    {
        $requestDataLoader = $this->getRequestDataLoader();
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Not a valid request');
        $requestDataLoader->load();
    }

    public function testLoadWithoutValidInput()
    {
        $requestData = [];
        $requestDataLoader = $this->getRequestDataLoader($requestData, $this->getValidHeaders());
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Not a valid request');
        $requestDataLoader->load();
    }

    public function testLoadWithValidData()
    {
        $requestData = $this->getEmptyRequestData();

        $signData = [
            'handles' => $requestData['handles'] ?? [],
            'pageHandles' => $requestData['pageHandles'] ?? [],
            'request' => $requestData['request'] ?? [],
        ];

        $requestData['signature'] = $this->getAjaxSignature()->sign($signData);
        $requestDataLoader = $this->getRequestDataLoader($requestData, $this->getValidHeaders());
        $data = $requestDataLoader->load();
        $this->assertNotEmpty($data);
    }

    public function testLoadWithTamperedPayload()
    {
        $requestData = $this->getEmptyRequestData();

        $signData = [
            'handles' => $requestData['handles'] ?? [],
            'pageHandles' => $requestData['pageHandles'] ?? [],
            'request' => $requestData['request'] ?? [],
        ];

        $requestData['signature'] = $this->getAjaxSignature()->sign($signData);

        $requestData['handles'] = ['tampered_handle'];

        $requestDataLoader = $this->getRequestDataLoader($requestData, $this->getValidHeaders());
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Payload was tampered with');
        $requestDataLoader->load();
    }

    #[AppIsolation(true)]
    public function testLoadWithSignatureThatIsStaleAfterLogin()
    {
        $requestData = $this->getScopedRequestData();
        $this->logIn();

        $requestDataLoader = $this->getRequestDataLoader($requestData, $this->getValidHeaders());
        $this->expectException(StaleSignatureException::class);
        $requestDataLoader->load();
    }

    public function testLoadWithTamperedPayloadAndUnchangedScope()
    {
        $requestData = $this->getScopedRequestData();
        $requestData['handles'] = ['tampered_handle'];

        $this->assertTampered($requestData);
    }

    #[AppIsolation(true)]
    public function testLoadWithChangedScopeAndWithoutScopeHash()
    {
        $requestData = $this->getScopedRequestData();
        unset($requestData['scopeHash']);
        $this->logIn();

        $this->assertTampered($requestData);
    }

    public function testLoadWithInvalidScopeHashType()
    {
        $requestData = $this->getScopedRequestData();
        $requestData['handles'] = ['tampered_handle'];
        $requestData['scopeHash'] = ['foo'];

        $this->assertTampered($requestData);
    }

    private function getScopedRequestData(): array
    {
        $requestData = $this->getSignedRequestData([]);
        $requestData['scopeHash'] = $this->getAjaxSignature()->getScopeHash([]);

        return $requestData;
    }

    private function logIn(): void
    {
        ObjectManager::getInstance()->get(HttpContext::class)->setValue(CustomerContext::CONTEXT_AUTH, true, false);
    }

    private function assertTampered(array $requestData): void
    {
        $requestDataLoader = $this->getRequestDataLoader($requestData, $this->getValidHeaders());

        try {
            $requestDataLoader->load();
            $this->fail('Expected the payload to be rejected');
        } catch (RuntimeException $exception) {
            $this->assertNotInstanceOf(StaleSignatureException::class, $exception);
            $this->assertSame('Payload was tampered with', $exception->getMessage());
        }
    }

    public function testLoadWithPublicSignature()
    {
        $requestData = $this->getEmptyRequestData();
        $requestData['binding'] = AjaxSignature::BINDING_PUBLIC;
        $requestData['signature'] = $this->getAjaxSignature()->sign([
            'handles' => $requestData['handles'] ?? [],
            'pageHandles' => $requestData['pageHandles'] ?? [],
            'request' => $requestData['request'] ?? [],
            'binding' => AjaxSignature::BINDING_PUBLIC,
        ]);

        $data = $this->getRequestDataLoader($requestData, $this->getValidHeaders())->load();
        $this->assertNotEmpty($data);
    }

    public function testLoadWithSessionSignatureMadePublic()
    {
        $requestData = $this->getEmptyRequestData();
        $requestData['signature'] = $this->getAjaxSignature()->sign([
            'handles' => $requestData['handles'] ?? [],
            'pageHandles' => $requestData['pageHandles'] ?? [],
            'request' => $requestData['request'] ?? [],
        ]);

        $requestData['binding'] = AjaxSignature::BINDING_PUBLIC;

        $requestDataLoader = $this->getRequestDataLoader($requestData, $this->getValidHeaders());
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Payload was tampered with');
        $requestDataLoader->load();
    }

    public function testLoadWithMissingSignature()
    {
        $requestData = $this->getEmptyRequestData();

        $requestDataLoader = $this->getRequestDataLoader($requestData, $this->getValidHeaders());
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Payload was tampered with');
        $requestDataLoader->load();
    }

    public function testLoadWithMultipartPayload()
    {
        $requestDataLoader = $this->getMultipartRequestDataLoader(['payload' => json_encode($this->getSignedRequestData([]))]);

        $data = $requestDataLoader->load();
        $this->assertSame([], $data['updates']);
    }

    public function testLoadWithTamperedMultipartPayload()
    {
        $requestData = $this->getSignedRequestData([]);
        $requestData['handles'] = ['tampered_handle'];
        $requestDataLoader = $this->getMultipartRequestDataLoader(['payload' => json_encode($requestData)]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Payload was tampered with');
        $requestDataLoader->load();
    }

    public function testLoadAndMergeWithInvalidMultipartPayload()
    {
        $requestDataLoader = $this->getMultipartRequestDataLoader(['payload' => '"just a string"']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Not a valid request');
        $requestDataLoader->loadAndMergeRequestParams();
    }

    public function testLoadAndMergeWithEmptyMultipartRequest()
    {
        $requestDataLoader = $this->getMultipartRequestDataLoader([]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('The request exceeds the maximum upload size of the server');
        $requestDataLoader->loadAndMergeRequestParams();
    }

    public function testPayloadIsIgnoredWithoutMultipartContentType()
    {
        $httpRequest = $this->getHttpRequest();
        $requestDataLoader = $this->getRequestDataLoader([], $this->getValidHeaders(), $httpRequest);
        $httpRequest->setContent('');
        $httpRequest->setPostValue('payload', json_encode($this->getSignedRequestData([])));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Not a valid request');
        $requestDataLoader->load();
    }

    private function getMultipartRequestDataLoader(array $postValues): RequestDataLoader
    {
        $httpRequest = $this->getHttpRequest();
        $headers = $this->getValidHeaders();
        $headers['Content-Type'] = 'multipart/form-data; boundary=----loki';
        $requestDataLoader = $this->getRequestDataLoader([], $headers, $httpRequest);
        $httpRequest->setContent('');
        foreach ($postValues as $name => $value) {
            $httpRequest->setPostValue($name, $value);
        }

        return $requestDataLoader;
    }

    public function testMergeRequestParamsUsesOriginalRequestUri()
    {
        $httpRequest = $this->getHttpRequest();
        $requestDataLoader = $this->getRequestDataLoader(
            $this->getSignedRequestData(['request_uri' => '/foo/bar?baz=1']),
            $this->getValidHeaders(),
            $httpRequest
        );

        $requestDataLoader->mergeRequestParams();

        $this->assertSame('/foo/bar?baz=1', $httpRequest->getRequestUri());
        $this->assertSame('/foo/bar?baz=1', $httpRequest->getParam('currentUri'));
    }

    public function testMergeRequestParamsKeepsRequestUriWhenOriginalIsEmpty()
    {
        $httpRequest = $this->getHttpRequest();
        $httpRequest->setRequestUri('/loki_components/index/html');
        $requestDataLoader = $this->getRequestDataLoader(
            $this->getSignedRequestData(['request_uri' => '', 'route_name' => 'cms']),
            $this->getValidHeaders(),
            $httpRequest
        );

        $requestDataLoader->mergeRequestParams();

        $this->assertSame('/loki_components/index/html', $httpRequest->getRequestUri());
    }

    public function testMergeRequestParamsPrefersSignedParams()
    {
        $httpRequest = $this->getHttpRequest();
        $httpRequest->setParams(['id' => '666', 'extra' => 'live']);
        $requestDataLoader = $this->getRequestDataLoader(
            $this->getSignedRequestData(['params' => ['id' => '42']]),
            $this->getValidHeaders(),
            $httpRequest
        );

        $requestDataLoader->mergeRequestParams();

        $this->assertSame('42', $httpRequest->getParam('id'));
        $this->assertNull($httpRequest->getParam('extra'));
    }

    public function testMergeRequestParamsDropsUnsignedQueryAndPostParams()
    {
        $httpRequest = $this->getHttpRequest();
        $httpRequest->setQueryValue(['order_id' => '5', 'isAjax' => 'true', 'form_key' => 'abc']);
        $requestDataLoader = $this->getRequestDataLoader(
            $this->getSignedRequestData(['params' => ['id' => '42']]),
            $this->getValidHeaders(),
            $httpRequest
        );
        $httpRequest->setPostValue('customer_id', '7');

        $requestDataLoader->mergeRequestParams();

        $this->assertNull($httpRequest->getParam('order_id'));
        $this->assertNull($httpRequest->getParam('customer_id'));
        $this->assertArrayNotHasKey('order_id', $httpRequest->getParams());
        $this->assertArrayNotHasKey('customer_id', $httpRequest->getParams());
        $this->assertSame('42', $httpRequest->getParam('id'));
        $this->assertSame('true', $httpRequest->getParam('isAjax'));
        $this->assertSame('abc', $httpRequest->getParam('form_key'));
    }

    public function testMergeRequestParamsKeepsMultipartPayload()
    {
        $requestData = $this->getSignedRequestData(['params' => ['id' => '42']]);
        $requestDataLoader = $this->getMultipartRequestDataLoader([
            'payload' => json_encode($requestData),
            'customer_id' => '7',
        ]);

        $requestDataLoader->mergeRequestParams();

        $this->assertSame([], $requestDataLoader->load()['updates']);
        $this->assertSame('42', $requestDataLoader->load()['request']['params']['id']);
    }

    public function testSignedCurrentUriParamDoesNotOverruleRequestUri()
    {
        $httpRequest = $this->getHttpRequest();
        $requestDataLoader = $this->getRequestDataLoader(
            $this->getSignedRequestData(['request_uri' => '/foo/bar', 'params' => ['currentUri' => 'evil_index']]),
            $this->getValidHeaders(),
            $httpRequest
        );

        $requestDataLoader->mergeRequestParams();

        $this->assertSame('/foo/bar', $httpRequest->getParam('currentUri'));
    }

    #[DataProvider('getPayloadTransports')]
    public function testLoadsAndMergesValidatedPayloadOnce(bool $multipart): void
    {
        $data = $this->getSignedRequestData([
            'request_uri' => '/foo/bar?id=42',
            'route_name' => 'cms',
            'params' => ['id' => '42', 'currentUri' => '/ignored'],
        ]);
        $data['targets'] = ['foo.bar!', ['ignored']];
        $request = $this->getHttpRequest();
        $payload = $this->setPayload($request, $data, $multipart);
        $files = $multipart ? ['attachment' => ['name' => 'example.txt', 'error' => UPLOAD_ERR_OK]] : [];
        $request->setFiles(new Parameters($files));
        $request->setQueryValue(['id' => 'live', 'extra_query' => 'ignored', 'isAjax' => '1']);
        $request->setPostValue('extra_post', 'ignored');
        $request->setPostValue('form_key', 'test-form-key');

        $signature = $this->getAjaxSignature();
        $verifier = $this->createMock(AjaxSignature::class);
        $verifier->expects($this->once())->method('verify')->willReturnCallback($signature->verify(...));
        $loader = new RequestDataLoader($request, new Ajax($request), $verifier);

        $loaded = $loader->loadAndMergeRequestParams();

        $data['targets'] = ['foo.bar'];
        $this->assertSame($data, $loaded);
        $this->assertSame('cms', $request->getRouteName());
        $this->assertSame('/foo/bar?id=42', $request->getRequestUri());
        $this->assertSame('/foo/bar?id=42', $request->getParam('currentUri'));
        $this->assertSame('42', $request->getParam('id'));
        $this->assertSame('1', $request->getParam('isAjax'));
        $this->assertSame('test-form-key', $request->getParam('form_key'));
        $this->assertNull($request->getParam('extra_query'));
        $this->assertSame($multipart ? ['payload' => $payload] : [], $request->getPostValue());
        $this->assertSame($files, $request->getFiles()->toArray());
    }

    #[DataProvider('getPayloadTransports')]
    public function testLoadAndMergeRejectsTamperedPayloadBeforeMutatingRequest(bool $multipart): void
    {
        $data = $this->getSignedRequestData(['request_uri' => '/original']);
        $data['request']['request_uri'] = '/changed';
        $request = $this->getHttpRequest();
        $this->setPayload($request, $data, $multipart);
        $request->setRequestUri('/loki_components/index/html');
        $request->setQueryValue('keep', 'untouched');
        $loader = new RequestDataLoader($request, new Ajax($request), $this->getAjaxSignature());

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Payload was tampered with');
        try {
            $loader->loadAndMergeRequestParams();
        } finally {
            $this->assertSame('/loki_components/index/html', $request->getRequestUri());
            $this->assertSame('untouched', $request->getQueryValue('keep'));
        }
    }

    public function testLoadAndMergeWithoutRequestDataLeavesRequestUntouched(): void
    {
        $data = $this->getSignedRequestData([]);
        $request = $this->getHttpRequest();
        $this->setPayload($request, $data, false);
        $request->setRequestUri('/loki_components/index/html');
        $request->setQueryValue('keep', 'untouched');
        $loader = new RequestDataLoader($request, new Ajax($request), $this->getAjaxSignature());

        $this->assertSame($data, $loader->loadAndMergeRequestParams());
        $this->assertSame('/loki_components/index/html', $request->getRequestUri());
        $this->assertSame('untouched', $request->getQueryValue('keep'));
        $this->assertNull($request->getParam('currentUri'));
    }

    public static function getPayloadTransports(): array
    {
        return ['JSON' => [false], 'multipart' => [true]];
    }

    private function setPayload(HttpRequest $request, array $data, bool $multipart): string
    {
        $headers = new Headers();
        $headers->addHeaders($this->getValidHeaders());
        $payload = json_encode($data, JSON_THROW_ON_ERROR);
        if ($multipart) {
            $headers->addHeaderLine('Content-Type', 'multipart/form-data; boundary=----loki');
            $request->setContent('');
            $request->setPostValue('payload', $payload);
        } else {
            $headers->addHeaderLine('Content-Type', 'application/json');
            $request->setContent($payload);
        }
        $request->setHeaders($headers);

        return $payload;
    }

    public function testLoadWithTooManyUpdates()
    {
        $requestData = $this->getSignedRequestData([]);
        $requestData['updates'] = array_fill(0, 101, ['blockName' => 'foo', 'update' => 'bar']);
        $requestDataLoader = $this->getRequestDataLoader($requestData, $this->getValidHeaders());

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Too many updates in request');
        $requestDataLoader->load();
    }

    #[DataProvider('getInvalidFieldTypes')]
    public function testLoadWithInvalidFieldType(string $field, mixed $value): void
    {
        $requestData = $this->getEmptyRequestData();
        $requestData[$field] = $value;
        $requestData['signature'] = $this->getAjaxSignature()->sign([
            'handles' => $requestData['handles'],
            'pageHandles' => $requestData['pageHandles'],
            'request' => $requestData['request'],
        ]);
        $requestDataLoader = $this->getRequestDataLoader($requestData, $this->getValidHeaders());

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Invalid '.$field.' in request');
        $requestDataLoader->load();
    }

    public static function getInvalidFieldTypes(): array
    {
        return [
            'targets as string' => ['targets', 'foo'],
            'handles as string' => ['handles', 'default'],
            'page handles as string' => ['pageHandles', '1column'],
            'request as string' => ['request', 'foo'],
        ];
    }

    public function testLoadWithoutPageHandles(): void
    {
        $requestData = $this->getEmptyRequestData();
        unset($requestData['pageHandles']);
        $requestData['signature'] = $this->getAjaxSignature()->sign([
            'handles' => [],
            'pageHandles' => [],
            'request' => [],
        ]);

        $data = $this->getRequestDataLoader($requestData, $this->getValidHeaders())->load();
        $this->assertSame([], $data['pageHandles']);
    }

    public function testLoadSkipsNonScalarTargetsAndHandles(): void
    {
        $requestData = $this->getEmptyRequestData();
        $requestData['targets'] = ['foo', ['bar'], 'baz<script>'];
        $requestData['handles'] = ['default', ['nested']];
        $requestData['signature'] = $this->getAjaxSignature()->sign([
            'handles' => $requestData['handles'],
            'pageHandles' => [],
            'request' => [],
        ]);

        $data = $this->getRequestDataLoader($requestData, $this->getValidHeaders())->load();
        $this->assertSame(['foo', 'bazscript'], $data['targets']);
        $this->assertSame(['default'], $data['handles']);
    }

    private function getSignedRequestData(array $request): array
    {
        $requestData = $this->getEmptyRequestData();
        $requestData['request'] = $request;
        $requestData['signature'] = $this->getAjaxSignature()->sign([
            'handles' => $requestData['handles'],
            'pageHandles' => $requestData['pageHandles'],
            'request' => $requestData['request'],
        ]);

        return $requestData;
    }

    private function getHttpRequest(): HttpRequest
    {
        return ObjectManager::getInstance()->create(HttpRequest::class);
    }

    private function getRequestDataLoader(
        array $data = [],
        array $headerArray = [],
        ?HttpRequest $httpRequest = null
    ): RequestDataLoader {
        $httpRequest = $httpRequest ?? $this->getHttpRequest();

        $headers = new Headers();
        $headers->addHeaders($headerArray);

        $httpRequest->setHeaders($headers);
        $httpRequest->setContent(json_encode($data));

        $ajax = ObjectManager::getInstance()->create(Ajax::class, ['httpRequest' => $httpRequest]);
        return new RequestDataLoader($httpRequest, $ajax, $this->getAjaxSignature());
    }

    private function getAjaxSignature(): AjaxSignature
    {
        return ObjectManager::getInstance()->get(AjaxSignature::class);
    }

    private function getValidHeaders(): array
    {
        return ['X-Alpine-Request' => 'true'];
    }

    private function getEmptyRequestData(): array
    {
        return [
            'targets' => [],
            'handles' => [],
            'updates' => [],
            'request' => [],
            'pageHandles' => [],
        ];
    }
}
