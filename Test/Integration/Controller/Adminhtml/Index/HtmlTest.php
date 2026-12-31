<?php declare(strict_types=1);

namespace Loki\Components\Test\Integration\Controller\Adminhtml\Index;

use Laminas\Http\Header\GenericHeader;
use Laminas\Http\Headers;
use Laminas\Stdlib\Parameters;
use Loki\Components\Controller\Adminhtml\Index\Html;
use Loki\Components\Exception\RedirectException;
use Loki\Components\Test\Integration\Dummy\DummyRepository;
use Loki\Components\Test\Integration\Dummy\DummyRepositoryStorage;
use Loki\Components\Test\Integration\Traits\RegisterTestComponents;
use Loki\Components\Util\Controller\ComponentUpdate;
use Loki\Components\Util\Controller\RepositoryDispatcher;
use Loki\Components\Util\Security\AjaxSignature;
use Loki\Components\ViewModel\Messages;
use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\Auth;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\Event\Manager as EventManager;
use Magento\Framework\App\ObjectManager;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\Response\Http as HttpResponse;
use Magento\Framework\AuthorizationInterface;
use Loki\Components\Util\Controller\LayoutLoader;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Message\ManagerInterface as MessageManager;
use Magento\Framework\Message\MessageInterface;
use Magento\Framework\View\Element\AbstractBlock;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\AppIsolation;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[AppArea('adminhtml')]
class HtmlTest extends TestCase
{
    use RegisterTestComponents;

    private const BLOCK_NAME = 'loki-components.utils.local-messages';
    private const BLOCK_MARKER = 'loki-components-messages';
    private const ACL_RESOURCE = 'Loki_Components::index';
    private const PAGE_ACL_RESOURCE = 'Magento_Sales::actions_view';
    private const BLOCK_ACL_RESOURCE = 'Magento_Sales::sales';
    private const PAGE_REQUEST = [
        'route_name' => 'sales',
        'module_name' => 'sales',
        'controller_module' => 'Magento_Sales',
        'controller_name' => 'order',
        'action_name' => 'view',
    ];
    private const TARGET_BLOCK_NAME = 'loki.script.message-transfer';

    protected function setUp(): void
    {
        $this->getStorage()->reset();
        $this->registerTestComponents([
            $this->createTestComponentDefinition(self::BLOCK_NAME, ['repository' => DummyRepository::class]),
        ]);
    }

    protected function tearDown(): void
    {
        $this->unregisterTestComponents();
        $this->getStorage()->reset();
    }

    #[AppIsolation(true)]
    public function testDeniesUpdateWhenPageAclResourceIsNotAllowed(): void
    {
        $this->prepareRequest([['blockName' => self::BLOCK_NAME, 'update' => 'foo']]);

        $this->assertAccessDenied($this->getController(false)->execute());
        $this->assertFalse($this->getStorage()->hasValue(self::BLOCK_NAME));
    }

    #[AppIsolation(true)]
    public function testSavesUpdateWhenPageAclResourceIsAllowed(): void
    {
        $this->prepareRequest([['blockName' => self::BLOCK_NAME, 'update' => 'foo']]);

        $result = $this->getController(true)->execute();
        $this->assertSame('foo', $this->getStorage()->getValue(self::BLOCK_NAME));

        $response = ObjectManager::getInstance()->create(HttpResponse::class);
        $result->renderResult($response);

        $body = (string)$response->getBody();
        $this->assertStringContainsString(self::BLOCK_MARKER, $body);
        $this->assertStringNotContainsString('<html>', $body, 'Admin output is not wrapped in an HTML document');
    }

    #[AppIsolation(true)]
    public function testDeniesUpdateWhenBlockAclResourceIsNotAllowed(): void
    {
        $this->prepareRequest([['blockName' => self::BLOCK_NAME, 'update' => 'foo']]);

        $result = $this->getController(false, self::BLOCK_ACL_RESOURCE, self::BLOCK_ACL_RESOURCE)->execute();

        $this->assertAccessDenied($result);
        $this->assertFalse($this->getStorage()->hasValue(self::BLOCK_NAME));
    }

