<?php declare(strict_types=1);

namespace Loki\Components\Filter;

use Loki\Components\Component\ComponentInterface;

class FilterScope
{
    private ComponentInterface|null $component = null;
    private mixed $property = null;

    /**
     * @var array<int, int|string>
     */
    private array $path = [];

    public function getComponent(): ?ComponentInterface
    {
        return $this->component;
    }

    public function setComponent(?ComponentInterface $component): void
    {
        $this->component = $component;
    }

    public function getProperty(): mixed
    {
        return $this->property;
    }

    public function setProperty(mixed $property): void
    {
        $this->property = $property;
    }

    /**
     * Keys leading from the top of the filtered data to the current value, including the property itself
     *
     * @return array<int, int|string>
     */
    public function getPath(): array
    {
        return $this->path;
    }

    /**
     * @param array<int, int|string> $path
     */
    public function setPath(array $path): void
    {
        $this->path = $path;
    }
}
