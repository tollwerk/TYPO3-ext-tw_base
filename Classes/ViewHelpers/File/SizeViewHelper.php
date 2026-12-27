<?php

/**
 * Width and height of a medium
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */

declare(strict_types=1);

namespace Tollwerk\TwBase\ViewHelpers\File;

use Override;
use TYPO3\CMS\Core\Resource\File;

/**
 * Returns the width and height of a medium, as lean-media measured them
 *
 * TYPO3 knows the size of an image, not that of a video: {base:file.size(file: video)} gives it as {width, height}
 * once lean-media has analyzed the file, and NULL until then.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */
final class SizeViewHelper extends AbstractMeasurementViewHelper
{
    /**
     * Return the measurement
     *
     * @return array{width: integer, height: integer}|null Size, or NULL if lean-media has not measured the file
     */
    #[Override]
    public function render(): ?array
    {
        $file = $this->file();

        return ($file instanceof File) ? $this->optimized->size($file) : null;
    }
}
