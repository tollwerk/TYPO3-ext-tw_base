<?php

/**
 * Links of a page and of a sitemap, as the crawler follows them
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */

declare(strict_types=1);

namespace Tollwerk\TwBase\Tests\Unit\Media;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tollwerk\TwBase\Media\Page\PageLinks;
use TYPO3\CMS\Core\Http\Uri;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * Links of a page and of a sitemap, as the crawler follows them
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */
final class PageLinksTest extends UnitTestCase
{
    /**
     * A link counts if it stays on the website, without its fragment and without a query TYPO3 does not know
     *
     * The address of a file comes without the slash in front, as TYPO3 writes it when no web server runs.
     *
     * @param string      $link     Link
     * @param string|null $expected Address
     *
     * @return void
     *
     * @throws InvalidArgumentException Never, the address is valid
     */
    #[Test]
    #[TestWith(['/about#team', 'https://example.org/about'])]
    #[TestWith(['?page=2', 'https://example.org/blog/post'])]
    #[TestWith(['/list?page=2&cHash=abc', 'https://example.org/list?page=2&cHash=abc'])]
    #[TestWith(['//example.org/about', 'https://example.org/about'])]
    #[TestWith(['fileadmin/missing.pdf', 'https://example.org/fileadmin/missing.pdf'])]
    #[TestWith(['/index.php', null])]
    #[TestWith(['/typo3/login', null])]
    #[TestWith(['http://example.org/about', null])]
    #[TestWith(['https://example.com/', null])]
    #[TestWith(['mailto:office@example.org', null])]
    #[TestWith(['https://', null])]
    public function linksStayOnTheWebsite(string $link, ?string $expected): void
    {
        self::assertSame($expected, PageLinks::resolve(new Uri('https://example.org/blog/post'), $link));
    }

    /**
     * A page names each address once
     *
     * @return void
     *
     * @throws InvalidArgumentException Never, the address is valid
     */
    #[Test]
    public function pagesNameEachAddressOnce(): void
    {
        $html = '<!doctype html><a href="/a">A</a><a href="/a#b">B</a><a>C</a><a href="tel:1">D</a><a href="/e">E</a>';

        self::assertSame(
            ['https://example.org/a', 'https://example.org/e'],
            PageLinks::ofPage(new Uri('https://example.org/'), $html),
        );
    }

    /**
     * A page with another canonical address leads only there and below it; its own, or one of another website, changes
     * nothing
     *
     * @return void
     *
     * @throws InvalidArgumentException Never, the address is valid
     */
    #[Test]
    public function variantsOfAPageLeadToItsCanonicalAddress(): void
    {
        $page = new Uri('https://example.org/post/position/10');
        $html = '<!doctype html><link rel="canonical" href="%s"><a href="/post/position/20">20</a>'
            . '<a href="/next/position/10">Next</a>';
        $links = static fn(string $canonical): array => PageLinks::ofPage($page, \sprintf($html, $canonical));

        $all = ['https://example.org/post/position/20', 'https://example.org/next/position/10'];
        self::assertSame(['https://example.org/post', $all[0]], $links('https://example.org/post'));
        self::assertSame($all, $links('https://example.org/post/position/10'));
        self::assertSame($all, $links('https://example.com/post'));
    }

    /**
     * A sitemap keeps the query, by which TYPO3 tells its parts apart
     *
     * @return void
     *
     * @throws InvalidArgumentException Never, the address is valid
     */
    #[Test]
    public function sitemapsKeepTheirQuery(): void
    {
        $xml = '<sitemapindex><sitemap><loc>https://example.org/?type=1&amp;sitemap=pages</loc></sitemap>'
            . '<sitemap><loc> https://example.org/news </loc></sitemap></sitemapindex>';

        self::assertSame(
            ['https://example.org/?type=1&sitemap=pages', 'https://example.org/news'],
            PageLinks::ofSitemap(new Uri('https://example.org/sitemap.xml'), $xml),
        );
    }
}
