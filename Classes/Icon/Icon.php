<?php

/**
 * SVG icon
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */

declare(strict_types=1);

namespace Tollwerk\TwBase\Icon;

/**
 * SVG icon
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */
final readonly class Icon
{
    /**
     * Constructor
     *
     * @param string                $name       Name, such as "Plus"
     * @param array<string, string> $attributes Attributes of the element "svg", with the size of the viewBox
     * @param string                $content    Markup within the element "svg"
     */
    public function __construct(public string $name, public array $attributes, public string $content) {}
}
