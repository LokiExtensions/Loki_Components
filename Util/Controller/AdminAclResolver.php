<?php declare(strict_types=1);

namespace Loki\Components\Util\Controller;

use Magento\Backend\App\AbstractAction as BackendAction;
use Magento\Framework\App\Area;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\Router\ActionList;
use Magento\Framework\View\Element\AbstractBlock;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Determine the ACL resource that is required to update a component in the Admin Panel: The "acl_resource" of the
 * block, or otherwise the ADMIN_RESOURCE of the admin controller that rendered the page. Without either, access is
 * denied (null is returned)
 */
class AdminAclResolver
{
    private const GENERIC_RESOURCE = 'Magento_Backend::admin';
    private const OWN_CONTROLLER_NAMESPACE = 'Loki\\Components\\Controller\\';

    public function __construct(
        private readonly ActionList $actionList,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function resolve(AbstractBlock $block, RequestInterface $request): ?string
    {
        $aclResource = $block->getData('acl_resource');
        if (is_string($aclResource) && $aclResource !== '') {
            return $aclResource;
        }

        $pageAclResource = $this->getPageAclResource($request);
        if (is_string($pageAclResource)) {
            return $pageAclResource;
        }

        $this->logger->warning(sprintf(
            'Access denied to Loki component "%s": Add an "acl_resource" argument to the block',
            (string)$block->getNameInLayout()
        ));

        return null;
    }

    /**
     * The request contains the route of the page that the component was rendered on (see RequestDataLoader)
     */
    private function getPageAclResource(RequestInterface $request): ?string
    {
        if (false === $request instanceof HttpRequest) {
            return null;
        }

        $controllerModule = (string)$request->getControllerModule();
        $controllerName = (string)$request->getControllerName();
        $actionName = (string)$request->getActionName();
        if ($controllerModule === '' || $controllerName === '' || $actionName === '') {
            return null;
        }

        try {
            $className = $this->actionList->get($controllerModule, Area::AREA_ADMINHTML, $controllerName, $actionName);
        } catch (Throwable) {
            return null;
        }

        if (false === is_string($className) || false === is_subclass_of($className, BackendAction::class)) {
            return null;
        }

        if (str_starts_with(ltrim($className, '\\'), self::OWN_CONTROLLER_NAMESPACE)) {
            return null;
        }

        $constantName = $className . '::ADMIN_RESOURCE';
        if (false === defined($constantName)) {
            return null;
        }

        $aclResource = constant($constantName);
        if (false === is_string($aclResource) || $aclResource === '' || $aclResource === self::GENERIC_RESOURCE) {
            return null;
        }

        return $aclResource;
    }
}
