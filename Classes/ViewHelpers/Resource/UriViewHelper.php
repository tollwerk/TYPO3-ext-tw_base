<?php

/**
 * ViewHelper for the address of a file of a package
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */

declare(strict_types=1);

namespace Tollwerk\TwBase\ViewHelpers\Resource;

use Tollwerk\TwBase\Component\Bundles;
use Tollwerk\TwBase\Exception\UnexpectedValueException;
use Tollwerk\TwBase\ViewHelpers\TypedArguments;
use TYPO3\CMS\Core\SystemResource\Exception\SystemResourceException;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;

/**
 * ViewHelper for the address of a public file of a package
 *
 * Unlike f:uri.resource, it names the copy with a checksum in its name if the build of the website made one.
 *
 * @example <script src="{base:resource.uri(path: 'EXT:tw_events/Resources/Public/JavaScript/head.js')}"></script>
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */
final class UriViewHelper extends AbstractViewHelper
{
    use TypedArguments;

    /**
     * Constructor
     *
     * @param Bundles $bundles Bundles of the website
     */
    public function __construct(private readonly Bundles $bundles) {}

    /**
     * Register the arguments
     *
     * @return void
     */
    public function initializeArguments(): void
    {
        $this->registerArgument('path', 'string', 'Path of the file with "EXT:"', true);
    }

    /**
     * Return the address
     *
     * @return string
     *
     * @throws SystemResourceException If the path of a file is invalid; whether the file exists is not checked
     * @throws UnexpectedValueException If the list of bundles is invalid
     */
    public function render(): string
    {
        return $this->bundles->uri($this->stringArgument('path') ?? '', $this->request());
    }
}
