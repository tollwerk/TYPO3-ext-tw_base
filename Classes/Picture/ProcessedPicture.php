<?php

/**
 * The files of a breakpoint from the image processing of TYPO3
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

use Tollwerk\TwBase\Exception\ViewHelperException;
use TYPO3\CMS\Core\Html\Srcset\SrcsetAttribute;
use TYPO3\CMS\Core\Html\Srcset\SrcsetCandidate;
use TYPO3\CMS\Core\Html\Srcset\WidthSrcsetCandidate;
use TYPO3\CMS\Core\Imaging\ImageManipulation\Area;
use TYPO3\CMS\Core\Resource\FileInterface;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Service\ImageService;

/**
 * The files of a breakpoint from the image processing of TYPO3
 *
 * A source for each further format TYPO3 writes, in the order given, and the original format as fallback, each in
 * the widths of the descriptors. No candidate is wider than the image or its crop.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */
final readonly class ProcessedPicture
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
     * Constructor
     *
     * @param ImageService $imageService Processes images
     */
    public function __construct(private ImageService $imageService) {}

    /**
     * The files of a breakpoint
     *
     * @param FileInterface $image      Image, possibly a reference with crop variants
     * @param Breakpoint    $breakpoint Breakpoint
     * @param string        $formats    Further formats, comma-separated
     *
     * @return PictureSources|null Files, or NULL if the image has no public address
     *
     * @throws ViewHelperException If the image cannot be processed or the descriptors are invalid
     */
    public function sources(FileInterface $image, Breakpoint $breakpoint, string $formats): ?PictureSources
    {
        $area = $breakpoint->area($image);
        if ($area->isEmpty() && (strtolower($image->getExtension()) === 'gif')) {
            // TYPO3 keeps the first frame of an animation alone: a GIF without crop stays as it is, as in tw_base 4.x
            return $this->original($image);
        }

        $crop = $area->isEmpty() ? null : $area->makeAbsoluteBasedOnFile($image);
        // Even if TYPO3 scales images up, no candidate is wider than the image or its area
        $maxWidth = (int) round($crop?->getWidth() ?? (float) self::text($image->getProperty('width')));
        $sources = [];
        foreach (GeneralUtility::trimExplode(',', strtolower($formats), true) as $format) {
            $type = self::FORMATS[$format] ?? null;
            $srcset = (($type === null) || !GeneralUtility::inList(self::imageExtensions(), $format))
                ? null
                : $this->srcset($image, $breakpoint, $crop, $maxWidth, $format);
            if (!($srcset instanceof SrcsetAttribute)) {
                continue;
            }

            $sources[$type] = $srcset->generateSrcset();
        }

        $srcset = $this->srcset($image, $breakpoint, $crop, $maxWidth, null)
            ?? throw new ViewHelperException('The image cannot be processed', 1795868381);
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

        // No public address, such as for a file in a storage that is not public
        return ($src === '') ? null : new PictureSources(
            $sources,
            $src,
            $srcset->generateSrcset(),
            (int) self::text($fallback->getProperty('width')),
            (int) self::text($fallback->getProperty('height')),
        );
    }

    /**
     * The image itself, without further formats and widths
     *
     * @param FileInterface $image Image
     *
     * @return PictureSources|null Image, or NULL if it has no public address
     */
    private function original(FileInterface $image): ?PictureSources
    {
        $src = $this->imageService->getImageUri($image);

        return ($src === '') ? null : new PictureSources(
            [],
            $src,
            '',
            (int) self::text($image->getProperty('width')),
            (int) self::text($image->getProperty('height')),
        );
    }

    /**
     * Candidates of the image in one format
     *
     * @param FileInterface $image      Image
     * @param Breakpoint    $breakpoint Breakpoint
     * @param Area|null     $crop       Area of the image to show
     * @param integer       $maxWidth   Width of the image or its area, 0 if unknown
     * @param string|null   $format     File extension of the format, or NULL for the original
     *
     * @return SrcsetAttribute|null Candidates, or NULL if TYPO3 cannot write the format, so that it falls back to the
     *                              original or to another format
     *
     * @throws ViewHelperException If the descriptors are invalid
     */
    private function srcset(
        FileInterface $image,
        Breakpoint $breakpoint,
        ?Area $crop,
        int $maxWidth,
        ?string $format,
    ): ?SrcsetAttribute {
        $srcset = $breakpoint->descriptors();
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
    private static function imageExtensions(): string
    {
        $configuration = $GLOBALS['TYPO3_CONF_VARS'] ?? null;
        $graphics = \is_array($configuration) ? ($configuration['GFX'] ?? null) : null;

        return \is_array($graphics) ? self::text($graphics['imagefile_ext'] ?? '') : '';
    }

    /**
     * Value as text
     *
     * @param mixed $value Value
     *
     * @return string Text, or an empty string if the value is not scalar
     */
    private static function text(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }
}
