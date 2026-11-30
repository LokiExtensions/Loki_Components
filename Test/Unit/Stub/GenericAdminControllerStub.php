<?php declare(strict_types=1);

namespace Loki\Components\Test\Unit\Stub;

use Magento\Backend\App\Action;
use Magento\Framework\App\ResponseInterface;

class GenericAdminControllerStub extends Action
{
    public function execute(): ResponseInterface
    {
        return $this->getResponse();
    }
}
