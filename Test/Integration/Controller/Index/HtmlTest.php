<?php declare(strict_types=1);

namespace Loki\Components\Test\Integration\Controller\Index;

use Laminas\Http\Header\GenericHeader;
use Laminas\Http\Headers;
use Loki\Components\Controller\Index\Html;
use Loki\Components\Exception\RedirectException;
use Loki\Components\Test\Integration\Dummy\DummyRepository;
use Loki\Components\Test\Integration\Dummy\DummyRepositoryStorage;
use Loki\Components\Test\Integration\Traits\RegisterTestComponents;
use Loki\Components\Util\Controller\LayoutLoader;
use Loki\Components\Util\Security\AjaxSignature;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Customer\Test\Fixture\Customer as CustomerFixture;
use Magento\Framework\App\ObjectManager;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\Response\Http as HttpResponse;
use Magento\Framework\App\State as AppState;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\DataObject;
use Magento\Framework\Message\ManagerInterface as MessageManager;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\AppIsolation;
use Magento\TestFramework\Fixture\Config as ConfigFixture;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Exception;
use InvalidArgumentException;
use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\Attributes\DataProvider;

#[AppArea('frontend')]
class HtmlTest extends TestCase
{
    use RegisterTestComponents;

    private const HANDLE = 'loki_components_index_test';
    private const DUMMY1 = 'loki-components.test.dummy1';
    private const DUMMY2 = 'loki-components.test.dummy2';

    protected function setUp(): void
    {
        $this->getStorage()->reset();
        $this->registerTestComponents([
            $this->createTestComponentDefinition(self::DUMMY1, [
                'repository' => DummyRepository::class,
                'filters' => ['trim', 'uppercase'],
            ]),
            $this->createTestComponentDefinition(self::DUMMY2, [
                'repository' => DummyRepository::class,
                'validators' => ['required'],
            ]),
        ]);
    }

    protected function tearDown(): void
    {
        $this->unregisterTestComponents();
        $this->getStorage()->reset();
    }

    #[AppIsolation(true)]
    public function testRendersTargetsWrappedInHtmlDocument(): void
    {
        $this->prepareRequest(
            [self::DUMMY1, 'loki-components-test-dummy2'],
            [['blockName' => self::DUMMY1, 'update' => 'foo'], ['blockName' => self::DUMMY2, 'update' => 'bar']]
        );
        $response = $this->executeController();

        $body = (string)$response->getBody();
        $this->assertStringStartsWith('<html>', $body);
        $this->assertStringEndsWith('</html>', $body);
        $this->assertStringContainsString('>'.self::DUMMY1.'</div>', $body);
        $this->assertStringContainsString('>'.self::DUMMY2.'</div>', $body, 'Targets can be element IDs too');

        $formKey = ObjectManager::getInstance()->get(FormKey::class)->getFormKey();
        $this->assertSame($formKey, $response->getHeader('X-Magento-Form-Key')->getFieldValue());
        $this->assertSame('text/html', $response->getHeader('Content-Type')->getFieldValue());
    }

    #[AppIsolation(true)]
    public function testDoesNotRenderTargetsThatAreNotDeclaredByTheUpdatedComponents(): void
    {
        $this->prepareRequest(
            [self::DUMMY1, 'loki-components-test-dummy2', 'loki-components.utils.local-messages'],
            [['blockName' => self::DUMMY1, 'update' => 'foo']]
        );

        $body = (string)$this->executeController()->getBody();
        $this->assertStringContainsString('>'.self::DUMMY1.'</div>', $body);
        $this->assertStringNotContainsString('>'.self::DUMMY2.'</div>', $body);
        $this->assertStringNotContainsString('loki-components-messages', $body);
    }

    #[AppIsolation(true)]
    public function testDoesNotRenderTargetsWithoutUpdates(): void
    {
        $this->prepareRequest([self::DUMMY1, 'loki-components-test-dummy2'], []);

        $body = (string)$this->executeController()->getBody();
        $this->assertStringNotContainsString('>'.self::DUMMY1.'</div>', $body);
        $this->assertStringNotContainsString('>'.self::DUMMY2.'</div>', $body);
    }

