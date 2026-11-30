<?php declare(strict_types=1);

namespace Loki\Components\Test\Unit\Stub;

use Magento\Backend\App\Action;
use Magento\Framework\App\ResponseInterface;

class AdminControllerStub extends Action
{
    public const ADMIN_RESOURCE = 'Vendor_Module::page';

    public function execute(): ResponseInterface
    {
        return $this->getResponse();
    }
}
