<?php declare(strict_types=1);

namespace Loki\Components\Util;

use Loki\Components\Attribute\JsProperty;
use Loki\Components\Component\ComponentViewModelInterface;
use Loki\Components\Exception\InvalidJsPropertyException;
use ReflectionClass;
use ReflectionMethod;

class JsPropertyResolver
{
    private array $jsPropertyMethods = [];

    public function getJsProperties(ComponentViewModelInterface $componentViewModel): array
    {
        return $this->resolve($componentViewModel, false)['properties'];
    }

    /**
     * Include the result of getValue() if it was invoked for any JS property.
     *
     * @return array{properties: array, value?: mixed}
     */
    public function getJsPropertiesWithValue(ComponentViewModelInterface $componentViewModel): array
    {
        return $this->resolve($componentViewModel, true);
    }

    /** @return array{properties: array, value?: mixed} */
    private function resolve(ComponentViewModelInterface $componentViewModel, bool $captureValue): array
    {
        $result = ['properties' => []];
        foreach ($this->getJsPropertyMethods($componentViewModel::class) as $jsPropertyName => $method) {
            if ($captureValue && strcasecmp($method->getName(), 'getValue') === 0) {
                if (!array_key_exists('value', $result)) {
                    $result['value'] = $method->invoke($componentViewModel);
                }

                $result['properties'][$jsPropertyName] = $result['value'];
                continue;
            }

            $result['properties'][$jsPropertyName] = $method->invoke($componentViewModel);
        }

        return $result;
    }

    private function getJsPropertyMethods(string $className): array
    {
        if (isset($this->jsPropertyMethods[$className])) {
            return $this->jsPropertyMethods[$className];
        }

        $class = new ReflectionClass($className);
        $this->assertNoNonPublicJsProperties($class);

        $jsPropertyMethods = [];
        foreach ($class->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            foreach ($this->getJsPropertyNames($method) as $jsPropertyName) {
                $jsPropertyMethods[$jsPropertyName] = $method;
            }
        }

        $this->jsPropertyMethods[$className] = $jsPropertyMethods;

        return $jsPropertyMethods;
    }

    private function assertNoNonPublicJsProperties(ReflectionClass $class): void
    {
        while (false !== $class) {
            $methods = $class->getMethods(ReflectionMethod::IS_PROTECTED | ReflectionMethod::IS_PRIVATE);
            foreach ($methods as $method) {
                if ($method->getDeclaringClass()->getName() !== $class->getName()) {
                    continue;
                }

                foreach ($method->getAttributes(JsProperty::class) as $attribute) {
                    throw new InvalidJsPropertyException(sprintf(
                        '#[JsProperty(name: "%s")] is only allowed on public methods: %s::%s()',
                        $attribute->newInstance()->name,
                        $class->getName(),
                        $method->getName()
                    ));
                }
            }

            $class = $class->getParentClass();
        }
    }

    private function getJsPropertyNames(ReflectionMethod $method): array
    {
        $jsPropertyNames = [];
        $methodName = $method->getName();
        $classMethod = $method;

        while (true) {
            foreach ($classMethod->getAttributes(JsProperty::class) as $attribute) {
                $jsPropertyNames[] = $attribute->newInstance()->name;
            }

            $parentClass = $classMethod->getDeclaringClass()->getParentClass();
            if (false === $parentClass || false === $parentClass->hasMethod($methodName)) {
                break;
            }

            $classMethod = $parentClass->getMethod($methodName);
            if (false === $classMethod->isPublic()) {
                break;
            }
        }

        return array_values(array_unique($jsPropertyNames));
    }
}