    #[AppIsolation(true)]
    public function testDoesNotRenderTargetsOfUpdatesThatRequireCustomerLogin(): void
    {
        $this->prepareRequest([self::DUMMY1, self::DUMMY2], [
            ['blockName' => self::DUMMY1, 'update' => 'guest'],
            ['blockName' => self::DUMMY2, 'update' => 'allowed'],
        ]);
        $objectManager = ObjectManager::getInstance();
        $layoutLoader = $objectManager->get(LayoutLoader::class);
        $layoutLoaderMock = $this->createMock(LayoutLoader::class);
        $layoutLoaderMock->method('load')->willReturnCallback(static function (...$arguments) use ($layoutLoader) {
            $layout = $layoutLoader->load(...$arguments);
            $block = $layout->getBlock(self::DUMMY1);
            if ($block instanceof DataObject) {
                $block->setData('require_customer_login', true);
            }

            return $layout;
        });
        $customerSession = $this->createMock(CustomerSession::class);
        $customerSession->method('isLoggedIn')->willReturn(false);
        $controller = $objectManager->create(Html::class, [
            'layoutLoader' => $layoutLoaderMock,
            'customerSession' => $customerSession,
        ]);

        $body = (string)$this->renderResult($controller->execute())->getBody();
        $this->assertStringNotContainsString('>'.self::DUMMY1.'</div>', $body);
        $this->assertStringContainsString('>'.self::DUMMY2.'</div>', $body);
        $this->assertFalse($this->getStorage()->hasValue(self::DUMMY1));
    }

    #[AppIsolation(true)]
    public function testSavesFilteredValuesInOrderOfRepositoryPriority(): void
    {
        $this->getStorage()->setPriority(self::DUMMY1, 10);
        $this->getStorage()->setPriority(self::DUMMY2, -5);

        $this->prepareRequest([], [
            ['blockName' => self::DUMMY1, 'update' => 'earlier'],
            ['blockName' => self::DUMMY1, 'update' => ' first '],
            ['blockName' => self::DUMMY2, 'update' => 'second'],
        ]);
        $this->executeController();

        $this->assertSame([self::DUMMY2, self::DUMMY1, self::DUMMY1], $this->getStorage()->getSaveOrder());
        $this->assertSame('FIRST', $this->getStorage()->getValue(self::DUMMY1));
        $this->assertSame('second', $this->getStorage()->getValue(self::DUMMY2));
    }

    #[AppIsolation(true)]
    public function testStripsHtmlFromValuesBeforeSaving(): void
    {
        $this->prepareRequest([], [
            ['blockName' => self::DUMMY2, 'update' => '<script>alert(1)</script>foo'],
        ]);
        $this->executeController();

        $this->assertSame('alert(1)foo', $this->getStorage()->getValue(self::DUMMY2));
    }

    #[AppIsolation(true)]
    public function testDoesNotSaveInvalidValues(): void
    {
        $this->prepareRequest([], [
            ['blockName' => self::DUMMY2, 'update' => ''],
        ]);
        $this->executeController();

        $this->assertFalse($this->getStorage()->hasValue(self::DUMMY2));
    }

    #[AppIsolation(true)]
    public function testSkipsUpdatesWithoutBlockName(): void
    {
        $this->prepareRequest([], [
            ['update' => 'foo'],
            ['blockName' => ['invalid'], 'update' => 'foo'],
        ]);
        $this->executeController();

        $this->assertSame([], $this->getStorage()->getSaveOrder());
    }

    #[AppIsolation(true)]
    public function testSkipsUpdatesForUnknownBlocks(): void
    {
        $messageManager = $this->createMock(MessageManager::class);
        $messageManager->expects($this->once())
            ->method('addErrorMessage')
            ->with($this->callback(
                fn ($message) => (string)$message === 'Something went wrong while processing your request. Please try again.'
            ));

        $this->prepareRequest([self::DUMMY2], [
            ['blockName' => 'loki-components.test.unknown', 'update' => 'foo'],
            ['blockName' => self::DUMMY2, 'update' => 'bar'],
        ]);

        $controller = ObjectManager::getInstance()->create(Html::class, ['messageManager' => $messageManager]);
        $response = $this->renderResult($controller->execute());

        $this->assertSame('bar', $this->getStorage()->getValue(self::DUMMY2));
        $this->assertStringContainsString(self::DUMMY2, (string)$response->getBody());
    }

