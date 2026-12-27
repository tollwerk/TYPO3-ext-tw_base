<?php

/**
 * Duration of a video or audio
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
 * Returns the duration of a video or audio in seconds, as lean-media measured it
 *
 * A player shows it before the browser has loaded anything of the medium: {base:file.duration(file: video)} gives it
 * once lean-media has analyzed the file, and NULL until then.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */
final class DurationViewHelper extends AbstractMeasurementViewHelper
{
    /**
     * Return the measurement
     *
     * @return float|null Seconds, or NULL if lean-media has not measured the file
     */
    #[Override]
    public function render(): ?float
    {
        $file = $this->file();

        return ($file instanceof File) ? $this->optimized->duration($file) : null;
    }
}
