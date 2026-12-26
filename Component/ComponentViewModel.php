<?php
declare(strict_types=1);

namespace Loki\Components\Component;

use Loki\Components\Attribute\JsProperty;
use Loki\Components\Util\Block\GetElementId;
use Magento\Framework\App\ObjectManager;
use Magento\Framework\View\Element\AbstractBlock;
use Loki\Components\Filter\Filter;
use Loki\Components\Messages\LocalMessage;
use Loki\Components\Validator\Validator;

class ComponentViewModel implements ComponentViewModelInterface
{
    protected ?ComponentInterface $component = null;
    protected ?Validator $validator = null;
    protected ?Filter $filter = null;
    protected ?AbstractBlock $block = null;
    protected bool $lazyLoad = false;
    protected bool $lazyUpdate = false;
    protected int $lazyUpdateTimeout = 0;
    protected bool $skipQueue = false;
    protected bool $allowRendering = true;
    protected bool $visible = true;
    protected bool $skipValidation = false;

    public function setComponent(ComponentInterface $component): void
    {
        $this->component = $component;
    }

    public function setValidator(Validator $validator): void
    {
        $this->validator = $validator;
    }

    public function setFilter(Filter $filter): void
    {
        $this->filter = $filter;
    }

    public function setBlock(AbstractBlock $block): void
    {
        $this->block = $block;
    }

    public function getComponentName(): string
    {
        return $this->component->getName();
    }

    public function getElementId(): string
    {
        return ObjectManager::getInstance()->get(GetElementId::class)->execute($this->block);
    }

    #[JsProperty(name: 'value')]
    public function getValue(): mixed
    {
        if (false === $this->getComponent()->hasRepository()) {
            return null;
        }

        $value = $this->getComponent()->getRepository()->getValue();
        $value = $this->filter->filter($this->getComponent(), $value);

        if (false === $this->component->isValidated()) {
            $this->validator->validate($this->component, $value);
        }

        return $value;
    }

    public function getBlock(): ?AbstractBlock
    {
        if (false === $this->block instanceof AbstractBlock) {
            $block = $this->getComponent()->getLayout()->getBlock($this->getComponent()->getName());
            if ($block instanceof AbstractBlock) {
                $this->block = $block;
            }
        }

        return $this->block;
    }

    public function hasBlock(): bool
    {
        return $this->block instanceof AbstractBlock;
    }

    public function getValidators(): array
    {
        return [];
    }

    public function getFilters(): array
    {
        return [];
    }

    public function getTargets(): array
    {
        return $this->getComponent()->getTargets();
    }

    public function getTargetString(): string
    {
        return $this->getComponent()->getTargetString();
    }

    public function getMessages(): array
    {
        return $this->component->getLocalMessageRegistry()->getMessages();
    }

    public function getMessageArea(): string
    {
        $messageArea = (string)$this->getBlock()->getMessageArea();
        if (!empty($messageArea)) {
            return $messageArea;
        }

        return 'local';
    }

    public function getContext(): ComponentContextInterface
    {
        return $this->component->getContext();
    }

    protected function getComponent(): ComponentInterface
    {
        return $this->component;
    }

    protected function getRepository(): ?ComponentRepositoryInterface
    {
        return $this->component->getRepository();
    }

    public function getTemplate(): ?string
    {
        return null;
    }

    public function getJsComponentName(): ?string
    {
        return $this->getBlock()->getJsComponentName();
    }

    public function getJsComponentId(): string
    {
        $componentId = ucwords($this->getBlock()->getNameInLayout(), '_.-');

        return preg_replace('#[_.-]+#', '', $componentId);
    }

    public function isValid(): bool
    {
        foreach ($this->getMessages() as $message) {
            if ($message->getType() === LocalMessage::TYPE_ERROR) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return bool
     */
    public function isLazyLoad(): bool
    {
        if ($this->getComponent()->isAjax()) {
            return false;
        }

        if ($this->hasBlock()) {
            $lazyLoad = $this->getBlock()->getLazyLoad();
            if (is_bool($lazyLoad)) {
                return $lazyLoad;
            }
        }

        return $this->lazyLoad;
    }

    public function isLazyUpdate(): bool
    {
        if ($this->hasBlock()) {
            $lazyUpdate = $this->getBlock()->getLazyUpdate();
            if (is_bool($lazyUpdate)) {
                return (bool)$lazyUpdate;
            }
        }

        return $this->lazyUpdate;
    }

    public function getLazyUpdateTimeout(): int
    {
        if ($this->hasBlock()) {
            $lazyUpdateTimeout = $this->getBlock()->getLazyUpdateTimeout();
            if (is_numeric($lazyUpdateTimeout)) {
                return (int)$lazyUpdateTimeout;
            }
        }

        return $this->lazyUpdateTimeout;
    }

    public function isAllowRendering(): bool
    {
        if ($this->hasBlock()) {
            $allowRendering = $this->getBlock()->getAllowRendering();
            if (is_bool($allowRendering)) {
                return $allowRendering;
            }
        }

        return $this->allowRendering;
    }

    public function isVisible(): bool
    {
        return $this->visible;
    }

    public function getJsData(): array
    {
        $jsDataFromBlock = (array)$this->getBlock()->getJsData();
        $resolved = $this->getComponent()->getJsPropertyResolver()->getJsPropertiesWithValue($this);

        return [
            ...(array)$jsDataFromBlock,
            ...$resolved['properties'],
            'lazyLoad' => $this->isLazyLoad(),
            'lazyUpdate' => $this->isLazyUpdate(),
            'lazyUpdateTimeout' => $this->getLazyUpdateTimeout(),
            'skipQueue' => $this->isSkipQueue(),
            'value' => array_key_exists('value', $resolved) ? $resolved['value'] : $this->getValue(),
            'messages' => $this->getMessages(),
            'messageArea' => $this->getMessageArea(),
            'valid' => $this->isValid(),
            'skipValidation' => $this->skipValidation,
        ];
    }

    public function isSkipQueue(): bool
    {
        if ($this->hasBlock()) {
            $skipQueue = $this->getBlock()->getSkipQueue();
            if (is_bool($skipQueue)) {
                return (bool)$skipQueue;
            }
        }

        return $this->skipQueue;
    }
}
