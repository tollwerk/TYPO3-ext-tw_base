<?php

/**
 * The files of one breakpoint of a picture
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

/**
 * The files of one breakpoint of a picture
 *
 * The sources in further formats, the most economical first, and the fallback that every browser shows: as the
 * image of the picture or, for a breakpoint with a media query, as its last source.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */
final readonly class PictureSources
{
    /**
     * Constructor
     *
     * @param array<string, string> $sources Candidates of a srcset attribute by media type
     * @param string                $src     Address of the largest fallback
     * @param string                $srcset  Candidates of the fallback
     * @param integer               $width   Width of the largest fallback
     * @param integer               $height  Height of the largest fallback
     * @param string|null           $preview Preview as SVG markup, ready for the page, or NULL without one
     */
    public function __construct(
        public array $sources,
        public string $src,
        public string $srcset,
        public int $width,
        public int $height,
        public ?string $preview = null,
    ) {}

    /**
     * Files of a picture no one sees, as the crawler renders it to request its media
     *
     * @return self
     */
    public static function unseen(): self
    {
        return new self([], 'data:,', '', 0, 0);
    }
}
