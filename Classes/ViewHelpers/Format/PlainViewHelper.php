<?php

/**
 * Returns the text of a markup in one line
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */

declare(strict_types=1);

namespace Tollwerk\TwBase\ViewHelpers\Format;

use Override;
use Tollwerk\TwBase\Html\PlainText;
use Tollwerk\TwBase\ViewHelpers\TypedArguments;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;

/**
 * Returns the text of a markup in one line, or with its lines
 *
 * Fluid escapes the result like any other value; in a template that is no HTML, "f:format.htmlspecialchars" follows.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */
final class PlainViewHelper extends AbstractViewHelper
{
    use TypedArguments;

    /**
     * The markup comes as it is
     *
     * @var boolean|null
     */
    #[Override]
    protected $escapeChildren = false;

    /**
     * Register the arguments
     *
     * @return void
     */
    #[Override]
    public function initializeArguments(): void
    {
        $this->registerArgument('lines', 'bool', 'Keep the lines and spaces, such as those of a transcript');
    }

    /**
     * Text of the content
     *
     * @return string
     */
    #[Override]
    public function render(): string
    {
        $markup = $this->renderedChildren();

        return $this->boolArgument('lines') ? trim(PlainText::spaced($markup)) : PlainText::of($markup);
    }
}
