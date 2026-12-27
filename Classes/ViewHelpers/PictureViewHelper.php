<?php

/**
 * Renders a responsive image in modern formats
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */

declare(strict_types=1);

namespace Tollwerk\TwBase\ViewHelpers;

use Override;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;
use Tollwerk\TwBase\Exception\ViewHelperException;
use Tollwerk\TwBase\Media\MediaConfiguration;
use Tollwerk\TwBase\Media\MediaService;
use Tollwerk\TwBase\Media\Page\PageCollection;
use Tollwerk\TwBase\Picture\Breakpoint;
use Tollwerk\TwBase\Picture\OptimizedPicture;
use Tollwerk\TwBase\Picture\PictureSources;
use Tollwerk\TwBase\Picture\ProcessedPicture;
use TYPO3\CMS\Core\Cache\CacheDataCollector;
use TYPO3\CMS\Core\Cache\CacheTag;
use TYPO3\CMS\Core\Page\AssetCollector;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\FileInterface;
use TYPO3\CMS\Core\Resource\FileReference;
use TYPO3\CMS\Core\TypoScript\FrontendTypoScript;
use TYPO3\CMS\Extbase\Domain\Model\FileReference as ExtbaseFileReference;
use TYPO3\CMS\Extbase\Service\ImageService;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractTagBasedViewHelper;
use TYPO3Fluid\Fluid\Core\ViewHelper\TagBuilder;

/**
 * Renders a responsive image in modern formats
 *
 * A picture element with a source for each modern format and the original as image, each in the widths of the
 * descriptors. The alternative text comes from the metadata of the file unless given; an empty one marks a decorative
 * image. SVG images are vector graphics and render as they are.
 *
 * Breakpoints give other crops, widths and sizes for media queries, such as a square crop on narrow screens: each
 * becomes sources for its media query, in the order given, before those of the image. Every source carries the width
 * and height of its crop, so the browser reserves the space of the crop it picks.
 *
 * With a result of lean-media for the image, its crop and widths, a breakpoint offers its files instead: a source for
 * each format that is smaller than the optimized original, the most economical first, and the optimized original as
 * fallback; a vector graphic is the one optimized by SVGO. Without a result, TYPO3 processes the image as before and
 * the request goes into the queue of lean-media; the argument "formats" applies to TYPO3 alone. If lean-media drew a
 * preview of the image, it lies beneath the picture until the image covers it; a page without the stylesheets of
 * tw-base leaves it out.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */
final class PictureViewHelper extends AbstractTagBasedViewHelper
{
    /**
     * Stylesheet of a picture with a preview
     *
     * @var string
     */
    private const string STYLESHEET = 'EXT:tw_base/Resources/Public/Components/Picture/Picture.css';

    /**
     * Tag of the image inside the picture
     *
     * @var string
     */
    #[Override]
    protected $tagName = 'img';

    /**
     * Constructor
     *
     * @param ImageService     $imageService Processes images
     * @param ProcessedPicture $processed    Files from the image processing of TYPO3
     * @param OptimizedPicture $optimized    Files from lean-media
     * @param AssetCollector   $assets       Stylesheets of the page
     */
    public function __construct(
        private readonly ImageService $imageService,
        private readonly ProcessedPicture $processed,
        private readonly OptimizedPicture $optimized,
        private readonly AssetCollector $assets,
    ) {
        parent::__construct();
    }

    /**
     * Register the arguments
     *
     * @return void
     */
    public function initializeArguments(): void
    {
        parent::initializeArguments();
        $this->registerArgument('image', FileInterface::class . '|' . ExtbaseFileReference::class, 'Image', true);
        $widths = implode('w, ', MediaConfiguration::DEFAULT_WIDTHS) . 'w';
        $this->registerArgument('srcset', 'string', 'Width descriptors', false, $widths);
        $this->registerArgument('sizes', 'string', 'Sizes the image is shown at', false, '100vw');
        $this->registerArgument('formats', 'string', 'Further formats, if TYPO3 processes them', false, 'avif, webp');
        $this->registerArgument('cropVariant', 'string', 'Crop variant', false, 'default');
        $this->registerArgument('breakpoints', 'array', 'Breakpoints, each with "media" and optionally '
            . '"cropVariant", "srcset" and "sizes", which default to those of the image', false, []);
        $this->registerArgument('alt', 'string', 'Alternative text, if it differs from the metadata', false);
        $this->registerArgument('loading', 'string', 'Loading of the image', false, 'lazy');
        $this->registerArgument('maxWidth', 'int', 'Largest width the image takes, 0 for any', false, 0);
        $this->registerArgument('maxHeight', 'int', 'Largest height the image takes, 0 for any', false, 0);
    }

