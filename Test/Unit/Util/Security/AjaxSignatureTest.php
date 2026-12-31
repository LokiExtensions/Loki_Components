<?php declare(strict_types=1);

namespace Loki\Components\Test\Unit\Util\Security;

use Loki\Components\Util\Security\AjaxSignature;
use Magento\Customer\Model\Context as CustomerContext;
use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\App\Http\Context as HttpContext;
use Magento\Framework\App\State as AppState;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Phrase;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class AjaxSignatureTest extends TestCase
{
    private const DATA = [
        'handles' => ['default', 'cms_index_index'],
        'pageHandles' => ['1column'],
        'request' => ['request_uri' => '/foo/bar'],
    ];

    public function testSignIsHmacOfJsonPayloadWithDerivedKey(): void
    {
        $payload = self::DATA;
        $payload['binding'] = 'session';
        $payload['scope'] = [
            'area' => 'frontend',
            'store' => 'default',
            'logged_in' => false,
            'group' => 0,
            'session' => hash('sha256', 'formkey1'),
        ];
        $key = hash_hmac('sha256', 'loki_components_ajax_signature', 'secret');
        $expected = hash_hmac('sha256', (string)json_encode($payload, JSON_UNESCAPED_SLASHES), $key);

        $this->assertSame($expected, $this->getAjaxSignature('secret')->sign(self::DATA));
    }

    public function testPublicSignatureIsNotBoundToTheSession(): void
    {
        $data = [...self::DATA, 'binding' => 'public'];
        $payload = $data;
        $payload['scope'] = ['area' => 'frontend', 'store' => 'default', 'logged_in' => false, 'group' => 0];
        $key = hash_hmac('sha256', 'loki_components_ajax_signature', 'secret');
        $expected = hash_hmac('sha256', (string)json_encode($payload, JSON_UNESCAPED_SLASHES), $key);

        $this->assertSame($expected, $this->getAjaxSignature('secret')->sign($data));
        $this->assertSame(
            $this->getAjaxSignature('secret', formKey: 'formkey1')->sign($data),
            $this->getAjaxSignature('secret', formKey: 'formkey2')->sign($data)
        );
    }

    public function testSessionSignatureDependsOnTheFormKey(): void
    {
        $signature = $this->getAjaxSignature('secret', formKey: 'formkey1')->sign(self::DATA);

        $this->assertTrue($this->getAjaxSignature('secret', formKey: 'formkey1')->verify(self::DATA, $signature));
        $this->assertFalse($this->getAjaxSignature('secret', formKey: 'formkey2')->verify(self::DATA, $signature));
    }

    public function testMissingBindingIsTreatedAsSessionBinding(): void
    {
        $ajaxSignature = $this->getAjaxSignature('secret');

        $this->assertSame(
            $ajaxSignature->sign(self::DATA),
            $ajaxSignature->sign([...self::DATA, 'binding' => 'session'])
        );
        $this->assertSame(
            $ajaxSignature->sign(self::DATA),
            $ajaxSignature->sign([...self::DATA, 'binding' => 'unknown'])
        );
    }

    public function testBindingCanNotBeChangedAfterSigning(): void
    {
        $ajaxSignature = $this->getAjaxSignature('secret');

        $sessionSignature = $ajaxSignature->sign(self::DATA);
        $this->assertFalse($ajaxSignature->verify([...self::DATA, 'binding' => 'public'], $sessionSignature));

        $publicSignature = $ajaxSignature->sign([...self::DATA, 'binding' => 'public']);
        $this->assertFalse($ajaxSignature->verify(self::DATA, $publicSignature));
    }

    public function testPublicBindingIsOnlyAllowedOnTheFrontend(): void
    {
        $data = [...self::DATA, 'binding' => 'public'];

        $this->assertNotSame(
            $this->getAjaxSignature('secret', 'adminhtml', formKey: 'formkey1')->sign($data),
            $this->getAjaxSignature('secret', 'adminhtml', formKey: 'formkey2')->sign($data)
        );
    }

    public function testScopeCanNotBeInjected(): void
    {
        $ajaxSignature = $this->getAjaxSignature('secret');

        $this->assertSame(
            $ajaxSignature->sign(self::DATA),
            $ajaxSignature->sign([...self::DATA, 'scope' => ['area' => 'adminhtml']])
        );
    }

    public function testSignatureIsNotMadeWithTheRawCryptKey(): void
    {
        $payload = self::DATA;
        $payload['binding'] = 'session';
        $payload['scope'] = [
            'area' => 'frontend',
            'store' => 'default',
            'logged_in' => false,
            'group' => 0,
            'session' => hash('sha256', 'formkey1'),
        ];
        $rawSignature = hash_hmac('sha256', (string)json_encode($payload, JSON_UNESCAPED_SLASHES), 'secret');

        $this->assertNotSame($rawSignature, $this->getAjaxSignature('secret')->sign(self::DATA));
    }

    public function testSignIsDeterministic(): void
    {
        $ajaxSignature = $this->getAjaxSignature('secret');
        $this->assertSame($ajaxSignature->sign(self::DATA), $ajaxSignature->sign(self::DATA));
    }

    public function testSignatureDependsOnCryptKey(): void
    {
        $this->assertNotSame(
            $this->getAjaxSignature('secret')->sign(self::DATA),
            $this->getAjaxSignature('other')->sign(self::DATA)
        );
    }

    public function testSignatureDependsOnArea(): void
    {
        $this->assertNotSame(
            $this->getAjaxSignature('secret', 'frontend')->sign(self::DATA),
            $this->getAjaxSignature('secret', 'adminhtml')->sign(self::DATA)
        );
    }

    public function testSignatureDependsOnStore(): void
    {
        $this->assertNotSame(
            $this->getAjaxSignature('secret', 'frontend', 'default')->sign(self::DATA),
            $this->getAjaxSignature('secret', 'frontend', 'nl')->sign(self::DATA)
        );
    }

    public function testSignatureDependsOnLoggedInState(): void
    {
        $this->assertNotSame(
            $this->getAjaxSignature('secret', 'frontend', 'default', false, 1)->sign(self::DATA),
            $this->getAjaxSignature('secret', 'frontend', 'default', true, 1)->sign(self::DATA)
        );
    }

    public function testSignatureDependsOnCustomerGroup(): void
    {
        $this->assertNotSame(
            $this->getAjaxSignature('secret', 'frontend', 'default', true, 1)->sign(self::DATA),
            $this->getAjaxSignature('secret', 'frontend', 'default', true, 2)->sign(self::DATA)
        );
    }

    public function testSignFailsWithoutCryptKey(): void
    {
        $this->expectException(RuntimeException::class);
        $this->getAjaxSignature('')->sign(self::DATA);
    }

    public function testSignWithoutAreaCode(): void
    {
        $this->assertMatchesRegularExpression(
            '/^[a-f0-9]{64}$/',
            $this->getAjaxSignature('secret', null)->sign(self::DATA)
        );
    }

    public function testSignFailsOnInvalidUtf8(): void
    {
        $this->expectException(\JsonException::class);
        $this->getAjaxSignature('secret')->sign(['request' => ['params' => ['x' => "\xFF"]]]);
    }

    public function testVerify(): void
    {
        $ajaxSignature = $this->getAjaxSignature('secret');
        $signature = $ajaxSignature->sign(self::DATA);

        $this->assertTrue($ajaxSignature->verify(self::DATA, $signature));
        $this->assertFalse($ajaxSignature->verify(self::DATA, ''));
        $this->assertFalse($ajaxSignature->verify(self::DATA, str_repeat('0', 64)));

        $tamperedData = self::DATA;
        $tamperedData['handles'][] = 'customer_account';
        $this->assertFalse($ajaxSignature->verify($tamperedData, $signature));
    }

    public function testScopeHashChangesWithEveryPartOfTheScope(): void
    {
        $hash = $this->getAjaxSignature('secret')->getScopeHash(self::DATA);

        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $hash);
        $this->assertSame($hash, $this->getAjaxSignature('secret')->getScopeHash(self::DATA));

        $others = [
            'area' => $this->getAjaxSignature('secret', 'adminhtml'),
            'store' => $this->getAjaxSignature('secret', storeCode: 'nl'),
            'login' => $this->getAjaxSignature('secret', isLoggedIn: true),
            'group' => $this->getAjaxSignature('secret', customerGroupId: 2),
            'form key' => $this->getAjaxSignature('secret', formKey: 'formkey2'),
            'crypt key' => $this->getAjaxSignature('other'),
        ];
        foreach ($others as $name => $other) {
            $this->assertNotSame($hash, $other->getScopeHash(self::DATA), $name);
        }
    }

    public function testScopeHashDoesNotDependOnTheSignedData(): void
    {
        $ajaxSignature = $this->getAjaxSignature('secret');

        $this->assertSame(
            $ajaxSignature->getScopeHash(self::DATA),
            $ajaxSignature->getScopeHash(['handles' => ['customer_account'], 'scope' => ['area' => 'adminhtml']])
        );
    }

    public function testPublicScopeHashIsNotBoundToTheSession(): void
    {
        $data = [...self::DATA, 'binding' => 'public'];

        $this->assertSame(
            $this->getAjaxSignature('secret', formKey: 'formkey1')->getScopeHash($data),
            $this->getAjaxSignature('secret', formKey: 'formkey2')->getScopeHash($data)
        );
    }

    public function testScopeHashIsNotUsableAsSignature(): void
    {
        $ajaxSignature = $this->getAjaxSignature('secret');

        $this->assertFalse($ajaxSignature->verify([], $ajaxSignature->getScopeHash([])));
    }

    private function getAjaxSignature(
        string $cryptKey,
        ?string $areaCode = 'frontend',
        string $storeCode = 'default',
        bool $isLoggedIn = false,
        int $customerGroupId = 0,
        string $formKey = 'formkey1'
    ): AjaxSignature {
        $deploymentConfig = $this->createMock(DeploymentConfig::class);
        $deploymentConfig->method('get')->with('crypt/key')->willReturn($cryptKey);

        $appState = $this->createMock(AppState::class);
        if ($areaCode === null) {
            $appState->method('getAreaCode')->willThrowException(new LocalizedException(new Phrase('No area')));
        } else {
            $appState->method('getAreaCode')->willReturn($areaCode);
        }

        $store = $this->createMock(StoreInterface::class);
        $store->method('getCode')->willReturn($storeCode);
        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        $formKeyModel = $this->createMock(FormKey::class);
        $formKeyModel->method('getFormKey')->willReturn($formKey);

        $httpContext = $this->createMock(HttpContext::class);
        $httpContext->method('getValue')->willReturnMap([
            [CustomerContext::CONTEXT_AUTH, $isLoggedIn],
            [CustomerContext::CONTEXT_GROUP, $customerGroupId],
        ]);

        return new AjaxSignature($deploymentConfig, $appState, $storeManager, $formKeyModel, $httpContext);
    }
}
