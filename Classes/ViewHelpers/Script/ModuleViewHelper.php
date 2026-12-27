<?php

/**
 * ViewHelper to load an ES module
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */

declare(strict_types=1);

namespace Tollwerk\TwBase\ViewHelpers\Script;

use Tollwerk\TwBase\Component\Bundles;
use Tollwerk\TwBase\Exception\UnexpectedValueException;
use Tollwerk\TwBase\ViewHelpers\TypedArguments;
use TYPO3\CMS\Core\SystemResource\Exception\SystemResourceException;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;

/**
 * ViewHelper to load an ES module that a template needs beside those of its components
 *
 * Unlike f:asset.module, it loads the bundle of the module if the website has one.
 *
 * @example <base:script.module name="@tollwerk/tw-events/Components/Event/Teaser/Teaser.js" />
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */
final class ModuleViewHelper extends AbstractViewHelper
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
        $this->registerArgument('name', 'string', 'Specifier of the module in the import map', true);
    }

    /**
     * Load the module
     *
     * @return string Nothing
     *
     * @throws SystemResourceException If the path of a file is invalid; whether the file exists is not checked
     * @throws UnexpectedValueException If the list of bundles is invalid
     */
    public function render(): string
    {
        $this->bundles->loadModule($this->stringArgument('name') ?? '', $this->request());

        return '';
    }
}