    #[AppIsolation(true)]
    public function testSkipsUpdatesForBlocksThatAreNoComponent(): void
    {
        $messageManager = $this->createMock(MessageManager::class);
        $messageManager->expects($this->once())->method('addErrorMessage');

        $this->prepareRequest([], [
            ['blockName' => 'loki-components.utils.local-messages', 'update' => 'foo'],
            ['blockName' => self::DUMMY2, 'update' => 'bar'],
        ]);

        $controller = ObjectManager::getInstance()->create(Html::class, ['messageManager' => $messageManager]);
        $controller->execute();

        $this->assertSame('bar', $this->getStorage()->getValue(self::DUMMY2));
    }

    #[AppIsolation(true)]
    public function testRenderFlagZeroSkipsRendering(): void
    {
        $this->prepareRequest([self::DUMMY1], [
            ['blockName' => self::DUMMY1, 'update' => 'foo', 'render' => 0],
        ]);
        $response = $this->executeController();

        $this->assertSame('FOO', $this->getStorage()->getValue(self::DUMMY1));
        $this->assertStringNotContainsString(self::DUMMY1, (string)$response->getBody());
    }

    #[AppIsolation(true)]
    public function testRenderFlagZeroInUpdateValueSkipsRendering(): void
    {
        $this->prepareRequest([self::DUMMY1], [
            ['blockName' => self::DUMMY1, 'update' => ['mandate_id' => 'foo', 'render' => 0]],
        ]);
        $response = $this->executeController();

        $this->assertTrue($this->getStorage()->hasValue(self::DUMMY1));
        $this->assertStringNotContainsString(self::DUMMY1, (string)$response->getBody());
    }

    #[AppIsolation(true)]
    public function testRedirectExceptionReturnsJsonRedirect(): void
    {
        $redirectException = new RedirectException('Please login first');
        $redirectException->setUrl('https://example.com/login');
        $this->getStorage()->throwOnSave(self::DUMMY1, $redirectException);

        $messageManager = $this->createMock(MessageManager::class);
        $messageManager->expects($this->once())->method('addErrorMessage')->with('Please login first');

        $this->prepareRequest([self::DUMMY1], [
            ['blockName' => self::DUMMY1, 'update' => 'foo'],
            ['blockName' => self::DUMMY2, 'update' => 'bar'],
        ]);

        $controller = ObjectManager::getInstance()->create(Html::class, ['messageManager' => $messageManager]);
        $result = $controller->execute();
        $this->assertInstanceOf(Json::class, $result);

        $response = $this->renderResult($result);
        $this->assertSame(['redirect' => 'https://example.com/login'], json_decode((string)$response->getBody(), true));
        $this->assertSame('https://example.com/login', $response->getHeader('X-Loki-Redirect')->getFieldValue());
    }

    #[AppIsolation(true)]
    #[DataProvider('getUnsafeRedirectUrls')]
    public function testRedirectExceptionWithUnsafeUrlDoesNotRedirect(string $url): void
    {
        $redirectException = new RedirectException();
        $redirectException->setUrl($url);
        $this->getStorage()->throwOnSave(self::DUMMY1, $redirectException);

        $this->prepareRequest([self::DUMMY1], [['blockName' => self::DUMMY1, 'update' => 'foo']]);
        $response = $this->executeController();

        $this->assertSame(['redirect' => ''], json_decode((string)$response->getBody(), true));
        $this->assertFalse($response->getHeader('X-Loki-Redirect'));
    }

    public static function getUnsafeRedirectUrls(): array
    {
        return [
            'javascript' => ['javascript:alert(document.domain)'],
            'data' => ['data:text/html,<script>alert(1)</script>'],
            'protocol relative' => ['//evil.example.com/'],
        ];
    }

