<?php declare(strict_types=1);

namespace Loki\Components\Test\Integration\Controller\Index;

use Loki\Components\Test\Integration\LokiComponentsTestCase;
use Loki\Components\Util\Security\AjaxSignature;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\Response\Http as HttpResponse;
use Magento\Framework\Data\Form\FormKey;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\AppIsolation;

#[AppArea('frontend')]
class HtmlDispatchTest extends LokiComponentsTestCase
{
    private const HANDLE = 'loki_components_index_test';
    private const TARGET = 'loki-components.test.dummy1';

    #[AppIsolation(true)]
    public function testValidRequestRendersTargets(): void
    {
        $this->dispatchHtmlRequest($this->buildSignedBody());

        $this->assertSame(200, $this->getHttpResponse()->getHttpResponseCode() ?? 200);
        $this->assertStringStartsWith('<html>', $this->getResponseBody());
        $this->assertStringOccursOnPage('>'.self::TARGET.'</div>');
        $this->assertElementIdExistsOnPage('loki-components-test-dummy1');
    }

    #[AppIsolation(true)]
    public function testMultipartRequestRendersTargets(): void
    {
        $this->setAsAjaxRequest();
        $request = $this->getHttpRequest();
        $request->setMethod('POST');
        $request->getHeaders()->addHeaderLine('Content-Type', 'multipart/form-data; boundary=----loki');
        $request->setPostValue('payload', json_encode($this->buildSignedBody(), JSON_THROW_ON_ERROR));

        $this->dispatch('loki_components/index/html');

        $this->assertSame(200, $this->getHttpResponse()->getHttpResponseCode() ?? 200);
        $this->assertElementIdExistsOnPage('loki-components-test-dummy1');
    }

    #[AppIsolation(true)]
    public function testRequestWithInvalidFormKeyIsRejected(): void
    {
        $this->getHttpRequest()->setPostValue('form_key', 'invalid-form-key');
        $this->dispatchHtmlRequest($this->buildSignedBody());

        $this->assertSame(400, $this->getHttpResponse()->getHttpResponseCode());
        $this->assertStringOccursOnPage('Invalid Form Key. Please refresh the page');
        $this->assertStringNotOccursOnPage(self::TARGET);
    }

    #[AppIsolation(true)]
    public function testFormKeyInHeaderIsAccepted(): void
    {
        $formKey = $this->getObjectManager()->get(FormKey::class)->getFormKey();
        $this->getHttpRequest()->setPostValue('form_key', 'invalid-form-key');
        $this->dispatchHtmlRequest($this->buildSignedBody(), $formKey);

        $this->assertSame(200, $this->getHttpResponse()->getHttpResponseCode() ?? 200);
        $this->assertStringOccursOnPage('>'.self::TARGET.'</div>');
    }

    #[AppIsolation(true)]
    public function testInvalidFormKeyInHeaderIsRejected(): void
    {
        $this->dispatchHtmlRequest($this->buildSignedBody(), 'invalid-form-key');

        $this->assertSame(400, $this->getHttpResponse()->getHttpResponseCode());
        $this->assertStringNotOccursOnPage(self::TARGET);
    }

    #[AppIsolation(true)]
    public function testGetRequestIsNotAllowed(): void
    {
        $this->setAsAjaxRequest();
        $this->getHttpRequest()->setMethod('GET');
        $this->dispatch('loki_components/index/html');

        $this->assertStringNotOccursOnPage(self::TARGET);
        $this->assertNotSame(200, $this->getHttpResponse()->getHttpResponseCode() ?? 200);
    }

    #[AppIsolation(true)]
    public function testAsksToReloadWhenTheCustomerGroupChangedAfterRendering(): void
    {
        $body = $this->buildSignedBody();
        $body['scopeHash'] = $this->getObjectManager()->get(AjaxSignature::class)->getScopeHash($body);

        // The VAT validation of Magento changes the group on the session in the same way
        $this->getObjectManager()->get(CustomerSession::class)->setCustomerGroupId(2);
        $this->dispatchHtmlRequest($body);

        $this->assertSame(409, $this->getHttpResponse()->getHttpResponseCode());
        $this->assertTrue(json_decode($this->getResponseBody(), true)['reload']);
        $this->assertStringNotOccursOnPage(self::TARGET);
    }

    private function dispatchHtmlRequest(array $body, ?string $formKeyHeader = null): void
    {
        $this->setAsAjaxRequest();
        if ($formKeyHeader !== null) {
            $this->getHttpRequest()->getHeaders()->addHeaderLine('X-Magento-Form-Key', $formKeyHeader);
        }

        $request = $this->getHttpRequest();
        $request->setMethod('POST');
        $request->setContent((string)json_encode($body));

        $this->dispatch('loki_components/index/html');
    }

    private function getHttpRequest(): HttpRequest
    {
        $request = $this->getRequest();
        $this->assertInstanceOf(HttpRequest::class, $request);

        return $request;
    }

    private function getHttpResponse(): HttpResponse
    {
        $response = $this->getResponse();
        $this->assertInstanceOf(HttpResponse::class, $response);

        return $response;
    }

    private function buildSignedBody(): array
    {
        $body = [
            'updates' => [['blockName' => self::TARGET, 'update' => 'foo']],
            'targets' => [self::TARGET],
            'handles' => [self::HANDLE],
            'pageHandles' => ['1column'],
            'request' => [],
        ];

        $body['signature'] = $this->getObjectManager()->get(AjaxSignature::class)->sign([
            'handles' => $body['handles'],
            'pageHandles' => $body['pageHandles'],
            'request' => $body['request'],
        ]);

        return $body;
    }
}
