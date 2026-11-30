<?php declare(strict_types=1);

namespace Loki\Components\Plugin;

use Magento\Framework\View\Element\Template;
use Yireo\CspUtilities\Util\ReplaceInlineScripts;

/**
 * @deprecated No longer registered as a plugin: this trusted every script in the output of any block with
 * "loki-components" in its name, including injected scripts. The static script blocks of this module are now
 * added to the "allowedBlocks" of \Yireo\CspUtilities\Plugin\AddCspInlineScripts via etc/di.xml instead
 */
class AddCspInlineScripts
{
    public function __construct(
        ReplaceInlineScripts $replaceInlineScripts
    ) {
    }

    public function afterToHtml(Template $block, $html): string
    {
        return (string)$html;
    }
}
