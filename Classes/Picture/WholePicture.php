<?php

/**
 * The address of a whole image without its metadata, for machines
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */

declare(strict_types=1);

namespace Tollwerk\TwBase\Picture;

use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;
use Tollwerk\TwBase\Link\PublicUrl;
use Tollwerk\TwBase\Media\MediaConfiguration;
use Tollwerk\TwBase\Media\MediaService;
use Tollwerk\TwBase\Media\Page\PageCollection;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\FileInterface;
use TYPO3\CMS\Core\Resource\FileReference;
use TYPO3\CMS\Extbase\Service\ImageService;

/**
 * The address of a whole image without its metadata, for machines
 *
 * Structured data and the like send machines to an image. The original may hold metadata nobody means to publish, such
 * as the place of a photo, so they get the widest file that lean-media has prepared for every image anyway, and until
 * its result is there the image processed by TYPO3, which leaves out metadata too. Only a GIF may keep XMP. The
 * original is never named: if TYPO3 has nothing to do for it, as for a small image, it writes a WebP, and without that
 * there is no address.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */
final readonly class WholePicture
{
    /**
     * Constructor
     *
     * @param OptimizedPicture   $optimized     Files from lean-media
     * @param ImageService       $imageService  Processes images
     * @param MediaConfiguration $configuration Settings, with the widths of every file
     */
    public function __construct(
        private OptimizedPicture $optimized,
        private ImageService $imageService,
        private MediaConfiguration $configuration,
    ) {}

    /**
     * Absolute address of the whole image without its metadata
     *
     * @param FileInterface          $image   Image; the crop of a reference does not count
     * @param ServerRequestInterface $request Request of the page, which renders again when a result arrives
     *
     * @return string Address, or an empty string if there is no file but the original
     *
     * @throws RuntimeException If the storage of the file cannot be found
     */
    public function uri(FileInterface $image, ServerRequestInterface $request): string
    {
        $file = $image instanceof FileReference ? $image->getOriginalFile() : $image;
        if (!$file instanceof File || $this->optimized->isUnavailable($file)) {
            return '';
        }

        MediaService::tag($file, $request);
        $width = max([0, ...$this->configuration->widths]);
        $uri = $this->optimized->whole($file, $width)
            // A graphic has no widths, but a copy optimized by SVGO
            ?? $this->optimized->vector($file)
            ?? (PageCollection::of($request) instanceof PageCollection ? '' : $this->processed($file, $width));

        return PublicUrl::of($uri, $request);
    }

    /**
     * Address of the image processed by TYPO3
     *
     * @param File    $file  Image
     * @param integer $width Largest width
     *
     * @return string Address, or an empty string if TYPO3 would deliver the original
     */
    private function processed(File $file, int $width): string
    {
        foreach ([[], ['fileExtension' => 'webp']] as $format) {
            $processed = $this->imageService->applyProcessingInstructions($file, ['maxWidth' => $width, ...$format]);
            if (!$processed->usesOriginalFile()) {
                return $this->imageService->getImageUri($processed);
            }
        }

        return '';
    }
}
