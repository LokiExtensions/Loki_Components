<?php
declare(strict_types=1);

namespace Loki\Components\Test\Eris;

use Eris\Generators;
use Eris\TestTrait;
use Loki\Components\Util\Security\AjaxSignature;
use Magento\Customer\Model\Context as CustomerContext;
use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\App\Http\Context as HttpContext;
use Magento\Framework\App\State as AppState;
use Magento\Framework\Data\Form\FormKey;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;

class AjaxSignatureTest extends TestCase
{
    use TestTrait;

    public function testSignatureIsOnlyValidWhileTheScopeHashIsUnchanged(): void
    {
        $scope = static fn () => Generators::tuple(
            Generators::bool(),
            Generators::choose(0, 2),
            Generators::elements('formkey1', 'formkey2'),
        );

        $this->forAll($scope(), $scope(), Generators::elements('session', 'public'))->then(
            function (array $before, array $after, string $binding): void {
                $data = ['handles' => ['default'], 'binding' => $binding];
                $signed = $this->getAjaxSignature(...$before);
                $current = $this->getAjaxSignature(...$after);

                $this->assertSame(
                    $signed->getScopeHash($data) === $current->getScopeHash($data),
                    $current->verify($data, $signed->sign($data))
                );
            }
        );
    }

    private function getAjaxSignature(bool $isLoggedIn, int $groupId, string $formKey): AjaxSignature
    {
        $deploymentConfig = $this->createStub(DeploymentConfig::class);
        $deploymentConfig->method('get')->willReturn('secret');

        $appState = $this->createStub(AppState::class);
        $appState->method('getAreaCode')->willReturn('frontend');

        $store = $this->createStub(StoreInterface::class);
        $store->method('getCode')->willReturn('default');
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        $formKeyModel = $this->createStub(FormKey::class);
        $formKeyModel->method('getFormKey')->willReturn($formKey);

        $httpContext = $this->createStub(HttpContext::class);
        $httpContext->method('getValue')->willReturnMap([
            [CustomerContext::CONTEXT_AUTH, $isLoggedIn],
            [CustomerContext::CONTEXT_GROUP, $groupId],
        ]);

        return new AjaxSignature($deploymentConfig, $appState, $storeManager, $formKeyModel, $httpContext);
    }
}
