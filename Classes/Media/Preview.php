<?php

/**
 * The preview of an image as SVG markup for the page
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */

declare(strict_types=1);

namespace Tollwerk\TwBase\Media;

use Dom\Element;
use Dom\XMLDocument;
use Throwable;

/**
 * The preview of an image as SVG markup for the page
 *
 * The preview of lean-media consists of a few shapes. It goes into the page as it is, so the markup is built anew
 * from the shapes and their plain values alone: no identifier, no filter, no link, no script and no style. The blur
 * comes from the stylesheet, so several previews on a page share no identifier. The preview is hidden from assistive
 * technology and fills the box of the image.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */
final class Preview
{
    /**
     * Largest preview taken, in bytes; lean-media writes about 1.5 kB
     *
     * @var integer
     */
    public const int MAX_BYTES = 16384;

    /**
     * Class of the preview in the page
     *
     * @var string
     */
    private const string CLASS_NAME = 'Picture__preview';

    /**
     * Elements kept with their attributes
     *
     * @var array<string, list<string>>
     */
    private const array ELEMENTS = [
        'svg' => ['viewBox'],
        'g' => ['fill', 'fill-opacity', 'opacity', 'transform'],
        'path' => ['d', 'fill', 'fill-opacity', 'opacity', 'transform'],
        'rect' => ['x', 'y', 'width', 'height', 'fill', 'fill-opacity', 'opacity', 'transform'],
        'circle' => ['cx', 'cy', 'r', 'fill', 'fill-opacity', 'opacity', 'transform'],
        'ellipse' => ['cx', 'cy', 'rx', 'ry', 'fill', 'fill-opacity', 'opacity', 'transform'],
        'polygon' => ['points', 'fill', 'fill-opacity', 'opacity', 'transform'],
    ];

    /**
     * Namespace of SVG
     *
     * @var string
     */
    private const string NAMESPACE = 'http://www.w3.org/2000/svg';

    /**
     * The preview as markup for the page
     *
     * @param string $svg Preview of lean-media
     *
     * @return string|null Markup, or NULL if it is no SVG with a view box
     */
    public static function markup(string $svg): ?string
    {
        if (\strlen($svg) > self::MAX_BYTES) {
            return null;
        }

        try {
            $options = LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING;
            $root = XMLDocument::createFromString($svg, $options)->documentElement;
        } catch (Throwable) {
            return null;
        }

        $isSvg = $root instanceof Element && ($root->localName === 'svg') && ($root->namespaceURI === self::NAMESPACE);
        if (!$isSvg || !$root->hasAttribute('viewBox')) {
            return null;
        }

        $attributes = ' class="' . self::CLASS_NAME . '" aria-hidden="true" focusable="false"'
            . ' preserveAspectRatio="xMidYMid slice"';

        return self::element($root, $attributes);
    }

    /**
     * An element with the attributes and children kept
     *
     * @param Element $element Element
     * @param string  $extra   Further attributes, escaped
     *
     * @return string Markup, or an empty string if the element is not kept
     */
    private static function element(Element $element, string $extra = ''): string
    {
        $name = $element->localName;
        $allowed = self::ELEMENTS[$name] ?? null;
        if (($allowed === null) || ($element->namespaceURI !== self::NAMESPACE)) {
            return '';
        }

        $markup = '<' . $name . $extra;
        foreach ($allowed as $attribute) {
            $value = $element->getAttribute($attribute);
            if (($value === null) || !self::isPlain($value)) {
                continue;
            }

            $markup .= ' ' . $attribute . '="' . htmlspecialchars($value, ENT_QUOTES | ENT_XML1) . '"';
        }

        $children = '';
        foreach ($element->children as $child) {
            $children .= self::element($child);
        }

        return $markup . (($children === '') ? '/>' : '>' . $children . '</' . $name . '>');
    }

    /**
     * Whether a value holds numbers, colors and transformations alone, without a reference to a resource
     *
     * @param string $value Value
     *
     * @return boolean
     */
    private static function isPlain(string $value): bool
    {
        return (preg_match('/^[-+#.,%\s()a-zA-Z0-9]*$/', $value) === 1) && (stripos($value, 'url(') === false);
    }
}
