<?php

/**
 * Returns the name of a language
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */

declare(strict_types=1);

namespace Tollwerk\TwBase\ViewHelpers;

use Tollwerk\TwBase\Localization\LanguageItems;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;

/**
 * Returns the name of a language, as in the choice of the backend
 *
 * Such as {base:language(code: 'de')} for "Deutsch (German)".
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */
final class LanguageViewHelper extends AbstractViewHelper
{
    use TypedArguments;

    /**
     * Register the arguments
     *
     * @return void
     */
    public function initializeArguments(): void
    {
        $this->registerArgument('code', 'string', 'Code of the language, such as "de"', true);
    }

    /**
     * Return the name
     *
     * @return string
     */
    public function render(): string
    {
        return LanguageItems::name($this->stringArgument('code') ?? '');
    }
}
