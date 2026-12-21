<?php

/**
 * ViewHelper for an SVG icon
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

use DOMException;
use Override;
use Tollwerk\TwBase\Icon\Icon;
use Tollwerk\TwBase\Icon\IconLibrary;
use Tollwerk\TwBase\Icon\IconSprite;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractTagBasedViewHelper;

/**
 * ViewHelper for an SVG icon, in the size of its viewBox and in the colour CSS gives it
 *
 * The markup refers to the icon; IconSprite puts the drawing into the page.
 *
 * Assistive technology ignores the icon, so the text next to it carries the meaning. An unknown icon leaves
 * a comment.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */
final class IconViewHelper extends AbstractTagBasedViewHelper
{
    use TypedArguments;

    /**
     * Name of the tag
     *
     * @var string
     */
    #[Override]
    protected $tagName = 'svg';

    /**
     * Constructor
     *
     * @param IconLibrary $iconLibrary Icons
     */
    public function __construct(private readonly IconLibrary $iconLibrary)
    {
        parent::__construct();
    }

    /**
     * Register the arguments
     *
     * @return void
     */
    public function initializeArguments(): void
    {
        parent::initializeArguments();
        $this->registerArgument('icon', 'string', 'Name of the icon, such as "Plus"', true);
        $this->registerArgument('type', 'string', 'Type: inline, outline or opaque', false, 'inline');
        $this->registerArgument('theme', 'string', 'Theme', false, 'default');
    }

    /**
     * Render the icon
     *
     * @return string
     *
     * @throws DOMException If the icon cannot be written as markup
     */
    public function render(): string
    {
        $name = $this->stringArgument('icon') ?? '';
        $icon = $this->iconLibrary->icon($name);
        if (!$icon instanceof Icon) {
            return '<!-- Unknown SVG icon "' . htmlspecialchars($name) . '" -->';
        }

        $type = $this->stringArgument('type') ?? '';
        $theme = $this->stringArgument('theme') ?? '';
        $class = $this->tag->getAttribute('class');
        $this->tag->addAttributes([
            ...$icon->attributes,
            ...$this->tag->getAttributes(),
            'class' => trim(
                'Icon Icon--' . $type . ' Icon--theme-' . $theme . ' ' . (\is_string($class) ? $class : ''),
            ),
            'aria-hidden' => 'true',
            'focusable' => 'false',
        ]);
        $this->tag->setContent('<use xlink:href="#' . IconSprite::ID . $icon->name . '"/>');

        return $this->tag->render();
    }
}