    #[AppIsolation(true)]
    public function testSavesUpdateWhenBlockAclResourceIsAllowed(): void
    {
        $this->prepareRequest([['blockName' => self::BLOCK_NAME, 'update' => 'foo']]);

        $this->getController(true, self::BLOCK_ACL_RESOURCE, self::BLOCK_ACL_RESOURCE)->execute();
        $this->assertSame('foo', $this->getStorage()->getValue(self::BLOCK_NAME));
    }

    #[AppIsolation(true)]
    public function testIgnoresAclResourcesSentByTheClient(): void
    {
        $update = ['foo' => 'bar', 'aclResource' => 'Magento_Backend::admin'];
        $this->prepareRequest([[
            'blockName' => self::BLOCK_NAME,
            'update' => $update,
            'aclResource' => 'Magento_Backend::admin',
        ]]);

        $this->assertAccessDenied($this->getController(false)->execute());
        $this->assertFalse($this->getStorage()->hasValue(self::BLOCK_NAME));
    }

    #[AppIsolation(true)]
    public function testDeniesAllUpdatesWhenOneUpdateIsNotAllowed(): void
    {
        $this->prepareRequest([
            ['blockName' => self::BLOCK_NAME, 'update' => 'foo'],
            ['blockName' => self::BLOCK_NAME, 'update' => 'bar'],
        ]);

        $authorization = $this->createMock(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturnOnConsecutiveCalls(true, false);
        $controller = ObjectManager::getInstance()->create(Html::class, ['authorization' => $authorization]);

        $this->assertAccessDenied($controller->execute());
        $this->assertFalse($this->getStorage()->hasValue(self::BLOCK_NAME));
    }

    #[AppIsolation(true)]
    public function testDeniesUpdateWithoutBlockOrPageAclResource(): void
    {
        $this->prepareRequest([['blockName' => self::BLOCK_NAME, 'update' => 'foo']], []);

        $authorization = $this->createMock(AuthorizationInterface::class);
        $authorization->expects($this->never())->method('isAllowed');
        $controller = ObjectManager::getInstance()->create(Html::class, ['authorization' => $authorization]);

        $this->assertAccessDenied($controller->execute());
        $this->assertFalse($this->getStorage()->hasValue(self::BLOCK_NAME));
    }

    #[AppIsolation(true)]
    public function testDeniesUpdateWhenPageIsTheLokiComponentsController(): void
    {
        $this->prepareRequest([['blockName' => self::BLOCK_NAME, 'update' => 'foo']], [
            'route_name' => 'loki_components',
            'module_name' => 'loki_components',
            'controller_module' => 'Loki_Components',
            'controller_name' => 'index',
            'action_name' => 'html',
        ]);

        $authorization = $this->createMock(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturn(true);
        $controller = ObjectManager::getInstance()->create(Html::class, ['authorization' => $authorization]);

        $this->assertAccessDenied($controller->execute());
        $this->assertFalse($this->getStorage()->hasValue(self::BLOCK_NAME));
    }

    #[AppIsolation(true)]
    public function testBlockAclResourceTakesPrecedenceOverPageAclResource(): void
    {
        $this->prepareRequest([['blockName' => self::BLOCK_NAME, 'update' => 'foo']]);

        $this->getController(true, self::BLOCK_ACL_RESOURCE, self::BLOCK_ACL_RESOURCE)->execute();
        $this->assertSame('foo', $this->getStorage()->getValue(self::BLOCK_NAME));
    }

    #[AppIsolation(true)]
    public function testAcceptsFormKeyFromHeader(): void
    {
        $formKey = ObjectManager::getInstance()->get(FormKey::class)->getFormKey();
        $request = $this->getRequest();
        $request->setMethod(HttpRequest::METHOD_POST);
        $request->setQuery(new Parameters(['isAjax' => 'true']));
        $request->getHeaders()->addHeader(GenericHeader::fromString('X-Magento-Form-Key: ' . $formKey));

        $this->assertTrue($this->getCsrfController(true)->validateForCsrf($request));
    }

    #[AppIsolation(true)]
    public function testProcessUrlKeysAcceptsFormKeyFromHeaderOnly(): void
    {
        $this->prepareHeaderOnlyRequest(ObjectManager::getInstance()->get(FormKey::class)->getFormKey());

        $this->assertTrue($this->getCsrfController(true)->_processUrlKeys());
    }

    #[AppIsolation(true)]
    public function testProcessUrlKeysRefusesInvalidFormKeyFromHeader(): void
    {
        $this->prepareHeaderOnlyRequest('INVALIDADMINKEY1');

        $this->assertFalse($this->getCsrfController(true)->_processUrlKeys());
    }

    #[AppIsolation(true)]
    public function testShowsUserFacingExceptionAsPlainText(): void
    {
        $this->getStorage()->throwOnSave(self::BLOCK_NAME, new InvalidArgumentException('Invalid <b>value</b>'));
        $this->prepareRequest([['blockName' => self::BLOCK_NAME, 'update' => 'foo']]);

        $this->getController(true)->execute();

        $this->assertSame(['Invalid &lt;b&gt;value&lt;/b&gt;'], $this->getErrorMessages());
    }

    #[AppIsolation(true)]
    public function testHidesInternalExceptionMessages(): void
    {
        $this->getStorage()->throwOnSave(self::BLOCK_NAME, new RuntimeException('SQLSTATE secret details'));
        $this->prepareRequest([['blockName' => self::BLOCK_NAME, 'update' => 'foo']]);

        $this->getController(true)->execute();

        $errorMessages = $this->getErrorMessages();
        $this->assertCount(1, $errorMessages);
        $this->assertStringNotContainsString('SQLSTATE', $errorMessages[0]);
        $this->assertStringNotContainsString('<br/>', $errorMessages[0]);
    }

    public function testAdminResourceIsModuleAclResource(): void
    {
        $this->assertSame(self::ACL_RESOURCE, Html::ADMIN_RESOURCE);
    }

    #[AppIsolation(true)]
    public function testDoesNotRenderWhenRenderingIsDisabled(): void
    {
        $this->prepareRequest([['blockName' => self::BLOCK_NAME, 'update' => 'foo', 'render' => 0]]);

        $result = $this->getController(true)->execute();
        $this->assertSame('foo', $this->getStorage()->getValue(self::BLOCK_NAME));

        $response = ObjectManager::getInstance()->create(HttpResponse::class);
        $result->renderResult($response);
        $this->assertStringNotContainsString(self::BLOCK_MARKER, (string)$response->getBody());
    }

    #[AppIsolation(true)]
    public function testDoesNotRenderWhenRenderingIsDisabledInUpdateValue(): void
    {
        $this->prepareRequest([['blockName' => self::BLOCK_NAME, 'update' => ['foo' => 'bar', 'render' => 0]]]);

        $result = $this->getController(true)->execute();

        $response = ObjectManager::getInstance()->create(HttpResponse::class);
        $result->renderResult($response);
        $this->assertStringNotContainsString(self::BLOCK_MARKER, (string)$response->getBody());
    }

    #[AppIsolation(true)]
    public function testDispatchesPostDispatchEvent(): void
    {
        $this->prepareRequest([
            ['blockName' => self::BLOCK_NAME, 'update' => 'first'],
            ['blockName' => self::BLOCK_NAME, 'update' => 'second'],
        ]);

        $eventManager = $this->createMock(EventManager::class);
        $postDispatchData = [];
        $eventManager->method('dispatch')->willReturnCallback(
            static function (string $eventName, array $data) use (&$postDispatchData) {
                if ($eventName === 'loki_components_repository_post_dispatch') {
                    $postDispatchData = array_map(
                        static fn (ComponentUpdate $update) => $update->getComponentData(),
                        $data['updates']
                    );
                }
            }
        );

        $repositoryDispatcher = ObjectManager::getInstance()->create(RepositoryDispatcher::class, [
            'eventManager' => $eventManager,
        ]);

        $authorization = $this->createMock(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturn(true);

        ObjectManager::getInstance()->create(Html::class, [
            'authorization' => $authorization,
            'repositoryDispatcher' => $repositoryDispatcher,
        ])->execute();

        $this->assertSame(['first', 'second'], $postDispatchData);
        $this->assertSame('second', $this->getStorage()->getValue(self::BLOCK_NAME));
    }

    #[AppIsolation(true)]
    public function testSkipsInvalidUpdates(): void
    {
        $this->prepareRequest([
            ['update' => 'no block name'],
            ['blockName' => 'loki-components.test.unknown', 'update' => 'unknown block'],
            ['blockName' => self::BLOCK_NAME, 'update' => 'foo'],
        ]);

        $this->getController(true)->execute();
        $this->assertSame('foo', $this->getStorage()->getValue(self::BLOCK_NAME));
    }

    #[AppIsolation(true)]
    public function testRefusesInvalidFormKeyWithJsonError(): void
    {
        $this->prepareCsrfRequest('INVALIDADMINKEY');
        $controller = $this->getCsrfController(true);

        $this->assertFalse($controller->validateForCsrf($this->getRequest()));

        $response = $controller->createCsrfValidationException($this->getRequest())->getReplaceResult();
        $this->assertInstanceOf(HttpResponse::class, $response);
        $this->assertSame(200, $response->getHttpResponseCode());

        $data = json_decode((string)$response->getBody(), true);
        $this->assertTrue($data['error'] ?? false);
        $this->assertStringContainsString('Invalid Form Key', (string)($data['message'] ?? ''));
    }

    #[AppIsolation(true)]
    public function testAcceptsValidFormKey(): void
    {
        $this->prepareCsrfRequest(ObjectManager::getInstance()->get(FormKey::class)->getFormKey());

        $this->assertTrue($this->getCsrfController(true)->validateForCsrf($this->getRequest()));
    }

    #[AppIsolation(true)]
    public function testLeavesExpiredAdminSessionToTheAuthentication(): void
    {
        $this->prepareCsrfRequest('INVALIDADMINKEY');

        $this->assertTrue($this->getCsrfController(false)->validateForCsrf($this->getRequest()));
    }

    #[AppIsolation(true)]
    public function testShowsUserFacingExceptionMessages(): void
    {
        $this->getStorage()->throwOnSave(self::BLOCK_NAME, new LocalizedException(__('Invalid value')));
        $this->prepareRequest([['blockName' => self::BLOCK_NAME, 'update' => 'foo']]);

        $messageManager = $this->createMock(MessageManager::class);
        $messageManager->expects($this->once())
            ->method('addErrorMessage')
            ->with($this->callback(fn ($message) => (string)$message === 'Invalid value'));

        $this->getControllerWithMessageManager($messageManager)->execute();
    }

    #[AppIsolation(true)]
    public function testRedirectExceptionWithUnsafeUrlDoesNotRedirect(): void
    {
        $redirectException = (new RedirectException())->setUrl('javascript:alert(document.domain)');
        $this->getStorage()->throwOnSave(self::BLOCK_NAME, $redirectException);
        $this->prepareRequest([['blockName' => self::BLOCK_NAME, 'update' => 'foo']]);

        $result = $this->getController(true)->execute();
        $this->assertInstanceOf(Json::class, $result);

        $response = ObjectManager::getInstance()->create(HttpResponse::class);
        $result->renderResult($response);
        $this->assertSame(['redirect' => ''], json_decode((string)$response->getBody(), true));
    }

    #[AppIsolation(true)]
    public function testRedirectExceptionDuringLayoutLoadReturnsJsonRedirect(): void
    {
        $redirectException = (new RedirectException())->setUrl('https://example.com/admin');
        $this->prepareRequest([['blockName' => self::BLOCK_NAME, 'update' => 'foo']]);

        $result = $this->getControllerWithThrowingLayoutLoader($redirectException)->execute();
        $this->assertInstanceOf(Json::class, $result);

        $response = ObjectManager::getInstance()->create(HttpResponse::class);
        $result->renderResult($response);
        $this->assertSame(['redirect' => 'https://example.com/admin'], json_decode((string)$response->getBody(), true));
        $this->assertSame('https://example.com/admin', $response->getHeader('X-Loki-Redirect')->getFieldValue());
        $this->assertFalse($this->getStorage()->hasValue(self::BLOCK_NAME));
    }

    #[AppIsolation(true)]
    public function testRedirectExceptionDuringLayoutLoadWithUnsafeUrlDoesNotRedirect(): void
    {
        $redirectException = (new RedirectException())->setUrl('javascript:alert(document.domain)');
        $this->prepareRequest([['blockName' => self::BLOCK_NAME, 'update' => 'foo']]);

        $result = $this->getControllerWithThrowingLayoutLoader($redirectException)->execute();
        $this->assertInstanceOf(Json::class, $result);

        $response = ObjectManager::getInstance()->create(HttpResponse::class);
        $result->renderResult($response);
        $this->assertSame(['redirect' => ''], json_decode((string)$response->getBody(), true));
        $this->assertFalse($response->getHeader('X-Loki-Redirect'));
    }

    #[AppIsolation(true)]
    public function testDoesNotRenderTargetsWithDisallowedAclResource(): void
    {
        $this->prepareRequest([['blockName' => self::BLOCK_NAME, 'update' => 'foo']], targets: [
            self::BLOCK_NAME,
            self::TARGET_BLOCK_NAME,
        ]);

        $authorization = $this->createMock(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturnCallback(
            fn (string $resource) => $resource !== self::BLOCK_ACL_RESOURCE
        );

        $result = ObjectManager::getInstance()->create(Html::class, [
            'authorization' => $authorization,
            'layoutLoader' => $this->getLayoutLoaderWithBlockAclResource(self::BLOCK_ACL_RESOURCE, self::TARGET_BLOCK_NAME),
        ])->execute();

        $response = ObjectManager::getInstance()->create(HttpResponse::class);
        $result->renderResult($response);
        $body = (string)$response->getBody();
        $this->assertStringContainsString(self::BLOCK_MARKER, $body);
        $this->assertStringNotContainsString('text/x-loki-messages', $body);
    }

    #[AppIsolation(true)]
    public function testRejectsInvalidPayloadWithBadRequest(): void
    {
        $this->getRequest()->setContent('not-json');

        $result = $this->getController(true)->execute();
        $response = ObjectManager::getInstance()->create(HttpResponse::class);
        $result->renderResult($response);

        $this->assertSame(400, $response->getHttpResponseCode());
        $this->assertStringContainsString('Not a valid request', (string)$response->getBody());
    }

    #[AppIsolation(true)]
    public function testAsksToReloadWhenTheSignatureIsStaleAfterFormKeyChange(): void
    {
        $this->prepareRequest([['blockName' => self::BLOCK_NAME, 'update' => 'foo']]);

        $objectManager = ObjectManager::getInstance();
        $request = $this->getRequest();
        $payload = json_decode((string)$request->getContent(), true);
        $payload['scopeHash'] = $objectManager->get(AjaxSignature::class)->getScopeHash([]);
        $request->setContent((string)json_encode($payload));
        $objectManager->get(FormKey::class)->set('abcdefghijklmnop');

        $result = $this->getController(true)->execute();
        $response = $objectManager->create(HttpResponse::class);
        $result->renderResult($response);

        $this->assertSame(409, $response->getHttpResponseCode());
        $data = json_decode((string)$response->getBody(), true);
        $this->assertTrue($data['reload']);
        $this->assertSame('abcdefghijklmnop', $response->getHeader('X-Magento-Form-Key')->getFieldValue());
        $this->assertFalse($this->getStorage()->hasValue(self::BLOCK_NAME));
    }

    private function getControllerWithMessageManager(MessageManager $messageManager): Html
    {
        $authorization = $this->createMock(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturn(true);
        $context = ObjectManager::getInstance()->create(Context::class, ['messageManager' => $messageManager]);

        return ObjectManager::getInstance()->create(Html::class, [
            'context' => $context,
            'authorization' => $authorization,
        ]);
    }

    private function getCsrfController(bool $isLoggedIn): Html
    {
        $auth = $this->createMock(Auth::class);
        $auth->method('isLoggedIn')->willReturn($isLoggedIn);
        $context = ObjectManager::getInstance()->create(Context::class, ['auth' => $auth]);

        return ObjectManager::getInstance()->create(Html::class, ['context' => $context]);
    }

    /**
     * The BackendValidator calls _processUrlKeys() directly, while the browser only sends the form key as header
     */
    private function prepareHeaderOnlyRequest(string $formKey): void
    {
        $request = $this->getRequest();
        $request->setMethod(HttpRequest::METHOD_POST);
        $request->setQuery(new Parameters(['isAjax' => 'true']));
        $request->setParam('form_key', null);
        $request->getHeaders()->addHeader(GenericHeader::fromString('X-Magento-Form-Key: ' . $formKey));
    }

    private function prepareCsrfRequest(string $formKey): void
    {
        $request = $this->getRequest();
        $request->setMethod(HttpRequest::METHOD_POST);
        $request->setQuery(new Parameters(['form_key' => $formKey, 'isAjax' => 'true']));
        $request->setParam('form_key', $formKey);
    }

    private function getRequest(): HttpRequest
    {
        return ObjectManager::getInstance()->get(HttpRequest::class);
    }

    private function getController(
        bool $isAllowed,
        string $expectedAclResource = self::PAGE_ACL_RESOURCE,
        ?string $blockAclResource = null
    ): Html {
        $authorization = $this->createMock(AuthorizationInterface::class);
        $authorization->method('isAllowed')->with($expectedAclResource)->willReturn($isAllowed);

        $arguments = ['authorization' => $authorization];
        if ($blockAclResource !== null) {
            $arguments['layoutLoader'] = $this->getLayoutLoaderWithBlockAclResource($blockAclResource);
        }

        return ObjectManager::getInstance()->create(Html::class, $arguments);
    }

    private function getControllerWithThrowingLayoutLoader(RedirectException $redirectException): Html
    {
        $authorization = $this->createMock(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturn(true);

        $layoutLoader = $this->createMock(LayoutLoader::class);
        $layoutLoader->method('load')->willThrowException($redirectException);

        return ObjectManager::getInstance()->create(Html::class, [
            'authorization' => $authorization,
            'layoutLoader' => $layoutLoader,
        ]);
    }

    private function getLayoutLoaderWithBlockAclResource(
        string $aclResource,
        string $blockName = self::BLOCK_NAME
    ): LayoutLoader {
        $layoutLoader = ObjectManager::getInstance()->get(LayoutLoader::class);
        $layoutLoaderMock = $this->createMock(LayoutLoader::class);
        $layoutLoaderMock->method('load')->willReturnCallback(
            function (...$arguments) use ($layoutLoader, $aclResource, $blockName) {
                $layout = $layoutLoader->load(...$arguments);
                $block = $layout->getBlock($blockName);
                $this->assertInstanceOf(AbstractBlock::class, $block);
                $block->setData('acl_resource', $aclResource);

                return $layout;
            }
        );

        return $layoutLoaderMock;
    }

    private function assertAccessDenied(mixed $result): void
    {
        $this->assertInstanceOf(Json::class, $result);

        $response = ObjectManager::getInstance()->create(HttpResponse::class);
        $result->renderResult($response);

        $this->assertSame(403, $response->getHttpResponseCode());
        $data = json_decode((string)$response->getBody(), true);
        $this->assertTrue($data['error'] ?? false);
        $this->assertSame('Access denied.', $data['message'] ?? null);
        $this->assertStringNotContainsString(self::BLOCK_MARKER, (string)$response->getBody());
    }

    private function prepareRequest(
        array $updates,
        array $pageRequest = self::PAGE_REQUEST,
        array $targets = [self::BLOCK_NAME]
    ): void
    {
        $payload = [
            'targets' => $targets,
            'handles' => ['loki_messages'],
            'pageHandles' => [],
            'updates' => $updates,
            'request' => $pageRequest,
        ];

        $payload['signature'] = ObjectManager::getInstance()->get(AjaxSignature::class)->sign([
            'handles' => $payload['handles'],
            'pageHandles' => $payload['pageHandles'],
            'request' => $payload['request'],
        ]);

        $headers = new Headers();
        $headers->addHeader(GenericHeader::fromString('X-Alpine-Request: 1'));

        $request = ObjectManager::getInstance()->get(HttpRequest::class);
        $request->setHeaders($headers);
        $request->setContent((string)json_encode($payload));
    }

    /**
     * The controller moves the messages from the message manager into the Messages ViewModel
     */
    private function getErrorMessages(): array
    {
        $messages = json_decode(ObjectManager::getInstance()->get(Messages::class)->getMessagesAsJson(), true);
        $errorMessages = [];
        foreach ((array)$messages as $message) {
            if (($message['type'] ?? '') === MessageInterface::TYPE_ERROR) {
                $errorMessages[] = (string)$message['text'];
            }
        }

        return $errorMessages;
    }

    private function getStorage(): DummyRepositoryStorage
    {
        return ObjectManager::getInstance()->get(DummyRepositoryStorage::class);
    }
}
