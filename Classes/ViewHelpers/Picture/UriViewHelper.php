<?php

/**
 * Returns the address of an image in one width
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */

declare(strict_types=1);

namespace Tollwerk\TwBase\ViewHelpers\Picture;

use Override;
use RuntimeException;
use Tollwerk\TwBase\Exception\ViewHelperException;
use Tollwerk\TwBase\Media\MediaService;
use Tollwerk\TwBase\Media\Page\PageCollection;
use Tollwerk\TwBase\Picture\Breakpoint;
use Tollwerk\TwBase\Picture\OptimizedPicture;
use Tollwerk\TwBase\Picture\PictureSources;
use Tollwerk\TwBase\Picture\ProcessedPicture;
use Tollwerk\TwBase\ViewHelpers\TypedArguments;
use TYPO3\CMS\Core\Cache\CacheDataCollector;
use TYPO3\CMS\Core\Cache\CacheTag;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\FileInterface;
use TYPO3\CMS\Core\Resource\FileReference;
use TYPO3\CMS\Extbase\Domain\Model\FileReference as ExtbaseFileReference;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;

/**
 * Returns the address of an image in one width
 *
 * For an attribute that takes a single image, such as the still image of a video: {base:picture.uri(image: poster,
 * width: 1920, height: 1080)}. The address names the fallback of lean-media in at most this width once its result is
 * there, and the image processed by TYPO3 until then; no image is wider than its original. A height narrows the image
 * around its middle to the ratio of width and height. As with base:picture, the page renders again when the result
 * arrives.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */
final class UriViewHelper extends AbstractViewHelper
{
    use TypedArguments;

    /**
     * Constructor
     *
     * @param ProcessedPicture $processed Images processed by TYPO3
     * @param OptimizedPicture $optimized Images optimized by lean-media
     */
    public function __construct(
        private readonly ProcessedPicture $processed,
        private readonly OptimizedPicture $optimized,
    ) {}

    /**
     * Register the arguments
     *
     * @return void
     */
    #[Override]
    public function initializeArguments(): void
    {
        $this->registerArgument('image', FileInterface::class . '|' . ExtbaseFileReference::class, 'Image', true);
        $this->registerArgument('width', 'int', 'Largest width in pixels', true);
        $this->registerArgument('height', 'int', 'Height for the width, the image narrows to their ratio', false, 0);
        $this->registerArgument('cropVariant', 'string', 'Crop variant', false, 'default');
    }

    /**
     * Return the address
     *
     * @return string Address, or an empty string if the image has none
     *
     * @throws RuntimeException    If the storage of the file cannot be found
     * @throws ViewHelperException If the width is not positive or the image cannot be processed
     */
    #[Override]
    public function render(): string
    {
        $image = $this->arguments['image'] ?? null;
        if ($image instanceof ExtbaseFileReference) {
            $image = $image->getOriginalResource();
        }

        $width = $this->intArgument('width') ?? 0;
        if (!$image instanceof FileInterface || ($width < 1)) {
            throw new ViewHelperException('The address needs an image and a positive width', 1797990001);
        }

        $file = $image instanceof FileReference ? $image->getOriginalFile() : $image;
        if ($file instanceof File && ($file->isMissing() || $file->isDeleted() || !$file->getStorage()->isOnline())) {
            return '';
        }

        if ($file instanceof File) {
            $collector = $this->request()?->getAttribute('frontend.cache.collector');
            if ($collector instanceof CacheDataCollector) {
                $collector->addCacheTags(new CacheTag(MediaService::TAG . $file->getUid()));
            }
        }

        $crop = $this->stringArgument('cropVariant') ?? 'default';
        $height = $this->intArgument('height') ?? 0;
        $ratio = ($height > 0) ? $width / $height : null;
        $breakpoint = new Breakpoint(null, $crop, $width . 'w', $width . 'px', $ratio);
        // An attribute with a single image shows no preview
        $sources = (($file instanceof File) ? $this->optimized->sources($file, $image, $breakpoint, false) : null)
            ?? ((PageCollection::of($this->request()) instanceof PageCollection)
                ? PictureSources::unseen()
                : $this->processed->sources($image, $breakpoint, ''));

        return $sources->src ?? '';
    }
}