    #[AppIsolation(true)]
    public function testRedirectExceptionDuringLayoutLoadReturnsJsonRedirect(): void
    {
        $redirectException = (new RedirectException('No items in cart'))->setUrl('https://example.com/checkout/cart');

        $messageManager = $this->createMock(MessageManager::class);
        $messageManager->expects($this->once())->method('addErrorMessage')->with('No items in cart');

        $this->prepareRequest([self::DUMMY1], [['blockName' => self::DUMMY1, 'update' => 'foo']]);

        $controller = ObjectManager::getInstance()->create(Html::class, [
            'messageManager' => $messageManager,
            'layoutLoader' => $this->getThrowingLayoutLoader($redirectException),
        ]);
        $result = $controller->execute();
        $this->assertInstanceOf(Json::class, $result);

        $response = $this->renderResult($result);
        $this->assertSame(
            ['redirect' => 'https://example.com/checkout/cart'],
            json_decode((string)$response->getBody(), true)
        );
        $this->assertSame('https://example.com/checkout/cart', $response->getHeader('X-Loki-Redirect')->getFieldValue());
        $this->assertFalse($this->getStorage()->hasValue(self::DUMMY1));
    }

    #[AppIsolation(true)]
    public function testRedirectExceptionDuringLayoutLoadWithUnsafeUrlDoesNotRedirect(): void
    {
        $redirectException = (new RedirectException())->setUrl('javascript:alert(document.domain)');

        $this->prepareRequest([self::DUMMY1], [['blockName' => self::DUMMY1, 'update' => 'foo']]);

        $controller = ObjectManager::getInstance()->create(Html::class, [
            'layoutLoader' => $this->getThrowingLayoutLoader($redirectException),
        ]);
        $response = $this->renderResult($controller->execute());

        $this->assertSame(['redirect' => ''], json_decode((string)$response->getBody(), true));
        $this->assertFalse($response->getHeader('X-Loki-Redirect'));
    }

    #[AppIsolation(true)]
    #[ConfigFixture('loki_components/general/debug', 0, 'store', 'default')]
    public function testExceptionIsAddedAsGenericErrorMessage(): void
    {
        $this->getStorage()->throwOnSave(self::DUMMY1, new RuntimeException('SQLSTATE[42S02]: Table "secret" not found'));

        $messageManager = $this->createMock(MessageManager::class);
        $messageManager->expects($this->once())
            ->method('addErrorMessage')
            ->with($this->callback(
                fn ($message) => (string)$message === 'Something went wrong while processing your request. Please try again.'
            ));
        $messageManager->expects($this->never())->method('addComplexErrorMessage');

        $this->prepareRequest([self::DUMMY1], [
            ['blockName' => self::DUMMY1, 'update' => 'foo'],
            ['blockName' => self::DUMMY2, 'update' => 'bar'],
        ]);

        $controller = ObjectManager::getInstance()->create(Html::class, ['messageManager' => $messageManager]);
        $response = $this->renderResult($controller->execute());

        $this->assertSame('bar', $this->getStorage()->getValue(self::DUMMY2), 'Other updates continue after an exception');
        $this->assertStringContainsString(self::DUMMY1, (string)$response->getBody());
    }

    /**
     * @dataProvider getExceptionsWithCustomerMessage
     */
    #[AppIsolation(true)]
    #[ConfigFixture('loki_components/general/debug', 0, 'store', 'default')]
    #[DataProvider('getExceptionsWithCustomerMessage')]
    public function testExceptionMessageIsShownForCustomerExceptions(Exception $exception): void
    {
        $this->getStorage()->throwOnSave(self::DUMMY1, $exception);

        $messageManager = $this->createMock(MessageManager::class);
        $messageManager->expects($this->once())
            ->method('addErrorMessage')
            ->with($this->callback(fn ($message) => (string)$message === 'Invalid value'));

        $this->prepareRequest([], [['blockName' => self::DUMMY1, 'update' => 'foo']]);

        $controller = ObjectManager::getInstance()->create(Html::class, ['messageManager' => $messageManager]);
        $controller->execute();
    }

    /**
     * @return array<string, array<int, Exception>>
     */
    public static function getExceptionsWithCustomerMessage(): array
    {
        return [
            'localized' => [new LocalizedException(__('Invalid value'))],
            'invalid argument' => [new InvalidArgumentException('Invalid value')],
        ];
    }

