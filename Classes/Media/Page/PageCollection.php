<?php

/**
 * What the crawler learns from a page while it renders
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */

declare(strict_types=1);

namespace Tollwerk\TwBase\Media\Page;

use Psr\Http\Message\ServerRequestInterface;

/**
 * What the crawler learns from a page while it renders
 *
 * It travels as an attribute of the request. Its presence tells the images of the page to request their media from
 * lean-media and to leave out the files TYPO3 would process meanwhile.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */
final class PageCollection
{
    /**
     * Attribute of the request
     *
     * @var string
     */
    public const string ATTRIBUTE = 'tx_twbase.media.collection';

    /**
     * Cache tags of the page
     *
     * @var list<string>
     */
    public array $tags = [];

    /**
     * The collection of a request
     *
     * @param ServerRequestInterface|null $request Request
     *
     * @return self|null Collection, or NULL if the crawler does not render the page
     */
    public static function of(?ServerRequestInterface $request): ?self
    {
        $collection = $request?->getAttribute(self::ATTRIBUTE);

        return ($collection instanceof self) ? $collection : null;
    }
}
