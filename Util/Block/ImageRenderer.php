<?php declare(strict_types=1);

namespace Loki\Components\Util\Block;

use DOMAttr;
use DOMElement;
use DOMXPath;
use Exception;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\App\State as AppState;
use Magento\Framework\Escaper;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Filesystem;
use Magento\Framework\View\Asset\File as AssetFile;
use Magento\Framework\View\Asset\File\NotFoundException;
use Magento\Framework\View\Asset\Repository as AssetRepository;
use Magento\Framework\View\Element\AbstractBlock;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use RuntimeException;
use SimpleXMLElement;

class ImageRenderer implements ArgumentInterface
{
    private ?Filesystem\Directory\ReadInterface $fileDriver = null;

    private ?AbstractBlock $block = null;

    /** @var array<string, SimpleXMLElement> */
    private array $sanitizedSvgs = [];

    public function __construct(
        Filesystem $filesystem,
        private readonly AssetRepository $assetRepository,
        private readonly DirectoryList $directoryList,
        private readonly AppState $appState,
        private readonly Escaper $escaper,
        private readonly string $iconSet = 'default',
        private readonly string $iconPrefix = 'Loki_Components::icon',
        private readonly int $iconSize = 20,
    ) {
        $this->fileDriver = $filesystem->getDirectoryRead(DirectoryList::ROOT);
    }

    public function get(string $image, array $attributes = []): string
    {
        if ($this->isAssetId($image)) {
            return $this->getByAssetId($image, $attributes);
        }

        if ($this->fileDriver->isFile($image)) {
            return $this->getByFile($image, $attributes);
        }

        return $this->getImageTag($image, $attributes);
    }

    public function getByAssetId(string $assetId, array $attributes = []): ?string
    {
        if (!preg_match('/^([A-Z][A-Za-z0-9_]+)::(.+)$/', $assetId)) {
            throw new RuntimeException('Not an asset ID: '.$assetId);
        }

        $asset = $this->assetRepository->createAsset($assetId);

        if (str_ends_with($assetId, '.svg')) {
            return $this->getIconOutput($asset->getSourceFile(), $attributes);
        }

        return $this->getImageTag($asset->getUrl(), $attributes);
    }

    /**
     * @param string $imageUrl
     * @param array  $attributes
     *
     * @return string
     */
    public function getByUrl(string $imageUrl, array $attributes = []): string
    {
        return $this->getImageTag($imageUrl, $attributes);
    }

    public function getByFile(string $imageFile, array $attributes = []): string
    {
        if (str_ends_with($imageFile, '.svg')) {
            return $this->getIconOutput($imageFile, $attributes);
        }

        throw new RuntimeException('Unable to convert file into image URL: '.$imageFile);
    }

    public function icon(AbstractBlock $block, string $iconId, array $attributes = [])
    {
        $this->block = $block;
        $iconSize = $this->getIconSize($iconId);

        if (!preg_match('/^([A-Za-z0-9_]+)::(.+)$/', $iconId)) {
            $iconId = $this->iconPrefix
                . '/' . $this->iconSet
                . '/' . $iconId;
        }

        if (false === str_ends_with($iconId, '.svg')) {
            $iconId .= '.svg';
        }

        $attributes = [
            ...$attributes,
            'width'  => $iconSize,
            'height' => $iconSize,
        ];

        if ($this->isAssetId($iconId)) {
            return $this->getByAssetId($iconId, $attributes);
        }

        return $this->getIconOutput($iconId, $attributes);
    }

    public function getIconOutput(
        string $sourceFile,
        array $attributes = []
    ): string {
        if ($sourceFile === '') {
            return $this->getOutputError('No source file');
        }

        if (false === str_ends_with(strtolower($sourceFile), '.svg')) {
            return $this->getOutputError('Source file "' . $sourceFile . '" is not an SVG file');
        }

        if (false === $this->fileDriver->isFile($sourceFile)) {
            return $this->getOutputError(
                'Source file "' . $sourceFile . '" does not exist'
            );
        }

        $iconPath = str_replace(
            $this->directoryList->getRoot() . '/',
            '',
            $sourceFile
        );

        try {
            $svgElement = $this->sanitizedSvgs[$iconPath] ??= $this->loadSanitizedSvg($iconPath);

            return $this->renderSvg(clone $svgElement, $attributes);
        } catch (Exception $e) {
            return $this->getOutputError($e->getMessage());
        }
    }

    private function getIconSize(string $iconId): int
    {
        $iconConfiguration = $this->getIconConfiguration();
        if (isset($iconConfiguration[$iconId]['size'])) {
            return (int)$iconConfiguration[$iconId]['size'];
        }

        return $this->iconSize;
    }