    #[AppIsolation(true)]
    #[ConfigFixture('loki_components/general/debug', 1, 'store', 'default')]
    public function testExceptionIsAddedWithTraceInDebugAndDeveloperMode(): void
    {
        $this->getStorage()->throwOnSave(self::DUMMY1, new RuntimeException('Something broke'));

        $messageManager = $this->createMock(MessageManager::class);
        $messageManager->expects($this->never())->method('addErrorMessage');
        $messageManager->expects($this->once())
            ->method('addComplexErrorMessage')
            ->with('lokiComponentException', $this->callback(function (array $data) {
                return $data['message'] === 'Something broke'
                    && is_array($data['trace'])
                    && str_ends_with($data['file'], 'HtmlTest.php');
            }));

        $appState = $this->createMock(AppState::class);
        $appState->method('getMode')->willReturn(AppState::MODE_DEVELOPER);

        $this->prepareRequest([], [['blockName' => self::DUMMY1, 'update' => 'foo']]);

        $controller = ObjectManager::getInstance()->create(Html::class, [
            'messageManager' => $messageManager,
            'appState' => $appState,
        ]);
        $controller->execute();
    }

    #[AppIsolation(true)]
    public function testRejectsTamperedPayload(): void
    {
        $this->prepareRequest([self::DUMMY1], []);

        $request = ObjectManager::getInstance()->get(HttpRequest::class);
        $payload = json_decode((string)$request->getContent(), true);
        $payload['handles'][] = 'customer_account';
        $request->setContent((string)json_encode($payload));

        $response = $this->executeController();

        $this->assertSame(400, $response->getHttpResponseCode());
        $this->assertStringContainsString('Payload was tampered with', (string)$response->getBody());
    }

    #[AppIsolation(true)]
    #[DataFixture(CustomerFixture::class, as: 'customer')]
    public function testAsksToReloadWhenTheSignatureIsStaleAfterLogin(): void
    {
        $this->prepareRequest([self::DUMMY1], [['blockName' => self::DUMMY1, 'update' => 'foo']]);

        $objectManager = ObjectManager::getInstance();
        $request = $objectManager->get(HttpRequest::class);
        $payload = json_decode((string)$request->getContent(), true);
        $payload['scopeHash'] = $objectManager->get(AjaxSignature::class)->getScopeHash([]);
        $request->setContent((string)json_encode($payload));
        $customer = DataFixtureStorageManager::getStorage()->get('customer');
        $this->assertTrue($objectManager->get(CustomerSession::class)->loginById($customer->getId()));

        $response = $this->executeController();

        $this->assertSame(409, $response->getHttpResponseCode());
        $data = json_decode((string)$response->getBody(), true);
        $this->assertTrue($data['reload']);
        $this->assertSame('This page is outdated. Please reload the page.', $data['message']);
        $formKey = $objectManager->get(FormKey::class)->getFormKey();
        $this->assertSame($formKey, $response->getHeader('X-Magento-Form-Key')->getFieldValue());
        $this->assertFalse($this->getStorage()->hasValue(self::DUMMY1));
    }

    #[AppIsolation(true)]
    public function testRejectsInvalidPayload(): void
    {
        $request = ObjectManager::getInstance()->get(HttpRequest::class);
        $request->setContent('not-json');

        $response = $this->executeController();

        $this->assertSame(400, $response->getHttpResponseCode());
        $this->assertStringContainsString('Not a valid request', (string)$response->getBody());
    }

    private function prepareRequest(array $targets, array $updates): void
    {
        $payload = [
            'targets' => $targets,
            'handles' => [self::HANDLE],
            'pageHandles' => ['1column'],
            'updates' => $updates,
            'request' => [],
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

    private function executeController(): HttpResponse
    {
        $controller = ObjectManager::getInstance()->create(Html::class);
        return $this->renderResult($controller->execute());
    }

    private function renderResult(mixed $result): HttpResponse
    {
        $this->assertInstanceOf(ResultInterface::class, $result);

        $response = ObjectManager::getInstance()->create(HttpResponse::class);
        $result->renderResult($response);

        return $response;
    }

    private function getThrowingLayoutLoader(RedirectException $redirectException): LayoutLoader
    {
        $layoutLoader = $this->createMock(LayoutLoader::class);
        $layoutLoader->method('load')->willThrowException($redirectException);

        return $layoutLoader;
    }

    private function getStorage(): DummyRepositoryStorage
    {
        return ObjectManager::getInstance()->get(DummyRepositoryStorage::class);
    }
}
