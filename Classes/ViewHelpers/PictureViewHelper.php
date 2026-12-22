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

use Closure;
use Exception;
use Override;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;
use Tollwerk\TwBase\Exception\UnexpectedValueException;
use Tollwerk\TwBase\Exception\ViewHelperException;
use Tollwerk\TwBase\Media\MediaConfiguration;
use Tollwerk\TwBase\Media\MediaRequest;
use Tollwerk\TwBase\Media\MediaResult;
use Tollwerk\TwBase\Media\MediaService;
use TYPO3\CMS\Core\Cache\CacheDataCollector;
use TYPO3\CMS\Core\Cache\CacheTag;
use TYPO3\CMS\Core\Html\Srcset\SrcsetAttribute;
use TYPO3\CMS\Core\Html\Srcset\SrcsetCandidate;
use TYPO3\CMS\Core\Html\Srcset\WidthSrcsetCandidate;
use TYPO3\CMS\Core\Imaging\ImageManipulation\Area;
use TYPO3\CMS\Core\Imaging\ImageManipulation\CropVariantCollection;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\FileInterface;
use TYPO3\CMS\Core\Resource\FileReference;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Domain\Model\FileReference as ExtbaseFileReference;
use TYPO3\CMS\Extbase\Service\ImageService;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractTagBasedViewHelper;

