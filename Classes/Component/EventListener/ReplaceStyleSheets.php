<?php

/**
 * Put the stylesheet for the whole website into the head of a page
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */

declare(strict_types=1);

namespace Tollwerk\TwBase\Component\EventListener;

use Psr\Http\Message\ServerRequestInterface;
use Tollwerk\TwBase\Component\Bundles;
use Tollwerk\TwBase\Exception\UnexpectedValueException;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Page\Event\BeforeStylesheetsRenderingEvent;
use TYPO3\CMS\Core\SystemResource\Exception\SystemResourceException;

/**
 * Put the stylesheet for the whole website into the head of a page, in place of the single ones that it has
 *
 * It works on what the page has collected, so it also reaches the stylesheets that a template or a ViewHelper names.
 * The event knows no request; the core sets the current one as a global variable.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */
final readonly class ReplaceStyleSheets
{
    /**
     * Constructor
     *
     * @param Bundles $bundles Bundles of the website
     */
    public function __construct(private Bundles $bundles) {}

    /**
     * Replace the stylesheets before the first of them stands in the page; TYPO3 dispatches the event for each group
     *
     * @return void
     *
     * @throws SystemResourceException If the path of a file is invalid; whether the file exists is not checked
     * @throws UnexpectedValueException If the list of bundles is invalid
     */
    #[AsEventListener('tollwerk/tw-base/replace-stylesheets', BeforeStylesheetsRenderingEvent::class)]
    public function __invoke(): void
    {
        $request = $GLOBALS['TYPO3_REQUEST'] ?? null;
        $this->bundles->replaceStyleSheets($request instanceof ServerRequestInterface ? $request : null);
    }
}
