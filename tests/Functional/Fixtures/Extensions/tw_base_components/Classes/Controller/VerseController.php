<?php

/**
 * Text with whitespace for a plugin of Extbase
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBaseComponents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */

declare(strict_types=1);

namespace Tollwerk\TwBaseComponents\Controller;

use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Extbase\Mvc\Controller\ActionController;

/**
 * Text with whitespace for a plugin of Extbase
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBaseComponents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */
final class VerseController extends ActionController
{
    /**
     * Render the text
     *
     * @return ResponseInterface
     */
    public function showAction(): ResponseInterface
    {
        return $this->htmlResponse("<p>Nine\n\n  ten</p>");
    }
}