/**
 * Renders a responsive image in modern formats
 *
 * A picture element with a source for each modern format and the original as image, each in the widths of the
 * descriptors. The alternative text comes from the metadata of the file unless given; an empty one marks a decorative
 * image. SVG images are vector graphics and render as they are.
 *
 * With a result of lean-media for the image, its crop and widths, the picture offers its files instead: a source for
 * each format that is smaller than the optimized original, the most economical first, and the optimized original as
 * image; a vector graphic is the one optimized by SVGO. Without a result, TYPO3 processes the image as before and the
 * request goes into the queue of lean-media; the argument "formats" applies to TYPO3 alone.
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
     * Media types of the formats offered besides the original
     *
     * @var array<string, string>
     */
    private const array FORMATS = [
        'avif' => 'image/avif',
        'webp' => 'image/webp',
    ];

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
     * @param ImageService    $imageService Processes images
     * @param MediaService    $media        Results of lean-media
     * @param LoggerInterface $logger       Log
     */
    public function __construct(
        private readonly ImageService $imageService,
        private readonly MediaService $media,
        private readonly LoggerInterface $logger,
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
        $this->registerArgument('alt', 'string', 'Alternative text, if it differs from the metadata', false);
        $this->registerArgument('loading', 'string', 'Loading of the image', false, 'lazy');
    }

    /**
     * Render the picture
     *
     * @return string Picture, or an empty string if the file is not available, as with f:image
     *
     * @throws ViewHelperException If the image is missing or the descriptors are invalid
     * @throws RuntimeException If the storage of the file cannot be found
     */
    public function render(): string
    {
        $image = $this->image();
        if ($this->isUnavailable($image)) {
            return '';
        }

        $this->tag->addAttribute('alt', $this->text($this->arguments['alt'] ?? $image->getProperty('alternative')));
        $this->tag->addAttribute('loading', $this->string('loading'));
        $this->tag->addAttribute('decoding', 'async');

        $file = $image instanceof FileReference ? $image->getOriginalFile() : $image;
        if ($image->getExtension() === 'svg') {
            return $this->vector($file, $image);
        }

        return (($file instanceof File) ? $this->optimized($file, $image) : null) ?? $this->processed($image);
    }

    /**
     * The picture of a vector graphic, optimized by lean-media if its result is there
     *
     * @param FileInterface $file  File of the graphic
     * @param FileInterface $image Graphic, possibly a reference
     *
     * @return string
     */
    private function vector(FileInterface $file, FileInterface $image): string
    {
        $result = ($file instanceof File) ? $this->result($file, $this->media->defaultRequest(...)) : null;
        $vector = $result?->vector();
        $src = ($vector !== null) ? $result->url($vector) : $this->imageService->getImageUri($image);
        $this->tag->addAttribute('src', $src);

        return '<picture>' . $this->tag->render() . '</picture>';
    }

    /**
     * The picture from the image processing of TYPO3
     *
     * @param FileInterface $image Image
     *
     * @return string Picture, or an empty string if the image has no public address
     *
     * @throws ViewHelperException If the image cannot be processed or the descriptors are invalid
     */
    private function processed(FileInterface $image): string
    {
        $crop = $this->cropArea($image);
        // Even if TYPO3 scales images up, no candidate is wider than the image or its area
        $maxWidth = (int) round($crop?->getWidth() ?? (float) $this->text($image->getProperty('width')));
        $sizes = $this->string('sizes');
        $sources = '';
        foreach (GeneralUtility::trimExplode(',', $this->string('formats'), true) as $format) {
            $type = self::FORMATS[strtolower($format)] ?? null;
            if (($type === null) || !GeneralUtility::inList($this->imageExtensions(), strtolower($format))) {
                continue;
            }

            $srcset = $this->srcset($image, $crop, $maxWidth, strtolower($format));
            if (!($srcset instanceof SrcsetAttribute)) {
                continue;
            }

            $sources .= \sprintf(
                '<source type="%s" srcset="%s" sizes="%s">',
                $type,
                htmlspecialchars($srcset->generateSrcset()),
                htmlspecialchars($sizes),
            );
        }

        $srcset = $this->srcset($image, $crop, $maxWidth, null) ?? throw new ViewHelperException(
            'The image cannot be processed',
            1795868381,
        );
        $widths = array_map(
            static fn(SrcsetCandidate $candidate): int => $candidate->getCalculatedWidth(),
            $srcset->getCandidates(),
        );
        $fallback = $this->imageService->applyProcessingInstructions($image, [
            ...(($widths === []) ? [] : ['width' => max($widths)]),
            ...(($maxWidth > 0) ? ['maxWidth' => $maxWidth] : []),
            'crop' => $crop,
        ]);
        $src = $this->imageService->getImageUri($fallback);
        if ($src === '') {
            // No public address, such as for a file in a storage that is not public
            return '';
        }

        $this->tag->addAttribute('src', $src);
        $this->tag->addAttribute('srcset', $srcset->generateSrcset());
        $this->tag->addAttribute('sizes', $sizes);
        $this->tag->addAttribute('width', $this->text($fallback->getProperty('width')));
        $this->tag->addAttribute('height', $this->text($fallback->getProperty('height')));

        return '<picture>' . $sources . $this->tag->render() . '</picture>';
    }

    /**
     * The picture from the result of lean-media
     *
     * @param File          $file  File of the image
     * @param FileInterface $image Image, possibly a reference with crop variants
     *
     * @return string|null Picture, or NULL if there is no result yet
     *
     * @throws ViewHelperException If the descriptors are invalid
     */
    private function optimized(File $file, FileInterface $image): ?string
    {
        $widths = [];
        foreach ($this->descriptors()->getCandidates() as $candidate) {
            if (!$candidate instanceof WidthSrcsetCandidate) {
                // lean-media prepares widths, not pixel densities
                return null;
            }

            $widths[] = $candidate->getCalculatedWidth();
        }

        $area = $this->area($image);
        try {
            $request = ($widths === []) ? null : $this->media->request(
                $this->string('cropVariant'),
                $area->isEmpty() ? null : [
                    'x' => $area->getOffsetLeft(),
                    'y' => $area->getOffsetTop(),
                    'width' => $area->getWidth(),
                    'height' => $area->getHeight(),
                ],
                $widths,
            );
        } catch (UnexpectedValueException) {
            // A descriptor of 0w: TYPO3 handles it
            return null;
        }

        if (!$request instanceof MediaRequest) {
            return null;
        }

        $result = $this->result($file, static fn(): MediaRequest => $request);
        $renditions = $result?->renditions($request->crop['name'], max($widths)) ?? [];
        $largest = end($renditions);
        if (!$result instanceof MediaResult || ($largest === false)) {
            return null;
        }

        $sizes = htmlspecialchars($this->string('sizes'));
        $sources = '';
        foreach (MediaResult::sources($renditions) as $type => $files) {
            $srcset = htmlspecialchars($this->candidates($result, $files));
            $sources .= \sprintf('<source type="%s" srcset="%s" sizes="%s">', $type, $srcset, $sizes);
        }

        $fallbacks = [];
        foreach ($renditions as $rendition) {
            $fallbacks[$rendition['width']] = $rendition['fallback']['file'];
        }

        $this->tag->addAttribute('src', $result->url($largest['fallback']['file']));
        $this->tag->addAttribute('srcset', $this->candidates($result, $fallbacks));
        $this->tag->addAttribute('sizes', $this->string('sizes'));
        $this->tag->addAttribute('width', (string) $largest['width']);
        $this->tag->addAttribute('height', (string) $largest['height']);

        return '<picture>' . $sources . $this->tag->render() . '</picture>';
    }

    /**
     * Candidates of a srcset attribute from files of a result
     *
     * @param MediaResult            $result Result
     * @param array<integer, string> $files  Names of files by width
     *
     * @return string
     */
    private function candidates(MediaResult $result, array $files): string
    {
        $candidates = [];
        foreach ($files as $width => $name) {
            $candidates[] = $result->url($name) . ' ' . $width . 'w';
        }

        return implode(', ', $candidates);
    }

    /**
     * The result of lean-media for a file and a request
     *
     * A failure of the database or the queue costs the page only the optimized files, so it goes into the log.
     *
     * @param File                    $file    File
     * @param Closure(): MediaRequest $request Builds the request
     *
     * @return MediaResult|null Result, or NULL if there is none yet
     */
    private function result(File $file, Closure $request): ?MediaResult
    {
        // The page renders again when the result is there or the file changes
        $this->cacheCollector()?->addCacheTags(new CacheTag(MediaService::TAG . $file->getUid()));
        try {
            return $this->media->result($file, $request());
        } catch (Throwable $exception) {
            $this->logger->error('lean-media: no result for {file}: {error}', [
                'file' => $file->getIdentifier(),
                'error' => $exception->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * Collector of the cache tags of the page, if there is a page
     *
     * @return CacheDataCollector|null Collector, or NULL outside a page
     */
    private function cacheCollector(): ?CacheDataCollector
    {
        $context = $this->renderingContext;
        $request = ($context?->hasAttribute(ServerRequestInterface::class) === true)
            ? $context->getAttribute(ServerRequestInterface::class)
            : null;
        $collector = $request?->getAttribute('frontend.cache.collector');

        return ($collector instanceof CacheDataCollector) ? $collector : null;
    }

    /**
     * The width descriptors
     *
     * @return SrcsetAttribute
     *
     * @throws ViewHelperException If the descriptors are invalid
     */
    private function descriptors(): SrcsetAttribute
    {
        try {
            $descriptors = GeneralUtility::trimExplode(',', $this->string('srcset'), true);

            return SrcsetAttribute::createFromDescriptors($descriptors);
        } catch (Exception $exception) {
            throw new ViewHelperException(
                'The descriptors are invalid: ' . $exception->getMessage(),
                1795547102,
                $exception,
            );
        }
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
     * @param FileInterface $image Image
     *
     * @return boolean
     *
     * @throws RuntimeException If the storage of the file cannot be found
     */
    private function isUnavailable(FileInterface $image): bool
    {
        $file = $image instanceof FileReference ? $image->getOriginalFile() : $image;

        return $file instanceof File && ($file->isMissing() || $file->isDeleted() || !$file->getStorage()->isOnline());
    }

    /**
     * Area of the image to show
     *
     * @param FileInterface $image Image
     *
     * @return Area|null Area, or NULL for the whole image
     */
    private function cropArea(FileInterface $image): ?Area
    {
        $area = $this->area($image);

        return $area->isEmpty() ? null : $area->makeAbsoluteBasedOnFile($image);
    }

    /**
     * Area of the crop variant relative to the image, empty for the whole image
     *
     * @param FileInterface $image Image
     *
     * @return Area
     */
    private function area(FileInterface $image): Area
    {
        $crop = $image->hasProperty('crop') ? $image->getProperty('crop') : '';

        return CropVariantCollection::create(\is_string($crop) ? $crop : '')->getCropArea($this->string('cropVariant'));
    }

    /**
     * Sources of the image in one format
     *
     * @param FileInterface $image    Image
     * @param Area|null     $crop     Area of the image to show
     * @param integer       $maxWidth Width of the image or its area, 0 if unknown
     * @param string|null   $format   File extension of the format, or NULL for the original
     *
     * @return SrcsetAttribute|null Sources, or NULL if TYPO3 cannot write the format, so that it falls back to the
     *                              original or to another format
     *
     * @throws ViewHelperException If the descriptors are invalid
     */
    private function srcset(FileInterface $image, ?Area $crop, int $maxWidth, ?string $format): ?SrcsetAttribute
    {
        $srcset = $this->descriptors();
        foreach ($srcset->getCandidates() as $candidate) {
            $processed = $this->imageService->applyProcessingInstructions($image, [
                'width' => $candidate->getCalculatedWidth(),
                ...(($maxWidth > 0) ? ['maxWidth' => $maxWidth] : []),
                'crop' => $crop,
                ...(($format === null) ? [] : ['fileExtension' => $format]),
            ]);
            $written = $processed->getExtension() === $format && !$processed->usesOriginalFile();
            if ($format !== null && !$written) {
                return null;
            }

            $width = $processed->getProperty('width');
            // A candidate wider than the image or its area is as wide as it
            $narrower = \is_int($width) && ($width !== $candidate->getCalculatedWidth());
            if ($narrower && $candidate instanceof WidthSrcsetCandidate) {
                $candidate->setWidth($width);
            }

            $candidate->setUri($this->imageService->getImageUri($processed));
        }

        return $srcset;
    }

    /**
     * File extensions TYPO3 processes as images
     *
     * @return string Comma-separated list
     */
    private function imageExtensions(): string
    {
        $configuration = $GLOBALS['TYPO3_CONF_VARS'] ?? null;
        $graphics = \is_array($configuration) ? ($configuration['GFX'] ?? null) : null;

        return \is_array($graphics) ? $this->text($graphics['imagefile_ext'] ?? '') : '';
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