    /**
     * Render the picture
     *
     * @return string Picture, or an empty string if the file is not available, as with f:image, or has no public
     *                address
     *
     * @throws ViewHelperException If the image is missing, cannot be processed or an argument is invalid
     * @throws RuntimeException If the storage of the file cannot be found
     */
    public function render(): string
    {
        $image = $this->image();
        $file = $image instanceof FileReference ? $image->getOriginalFile() : $image;
        if ($this->isUnavailable($file)) {
            return '';
        }

        $this->tag->addAttribute('alt', $this->text($this->arguments['alt'] ?? $image->getProperty('alternative')));
        $this->tag->addAttribute('loading', $this->string('loading'));
        $this->tag->addAttribute('decoding', 'async');
        if ($file instanceof File) {
            // The page renders again when a result of lean-media is there or the file changes
            $this->cacheCollector()?->addCacheTags(new CacheTag(MediaService::TAG . $file->getUid()));
        }

        if ($image->getExtension() === 'svg') {
            return $this->vector($file, $image);
        }

        $markup = '';
        foreach ($this->breakpoints() as $breakpoint) {
            $sources = $this->sources($file, $image, $breakpoint);
            if (!$sources instanceof PictureSources) {
                return '';
            }

            $markup .= $this->sourceTags($breakpoint, $sources);
        }

        $breakpoint = new Breakpoint(
            null,
            $this->string('cropVariant'),
            $this->string('srcset'),
            $this->string('sizes'),
        );
        $sources = $this->sources($file, $image, $breakpoint);
        if (!$sources instanceof PictureSources) {
            return '';
        }

        $this->tag->addAttribute('src', $sources->src);
        // An image without widths, such as a GIF that TYPO3 leaves as it is, needs neither candidates nor sizes
        $this->tag->addAttribute('srcset', ($sources->srcset === '') ? null : $sources->srcset);
        $this->tag->addAttribute('sizes', ($sources->srcset === '') ? null : $breakpoint->sizes);
        $this->addSize($sources->width, $sources->height);
        $markup .= $this->sourceTags($breakpoint, $sources);
        $picture = '<picture>' . $markup . $this->tag->render() . '</picture>';
        // Without the stylesheet, the preview would stand beside the image instead of beneath it
        if (($sources->preview === null) || !$this->resourcesWanted()) {
            return $picture;
        }

        $this->assets->addStyleSheet('tw-base:picture', self::STYLESHEET);

        return '<span class="Picture">' . $picture . $sources->preview . '</span>';
    }

    /**
     * Picture of a vector graphic, optimized by SVGO if the result of lean-media is there
     *
     * @param FileInterface $file  File of the graphic
     * @param FileInterface $image Graphic, possibly a reference
     *
     * @return string Picture
     */
    private function vector(FileInterface $file, FileInterface $image): string
    {
        $vector = ($file instanceof File) ? $this->optimized->vector($file) : null;
        $this->tag->addAttribute('src', $vector ?? $this->imageService->getImageUri($image));
        // As for a raster image, width and height keep the place of the graphic free while it loads
        [$width, $height] = [$image->getProperty('width'), $image->getProperty('height')];
        $this->addSize(\is_int($width) ? $width : 0, \is_int($height) ? $height : 0);

        return '<picture>' . $this->tag->render() . '</picture>';
    }

    /**
     * Width and height of the image, scaled down to the largest ones it may take
     *
     * @param integer $width  Width of the file, 0 if unknown
     * @param integer $height Height of the file, 0 if unknown
     *
     * @return void
     */
    private function addSize(int $width, int $height): void
    {
        $scale = 1;
        foreach (['maxWidth' => $width, 'maxHeight' => $height] as $limit => $size) {
            $most = $this->arguments[$limit] ?? 0;
            $scale = (\is_int($most) && $most > 0 && $size > 0) ? min($scale, $most / $size) : $scale;
        }

        foreach (['width' => $width, 'height' => $height] as $dimension => $size) {
            $this->tag->addAttribute($dimension, ($size > 0) ? (string) round($size * $scale) : null);
        }
    }

    /**
     * The files of a breakpoint, from lean-media if its result is there
     *
     * @param FileInterface $file       File of the image
     * @param FileInterface $image      Image, possibly a reference with crop variants
     * @param Breakpoint    $breakpoint Breakpoint
     *
     * @return PictureSources|null Files, or NULL if the image has no public address
     *
     * @throws ViewHelperException If the image cannot be processed or the descriptors are invalid
     */
    private function sources(FileInterface $file, FileInterface $image, Breakpoint $breakpoint): ?PictureSources
    {
        return (($file instanceof File) ? $this->optimized->sources($file, $image, $breakpoint) : null)
            ?? ((PageCollection::of($this->request()) instanceof PageCollection)
                ? PictureSources::unseen()
                : $this->processed->sources($image, $breakpoint, $this->string('formats')));
    }

