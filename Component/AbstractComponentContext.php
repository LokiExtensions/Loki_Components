<?php
declare(strict_types=1);

namespace Loki\Components\Component;

use BadMethodCallException;
use Throwable;

class AbstractComponentContext implements ComponentContextInterface
{
    public function __construct(
        protected array $parentContexts = [],
        protected array $dependencies = []
    ) {
    }

    public function __call(string $methodName, array $arguments)
    {
        $objectName = lcfirst(substr($methodName, 3));
        if (str_starts_with($methodName, 'get')) {
            if (array_key_exists($objectName, $this->dependencies)) {
                return $this->dependencies[$objectName];
            }
        }

        $exceptionMessages = [];
        foreach ($this->parentContexts as $parentContext) {
            try {
                return $parentContext->{$methodName}(...$arguments);
            } catch (Throwable $e) {
                $exceptionMessages[] = $e->getMessage();
            }
        }

        // Not a LocalizedException, because these internals should never be shown to a customer
        throw new BadMethodCallException(sprintf(
            'Invalid method %s::%s. No object "%s": %s. Exceptions: %s',
            get_class($this),
            $methodName,
            $objectName,
            implode(', ', array_keys($this->dependencies)),
            implode(', ', $exceptionMessages)
        ));
    }
}
