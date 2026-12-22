<?php

/**
 * One breakpoint of a picture: a media query with its crop, widths and sizes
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

use Exception;
use Tollwerk\TwBase\Exception\ViewHelperException;
use TYPO3\CMS\Core\Html\Srcset\SrcsetAttribute;
use TYPO3\CMS\Core\Imaging\ImageManipulation\Area;
use TYPO3\CMS\Core\Imaging\ImageManipulation\CropVariantCollection;
use TYPO3\CMS\Core\Resource\FileInterface;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * One breakpoint of a picture: a media query with its crop, widths and sizes
 *
 * The image of a picture is the breakpoint without a media query; every other breakpoint becomes sources that apply
 * to its media query, in the order given.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */
final readonly class Breakpoint
{
    /**
     * Constructor
     *
     * @param string|null $media       Media query, or NULL for the image
     * @param string      $cropVariant Crop variant
     * @param string      $srcset      Width descriptors, such as "320w, 640w"
     * @param string      $sizes       Sizes the image is shown at
     */
    public function __construct(
        public ?string $media,
        public string $cropVariant,
        public string $srcset,
        public string $sizes,
    ) {}

    /**
     * The width descriptors, new for every call, since TYPO3 fills in their addresses
     *
     * @return SrcsetAttribute
     *
     * @throws ViewHelperException If the descriptors are invalid
     */
    public function descriptors(): SrcsetAttribute
    {
        try {
            return SrcsetAttribute::createFromDescriptors(GeneralUtility::trimExplode(',', $this->srcset, true));
        } catch (Exception $exception) {
            throw new ViewHelperException(
                'The descriptors are invalid: ' . $exception->getMessage(),
                1795547102,
                $exception,
            );
        }
    }

    /**
     * Area of the crop variant relative to the image, empty for the whole image
     *
     * @param FileInterface $image Image, possibly a reference with crop variants
     *
     * @return Area
     */
    public function area(FileInterface $image): Area
    {
        $crop = $image->hasProperty('crop') ? $image->getProperty('crop') : '';

        return CropVariantCollection::create(\is_string($crop) ? $crop : '')->getCropArea($this->cropVariant);
    }
}
