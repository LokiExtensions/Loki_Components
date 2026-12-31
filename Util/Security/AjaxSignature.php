<?php declare(strict_types=1);

namespace Loki\Components\Util\Security;

use Magento\Customer\Model\Context as CustomerContext;
use Magento\Framework\App\Area;
use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\App\Http\Context as HttpContext;
use Magento\Framework\App\State as AppState;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\StoreManagerInterface;
use RuntimeException;

class AjaxSignature
{
    /**
     * The signature is only valid for the session (form key) that the page was rendered for
     */
    public const BINDING_SESSION = 'session';

    /**
     * The signature is valid for everyone, for pages that might end up in the full page cache
     */
    public const BINDING_PUBLIC = 'public';

    private const KEY_PURPOSE = 'loki_components_ajax_signature';

    private const SCOPE_KEY_PURPOSE = 'loki_components_ajax_scope';

    public function __construct(
        private readonly DeploymentConfig $deploymentConfig,
        private readonly AppState $appState,
        private readonly StoreManagerInterface $storeManager,
        private readonly FormKey $formKey,
        private readonly HttpContext $httpContext,
    ) {
    }

    public function sign(array $data): string
    {
        return hash_hmac(
            'sha256',
            $this->buildPayload($data),
            $this->getSigningKey(self::KEY_PURPOSE)
        );
    }

    /**
     * Fingerprint of the scope a signature is bound to. It tells an outdated signature apart from a tampered payload
     * and grants no access by itself.
     */
    public function getScopeHash(array $data): string
    {
        $areaCode = $this->getAreaCode();

        return hash_hmac(
            'sha256',
            $this->encode($this->getScope($this->getBinding($data, $areaCode), $areaCode)),
            $this->getSigningKey(self::SCOPE_KEY_PURPOSE)
        );
    }

    public function verify(array $data, string $signature): bool
    {
        $expectedSignature = $this->sign($data);
        return hash_equals($expectedSignature, $signature);
    }

    private function buildPayload(array $data): string
    {
        $areaCode = $this->getAreaCode();
        $binding = $this->getBinding($data, $areaCode);
        unset($data['binding'], $data['scope']);

        $data['binding'] = $binding;
        $data['scope'] = $this->getScope($binding, $areaCode);

        return $this->encode($data);
    }

    private function getScope(string $binding, string $areaCode): array
    {
        $scope = [
            'area' => $areaCode,
            'store' => $this->getStoreCode(),
            'logged_in' => (bool)$this->httpContext->getValue(CustomerContext::CONTEXT_AUTH),
            'group' => (int)$this->httpContext->getValue(CustomerContext::CONTEXT_GROUP),
        ];

        if ($binding === self::BINDING_SESSION) {
            $scope['session'] = hash('sha256', (string)$this->formKey->getFormKey());
        }

        return $scope;
    }

    private function encode(array $data): string
    {
        return json_encode($data, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    /**
     * Anything other than an explicitly public binding on the frontend is bound to the session
     */
    private function getBinding(array $data, string $areaCode): string
    {
        if (($data['binding'] ?? null) === self::BINDING_PUBLIC && $areaCode === Area::AREA_FRONTEND) {
            return self::BINDING_PUBLIC;
        }

        return self::BINDING_SESSION;
    }

    private function getSigningKey(string $purpose): string
    {
        $cryptKey = (string)$this->deploymentConfig->get('crypt/key');
        if ($cryptKey === '') {
            throw new RuntimeException('No crypt key configured');
        }

        return hash_hmac('sha256', $purpose, $cryptKey);
    }

    private function getAreaCode(): string
    {
        try {
            return (string)$this->appState->getAreaCode();
        } catch (LocalizedException) {
            return '';
        }
    }

    private function getStoreCode(): string
    {
        try {
            return (string)$this->storeManager->getStore()->getCode();
        } catch (LocalizedException) {
            return '';
        }
    }
}