    /**
     * Source elements of a breakpoint: one for each further format and, with a media query, the fallback
     *
     * @param Breakpoint     $breakpoint Breakpoint
     * @param PictureSources $sources    Its files
     *
     * @return string
     */
    private function sourceTags(Breakpoint $breakpoint, PictureSources $sources): string
    {
        $candidates = $sources->sources;
        if ($breakpoint->media !== null) {
            // Without a type every browser takes it, which keeps the image of the picture from other media queries;
            // an image without widths offers its address
            $candidates[''] = ($sources->srcset === '') ? $sources->src : $sources->srcset;
        }

        $markup = '';
        foreach ($candidates as $type => $srcset) {
            $tag = new TagBuilder('source');
            $tag->addAttribute('media', $breakpoint->media);
            $tag->addAttribute('type', ($type === '') ? null : $type);
            $tag->addAttribute('srcset', $srcset);
            $tag->addAttribute('sizes', ($sources->srcset === '') ? null : $breakpoint->sizes);
            if ($breakpoint->media !== null) {
                // The size of the crop, for the space the browser keeps free; the image carries its own
                $tag->addAttribute('width', (string) $sources->width);
                $tag->addAttribute('height', (string) $sources->height);
            }

            $markup .= $tag->render();
        }

        return $markup;
    }

    /**
     * The breakpoints with a media query
     *
     * @return list<Breakpoint>
     *
     * @throws ViewHelperException If a breakpoint has no media query
     */
    private function breakpoints(): array
    {
        $breakpoints = [];
        foreach ((array) ($this->arguments['breakpoints'] ?? []) as $settings) {
            $settings = \is_array($settings) ? $settings : [];
            $media = $this->text($settings['media'] ?? '');
            if (trim($media) === '') {
                throw new ViewHelperException('A breakpoint needs a media query', 1797000101);
            }

            $breakpoints[] = new Breakpoint(
                $media,
                $this->text($settings['cropVariant'] ?? $this->string('cropVariant')),
                $this->text($settings['srcset'] ?? $this->string('srcset')),
                $this->text($settings['sizes'] ?? $this->string('sizes')),
            );
        }

        return $breakpoints;
    }

    /**
     * Whether the page gets the stylesheets of tw-base, as config.tx_twbase.resources of its TypoScript says
     *
     * @return boolean
     */
    private function resourcesWanted(): bool
    {
        $typoScript = $this->request()?->getAttribute('frontend.typoscript');
        $options = $typoScript instanceof FrontendTypoScript ? $typoScript->getConfigArray()['tx_twbase.'] ?? [] : [];

        return !\is_array($options) || ($options['resources'] ?? '') !== '0';
    }

    /**
     * The request of the page, if there is a page
     *
     * @return ServerRequestInterface|null Request, or NULL outside a page
     */
    private function request(): ?ServerRequestInterface
    {
        $context = $this->renderingContext;
        $request = ($context?->hasAttribute(ServerRequestInterface::class) === true)
            ? $context->getAttribute(ServerRequestInterface::class)
            : null;

        return ($request instanceof ServerRequestInterface) ? $request : null;
    }

    /**
     * Collector of the cache tags of the page, if there is a page
     *
     * @return CacheDataCollector|null Collector, or NULL outside a page
     */
    private function cacheCollector(): ?CacheDataCollector
    {
        $collector = $this->request()?->getAttribute('frontend.cache.collector');

        return ($collector instanceof CacheDataCollector) ? $collector : null;
    }

    /**
     * The image to render
     *
     * @return FileInterface
     *
     * @throws ViewHelperException If the image is missing
     */
    private function image(): FileInterface
    {
        $image = $this->arguments['image'] ?? null;
        if ($image instanceof ExtbaseFileReference) {
            $image = $image->getOriginalResource();
        }

        if (!$image instanceof FileInterface) {
            throw new ViewHelperException('The picture has no image', 1795547101);
        }

        return $image;
    }

    /**
     * Whether the file of an image is missing, deleted or in a storage that is offline
     *
     * @param FileInterface $file File of the image
     *
     * @return boolean
     *
     * @throws RuntimeException If the storage of the file cannot be found
     */
    private function isUnavailable(FileInterface $file): bool
    {
        return $file instanceof File && ($file->isMissing() || $file->isDeleted() || !$file->getStorage()->isOnline());
    }

    /**
     * Value as text
     *
     * @param mixed $value Value
     *
     * @return string Text, or an empty string if the value is not scalar
     */
    private function text(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }

    /**
     * String argument
     *
     * @param string $name Name of the argument
     *
     * @return string
     */
    private function string(string $name): string
    {
        return $this->text($this->arguments[$name] ?? '');
    }
}
