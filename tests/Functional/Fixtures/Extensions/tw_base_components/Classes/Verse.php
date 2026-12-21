<?php

/**
 * Text with whitespace for a plugin of the type USER_INT
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBaseComponents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */

declare(strict_types=1);

namespace Tollwerk\TwBaseComponents;

use TYPO3\CMS\Core\Attribute\AsAllowedCallable;

/**
 * Text with whitespace for a plugin of the type USER_INT
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBaseComponents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */
final readonly class Verse
{
    /**
     * Render the text
     *
     * @return string HTML
     */
    #[AsAllowedCallable]
    public function render(): string
    {
        return "<p>Seven\n\n  eight</p>";
    }
}