    private function getIconConfiguration(): array
    {
        if (false === $this->block instanceof AbstractBlock) {
            return [];
        }

        return (array)$this->block->getIcons();
    }

    private function getImageTag(
        string $imageUrl,
        array $attributes = []
    ): string {
        $htmlAttributes = [];
        foreach ($attributes as $attributeName => $attributeValue) {
            if (false === $this->isValidAttributeName((string)$attributeName)) {
                continue;
            }

            if ($attributeValue === true) {
                $htmlAttributes[] = $attributeName;
                continue;
            }

            if ($attributeValue === false || $attributeValue === null || !is_scalar($attributeValue)) {
                continue;
            }

            $htmlAttributes[] = $attributeName . '="' . $this->escaper->escapeHtmlAttr((string)$attributeValue) . '"';
        }

        $htmlAttributes[] = 'loading="lazy"';
        $htmlAttributes = implode(' ', $htmlAttributes);

        return '<img src="' . $this->escaper->escapeUrl($imageUrl) . '" ' . $htmlAttributes . ' />';
    }

    private function isValidAttributeName(string $attributeName): bool
    {
        return (bool)preg_match('/^[a-zA-Z_:@][a-zA-Z0-9_:@.\-]*$/', $attributeName);
    }

    private function loadSanitizedSvg(string $iconPath): SimpleXMLElement
    {
        $svgElement = new SimpleXMLElement($this->fileDriver->readFile($iconPath), LIBXML_NONET);
        $svgElement->registerXPathNamespace(
            'svg', 'http://www.w3.org/2000/svg'
        );
        $svgElement->registerXPathNamespace(
            'xlink', 'http://www.w3.org/1999/xlink'
        );
        $this->sanitizeSvg($svgElement);

        return $svgElement;
    }

    private function renderSvg(SimpleXMLElement $svgElement, array $attributes): string
    {
        foreach ($attributes as $attributeName => $attributeValue) {
            if (is_array($attributeValue)) {
                continue;
            }

            $existingAttribute = array_keys(iterator_to_array($svgElement->attributes()));
            if (in_array($attributeName, $existingAttribute)) {
                $svgElement->attributes()->$attributeName = $attributeValue;
                continue;
            }

            $svgElement->addAttribute($attributeName, (string)$attributeValue);
        }

        $svgElement->addAttribute('x-ignore', '');

        $xmlString = (string)$svgElement->asXML();
        $xmlString = str_replace("<?xml version=\"1.0\"?>\n", '', $xmlString);

        return $xmlString;
    }

    private function sanitizeSvg(SimpleXMLElement $svgElement): void
    {
        $domElement = dom_import_simplexml($svgElement);
        if (null === $domElement->ownerDocument) {
            return;
        }

        $xpath = new DOMXPath($domElement->ownerDocument);

        $unsafeElements = $xpath->query(
            '//*[local-name()="script" or local-name()="foreignObject"]',
            $domElement
        );
        foreach (iterator_to_array($unsafeElements ?: []) as $unsafeElement) {
            $unsafeElement->parentNode?->removeChild($unsafeElement);
        }

        $attributes = $xpath->query('//@*', $domElement);
        foreach (iterator_to_array($attributes ?: []) as $attribute) {
            if (false === $attribute instanceof DOMAttr || false === $this->isUnsafeSvgAttribute($attribute)) {
                continue;
            }

            $ownerElement = $attribute->ownerElement;
            if ($ownerElement instanceof DOMElement) {
                $ownerElement->removeAttributeNode($attribute);
            }
        }
    }

    private function isUnsafeSvgAttribute(DOMAttr $attribute): bool
    {
        $name = strtolower($attribute->localName ?? $attribute->nodeName);
        if (str_starts_with($name, 'on')) {
            return true;
        }

        if (false === in_array($name, ['href', 'to', 'from', 'values'], true)) {
            return false;
        }

        $value = strtolower((string)preg_replace('/[\x00-\x20]+/', '', $attribute->value));

        return str_contains($value, 'javascript:')
            || str_contains($value, 'vbscript:')
            || str_contains($value, 'data:text/html');
    }

    private function getOutputError(string $error): string
    {
        if ($this->appState->getMode() === AppState::MODE_DEVELOPER) {
            return '<!-- ' . str_replace(['--', '>'], ['- -', '&gt;'], $error) . ' -->';
        }

        return '';
    }

    private function isAssetId(string $assetId): bool
    {
        if (preg_match('/^([A-Z][A-Za-z0-9_]+)::(.+)$/', $assetId)) {
            return true;
        }

        return false;
    }
}
