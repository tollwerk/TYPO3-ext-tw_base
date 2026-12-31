<?php

/**
 * Options of tw-base for a page
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */

declare(strict_types=1);

namespace Tollwerk\TwBase\Component;

use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\TypoScript\FrontendTypoScript;

/**
 * Options of tw-base for a page, config.tx_twbase of its TypoScript
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */
final class PageOptions
{
    /**
     * Options of a page
     *
     * @param ServerRequestInterface|null $request Request of the page
     *
     * @return array<mixed> Empty outside of a page of the frontend
     */
    public static function of(?ServerRequestInterface $request): array
    {
        $typoScript = $request?->getAttribute('frontend.typoscript');
        $options = $typoScript instanceof FrontendTypoScript ? $typoScript->getConfigArray()['tx_twbase.'] ?? [] : [];

        return \is_array($options) ? $options : [];
    }

    /**
     * Whether a page gets the stylesheets and scripts of its components, as config.tx_twbase.resources says
     *
     * @param ServerRequestInterface|null $request Request of the page
     *
     * @return boolean
     */
    public static function resources(?ServerRequestInterface $request): bool
    {
        return '0' !== (self::of($request)['resources'] ?? '');
    }
}
