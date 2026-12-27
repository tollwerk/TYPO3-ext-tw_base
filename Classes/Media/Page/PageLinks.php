<?php

/**
 * Addresses of further pages in the content of a page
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

use Dom\Element;
use Dom\HTMLDocument;
use GuzzleHttp\Psr7\UriResolver;
use InvalidArgumentException;
use Psr\Http\Message\UriInterface;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Http\Uri;

/**
 * Addresses of further pages in the content of a page
 *
 * The links of a page and the entries of a sitemap, as far as they stay on the website. A query counts only with the
 * hash by which TYPO3 knows a page, so that parameters without a meaning add no addresses.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */
final readonly class PageLinks
{
    /**
     * Addresses a page links to
     *
     * A page that names another one as its canonical address leads only there and to pages below it, such as the
     * further pages of a list. Otherwise every article of a list would lead to all others once more for each position
     * in the list and each filter, with the same content.
     *
     * @param UriInterface $page Address of the page
     * @param string       $html Its markup
     *
     * @return list<string>
     */
    public static function ofPage(UriInterface $page, string $html): array
    {
        $document = HTMLDocument::createFromString($html, LIBXML_NOERROR);
        $canonical = $document->querySelector('link[rel=canonical]')?->getAttribute('href');
        $canonical = ($canonical === null) ? null : self::resolve($page, $canonical);
        $links = [];
        foreach ($document->querySelectorAll('a[href]') as $link) {
            $links[] = self::resolve($page, ($link instanceof Element) ? ($link->getAttribute('href') ?? '') : '');
        }

        $links = array_filter($links, \is_string(...));
        if (($canonical !== null) && ($canonical !== (string) $page)) {
            $below = rtrim($canonical, '/') . '/';
            $links = [
                $canonical,
                ...array_filter($links, static fn(string $link): bool => str_starts_with($link, $below)),
            ];
        }

        return array_values(array_unique($links));
    }

    /**
     * Addresses a sitemap names, those of further sitemaps included
     *
     * @param UriInterface $page Address of the sitemap
     * @param string       $xml  Sitemap
     *
     * @return list<string>
     */
    public static function ofSitemap(UriInterface $page, string $xml): array
    {
        preg_match_all('#<loc>\s*([^<]+?)\s*</loc>#', $xml, $matches);
        $links = array_map(
            static fn(string $link): ?string => self::resolve($page, html_entity_decode($link, ENT_XML1), true),
            $matches[1],
        );

        return array_values(array_unique(array_filter($links, \is_string(...))));
    }

    /**
     * The absolute address of a link to another page of the website
     *
     * @param UriInterface $page  Address of the page with the link
     * @param string       $link  Link
     * @param boolean      $query Whether a query counts without its hash
     *
     * @return string|null Address, or NULL if the link leaves the website or leads to a file
     */
    public static function resolve(UriInterface $page, string $link, bool $query = false): ?string
    {
        // Outside of a web server TYPO3 writes the address of a file without the slash in front
        $link = trim($link);
        $link = (preg_match('~^([a-z][a-z0-9+.-]*:|[/?#]|$)~i', $link) === 1) ? $link : '/' . $link;
        try {
            $uri = UriResolver::resolve($page, new Uri($link))->withFragment('');
            parse_str($uri->getQuery(), $parameters);
            $uri = ($query || isset($parameters['cHash'])) ? $uri : $uri->withQuery('');
        } catch (InvalidArgumentException) {
            // No address, such as a link of an editor with a typing error
            return null;
        }

        $path = rawurldecode($uri->getPath());
        if (($uri->getScheme() !== $page->getScheme()) || ($uri->getAuthority() !== $page->getAuthority())
            || preg_match('#^/typo3(/|$)#', $path) === 1 || is_file(Environment::getPublicPath() . $path)) {
            return null;
        }

        return (string) $uri;
    }
}
