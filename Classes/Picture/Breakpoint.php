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
use TYPO3\CMS\Core\Imaging\ImageManipulation\Ratio;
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
     * @param float|null  $ratio       Ratio of width to height the area narrows to, or NULL for that of the crop
     */
    public function __construct(
        public ?string $media,
        public string $cropVariant,
        public string $srcset,
        public string $sizes,
        public ?float $ratio = null,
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
     * With a ratio, the area keeps its middle and loses width or height, unless that is less than a pixel.
     *
     * @param FileInterface $image Image, possibly a reference with crop variants
     *
     * @return Area
     */
    public function area(FileInterface $image): Area
    {
        $crop = $image->hasProperty('crop') ? $image->getProperty('crop') : '';
        $area = CropVariantCollection::create(\is_string($crop) ? $crop : '')->getCropArea($this->cropVariant);
        $width = $image->getProperty('width');
        $height = $image->getProperty('height');
        if (($this->ratio === null) || ($this->ratio <= 0) || !\is_numeric($width) || !\is_numeric($height)
            || ($width <= 0) || ($height <= 0)) {
            return $area;
        }

        // Relative to the image, the ratio of the area is that in pixels times the ratio of the image's height to width
        $narrowed = $area->applyRatioRestriction(new Ratio('area', 'area', $this->ratio * $height / $width));
        $lost = max(
            ($area->getWidth() - $narrowed->getWidth()) * $width,
            ($area->getHeight() - $narrowed->getHeight()) * $height,
        );

        return ($lost < 1) ? $area : $narrowed;
    }
}
