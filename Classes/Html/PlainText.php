<?php

/**
 * Text of a markup
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */

declare(strict_types=1);

namespace Tollwerk\TwBase\Html;

use TYPO3\CMS\Core\Attribute\AsAllowedCallable;

/**
 * Text of a markup
 *
 * For places that hold no markup, such as titles, descriptions, names for machines and mails. A "<" without a tag
 * stays, as in "<3"; strip_tags() would cut the text there. The result is plain text: whoever writes it into markup
 * escapes it.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */
final class PlainText
{
    /**
     * Text in one line, also for a "postUserFunc" of TypoScript
     *
     * @param string $markup Markup
     *
     * @return string
     */
    #[AsAllowedCallable]
    public static function of(string $markup): string
    {
        $text = self::spaced($markup);

        return trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
    }

    /**
     * Text with its spaces and lines, such as code
     *
     * @param string $markup Markup
     *
     * @return string
     */
    public static function spaced(string $markup): string
    {
        $text = preg_replace('~</?[a-z][^>]*>|<!--.*?-->~is', '', $markup) ?? $markup;

        return html_entity_decode($text, ENT_QUOTES | ENT_HTML5);
    }
}
