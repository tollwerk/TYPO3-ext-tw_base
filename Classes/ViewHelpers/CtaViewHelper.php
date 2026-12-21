<?php

/**
 * ViewHelper for a call to action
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

use Override;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractTagBasedViewHelper;

/**
 * ViewHelper for a call to action, as a link or a button
 *
 * All other arguments become attributes, such as "href", "type", "name" or "formnovalidate".
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */
final class CtaViewHelper extends AbstractTagBasedViewHelper
{
    use TypedArguments;

    /**
     * Name of the tag, unless the type asks for a button
     *
     * @var string
     */
    #[Override]
    protected $tagName = 'a';

    /**
     * The content may contain markup, such as an icon; templates escape plain text
     *
     * @var boolean
     */
    #[Override]
    protected $escapeOutput = false;

    /**
     * Register the arguments
     *
     * @return void
     */
    public function initializeArguments(): void
    {
        parent::initializeArguments();
        $this->registerArgument('cta-type', 'string', 'Type: link or button', false, 'link');
        $this->registerArgument('cta-style', 'string', 'Style: default or outline', false, 'default');
        $this->registerArgument('cta-theme', 'string', 'Colour theme', false, 'default');
        $this->registerArgument('cta-invert', 'bool', 'Whether to invert the colours', false, false);
        $this->registerArgument('target', 'string', 'Target of a link', false);
        $this->registerArgument('disabled', 'bool', 'Whether a button is disabled', false, false);
    }

    /**
     * Render the call to action
     *
     * @return string
     */
    public function render(): string
    {
        if ('button' === $this->stringArgument('cta-type')) {
            $this->tag->setTagName('button');
            if ($this->boolArgument('disabled')) {
                $this->tag->addAttribute('disabled', 'disabled');
            }
        } elseif ('' !== ($this->stringArgument('target') ?? '')) {
            $this->tag->addAttribute('target', $this->stringArgument('target'));
        }

        $style = $this->stringArgument('cta-style') ?? '';
        $theme = $this->stringArgument('cta-theme') ?? '';
        $class = $this->tag->getAttribute('class');
        $this->tag->addAttribute('class', implode(' ', array_filter([
            'CallToAction',
            'CallToAction--' . ('' === $style ? 'default' : $style),
            $this->boolArgument('cta-invert') ? 'CallToAction--inverted' : '',
            'CallToAction--theme-' . ('' === $theme ? 'default' : $theme),
            \is_string($class) ? trim($class) : '',
        ], static fn(string $name): bool => '' !== $name)));
        $this->tag->setContent('<span class="CallToAction__content">' . $this->renderedChildren() . '</span>');

        return $this->tag->render();
    }
}
