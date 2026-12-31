<?php

/**
 * Tests of the address of a public file
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */

declare(strict_types=1);

namespace Tollwerk\TwBase\Tests\Unit\Link;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tollwerk\TwBase\Link\PublicUrl;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * Tests of the address of a public file, on a website below a path of its host
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */
#[CoversClass(PublicUrl::class)]
final class PublicUrlTest extends UnitTestCase
{
    /**
     * An address names the host if asked for, and a whole one stays
     *
     * @param string  $url      Address from TYPO3
     * @param boolean $absolute Whether the address names the host
     * @param string  $expected Address for the page
     *
     * @return void
     *
     * @throws InvalidArgumentException If the request is invalid
     */
    #[Test]
    #[DataProvider('addresses')]
    public function addressFitsThePage(string $url, bool $absolute, string $expected): void
    {
        $server = ['HTTP_HOST' => 'example.org', 'HTTPS' => 'on', 'SCRIPT_NAME' => '/site/index.php'];
        $params = new NormalizedParams($server, [], '/var/www/site/index.php', '/var/www/site');
        $request = new ServerRequest('https://example.org/site/')->withAttribute('normalizedParams', $params);

        self::assertSame($expected, PublicUrl::of($url, $request, $absolute));
    }

    /**
     * Without a request, the address stays as TYPO3 names it
     *
     * @return void
     */
    #[Test]
    public function addressStaysWithoutARequest(): void
    {
        self::assertSame('fileadmin/a.jpg', PublicUrl::of('fileadmin/a.jpg', null));
    }

    /**
     * Addresses with the ones a page needs
     *
     * @return iterable<string, array{string, boolean, string}>
     */
    public static function addresses(): iterable
    {
        yield 'from the website, whole' => ['fileadmin/a.jpg', true, 'https://example.org/site/fileadmin/a.jpg'];
        yield 'from the website, short' => ['fileadmin/a.jpg', false, '/site/fileadmin/a.jpg'];
        yield 'from the host, whole' => ['/files/a.jpg', true, 'https://example.org/files/a.jpg'];
        yield 'from the host, short' => ['/files/a.jpg', false, '/files/a.jpg'];
        yield 'elsewhere' => ['https://cdn.example.org/a.jpg', true, 'https://cdn.example.org/a.jpg'];
        yield 'none' => ['', true, ''];
    }
}
