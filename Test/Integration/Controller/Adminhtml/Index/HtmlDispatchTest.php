<?php declare(strict_types=1);

namespace Loki\Components\Test\Integration\Controller\Adminhtml\Index;

use Laminas\Http\Header\GenericHeader;
use Laminas\Http\Headers;
use Loki\Components\Test\Integration\Traits\RegisterTestComponents;
use Loki\Components\Util\Security\AjaxSignature;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\Response\Http as HttpResponse;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\TestCase\AbstractBackendController;

#[AppArea('adminhtml')]
class HtmlDispatchTest extends AbstractBackendController
{
    use RegisterTestComponents;

    private const TARGET = 'loki-components.utils.local-messages';
    private const TARGET_MARKER = 'loki-components-messages';

    protected $uri = 'backend/loki_components/index/html';
    protected $resource = 'Loki_Components::index';
    protected $httpMethod = 'POST';

    protected function setUp(): void
    {
        parent::setUp();
        $this->registerTestComponents([$this->createTestComponentDefinition(self::TARGET)]);
        $this->prepareRequest();
    }

    protected function tearDown(): void
    {
        $this->unregisterTestComponents();
        parent::tearDown();
    }

    public function testRendersTargetsForAdminUser(): void
    {
        $this->dispatch($this->uri);

        $this->assertStringContainsString(self::TARGET_MARKER, (string)$this->getHttpResponse()->getBody());
    }

    public function testRendersTargetsForAdminMultipartRequest(): void
    {
        /** @var HttpRequest $request */
        $request = $this->getRequest();
        $request->getHeaders()->addHeaderLine('Content-Type', 'multipart/form-data; boundary=----loki');
        $request->setPostValue('payload', $request->getContent());
        $request->setContent('');

        $this->dispatch($this->uri);

        $this->assertStringContainsString(self::TARGET_MARKER, (string)$this->getHttpResponse()->getBody());
    }

    public function testDoesNotRenderTargetsWithoutAdminLogin(): void
    {
        $this->_auth->logout();
        $this->dispatch($this->uri);

        $this->assertStringNotContainsString(self::TARGET_MARKER, (string)$this->getHttpResponse()->getBody());
    }

    private function prepareRequest(): void
    {
        $payload = [
            'targets' => [self::TARGET],
            'handles' => ['loki_messages'],
            'pageHandles' => [],
            'updates' => [['blockName' => self::TARGET, 'update' => 'foo']],
            // The component is rendered on the order view page, so its ACL resource is required
            'request' => [
                'route_name' => 'sales',
                'module_name' => 'sales',
                'controller_module' => 'Magento_Sales',
                'controller_name' => 'order',
                'action_name' => 'view',
            ],
        ];

        $payload['signature'] = $this->_objectManager->get(AjaxSignature::class)->sign([
            'handles' => $payload['handles'],
            'pageHandles' => $payload['pageHandles'],
            'request' => $payload['request'],
        ]);

        $headers = new Headers();
        $headers->addHeader(GenericHeader::fromString('X-Alpine-Request: 1'));

        /** @var HttpRequest $request */
        $request = $this->getRequest();
        $request->setHeaders($headers);
        $request->setMethod($this->httpMethod);
        $request->setContent((string)json_encode($payload));
    }

    private function getHttpResponse(): HttpResponse
    {
        $response = $this->getResponse();
        $this->assertInstanceOf(HttpResponse::class, $response);

        return $response;
    }
}
