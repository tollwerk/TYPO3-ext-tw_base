<?php

/**
 * Address of a public file as a page needs it
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */

declare(strict_types=1);

namespace Tollwerk\TwBase\Link;

use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Http\NormalizedParams;

/**
 * Address of a public file as a page needs it
 *
 * TYPO3 names a file with its path from the website or from the host, or with a whole address, as for a storage
 * elsewhere.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */
final class PublicUrl
{
    /**
     * Address of a file
     *
     * @param string                      $url      Address from TYPO3
     * @param ServerRequestInterface|null $request  Request of the page
     * @param boolean                     $absolute Whether the address names the host
     *
     * @return string Address, unchanged if it is empty, whole already or without a request
     */
    public static function of(string $url, ?ServerRequestInterface $request, bool $absolute = true): string
    {
        $params = $request?->getAttribute('normalizedParams');
        if ($url === '' || preg_match('%^[a-z][a-z0-9+.-]*://%i', $url) === 1 || !$params instanceof NormalizedParams) {
            return $url;
        }

        if (str_starts_with($url, '/')) {
            return ($absolute ? $params->getRequestHost() : '') . $url;
        }

        return ($absolute ? $params->getSiteUrl() : $params->getSitePath()) . $url;
    }
}
