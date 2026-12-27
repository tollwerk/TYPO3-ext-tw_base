<?php

/**
 * Renders a page to learn which media it needs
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

use Doctrine\DBAL\Exception as DatabaseException;
use InvalidArgumentException;
use Psr\Http\Server\RequestHandlerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Tollwerk\TwBase\Exception\RuntimeException;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Http\Uri;
use TYPO3\CMS\Frontend\Cache\CacheInstruction;
use TYPO3\CMS\Frontend\Http\Application;

/**
 * Renders a page to learn which media it needs
 *
 * The frontend of TYPO3 renders the page in this process, for a visitor who is not logged in: without the web server,
 * a password in front of it or the network, and without reading or writing the cache of the pages. Every image
 * requests its media by that. TYPO3 keeps the state of a page in services, so each page needs a process of its own.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */
final readonly class PageCollector
{
    /**
     * Constructor
     *
     * @param PageRegister            $register Pages
     * @param RequestHandlerInterface $frontend Frontend of TYPO3
     */
    public function __construct(
        private PageRegister $register,
        #[Autowire(service: Application::class)]
        private RequestHandlerInterface $frontend,
    ) {}

    /**
     * Render a page of the register, add the pages it links to and keep the result
     *
     * @param integer $uid Identifier of the page
     *
     * @return void
     *
     * @throws DatabaseException        If the database fails
     * @throws InvalidArgumentException If the address is none
     * @throws RuntimeException         If the page answers with an error of the server
     */
    public function collect(int $uid): void
    {
        $page = $this->register->page($uid);
        if ($page === null) {
            return;
        }

        $uri = new Uri($page['url']);
        $collection = new PageCollection();
        $response = $this->frontend->handle(self::request($uri, $collection));
        $status = $response->getStatusCode();
        if ($status >= 500) {
            throw new RuntimeException(\sprintf('The page answers with status %d', $status), 1798362001);
        }

        $links = [];
        $isSitemap = false;
        if ($status === 200) {
            $body = (string) $response->getBody();
            $isSitemap = preg_match('/<(urlset|sitemapindex)[\s>]/', $body) === 1;
            $links = match (true) {
                $isSitemap => PageLinks::ofSitemap($uri, $body),
                str_contains($response->getHeaderLine('content-type'), 'html') => PageLinks::ofPage($uri, $body),
                default => [],
            };
            $collection->tags = [...$collection->tags, ...($isSitemap ? [PageRegister::SITEMAP] : [])];
        } elseif (($status >= 300) && ($status < 400)) {
            $links = array_filter([PageLinks::resolve($uri, $response->getHeaderLine('location'))], \is_string(...));
        }

        foreach ($links as $link) {
            // A sitemap names visible pages alone
            $this->register->add($link, $isSitemap);
        }

        $state = ($status === 200) ? 'checked' : 'gone';
        $this->register->save($uid, $page['revision'], $state, $collection->tags);
    }

    /**
     * The request of a page, as the web server would hand it over
     *
     * @param Uri            $uri        Address
     * @param PageCollection $collection Collection
     *
     * @return ServerRequest
     *
     * @throws InvalidArgumentException Never, the parts are valid
     */
    private static function request(Uri $uri, PageCollection $collection): ServerRequest
    {
        $server = [
            'HTTP_HOST' => $uri->getAuthority(),
            'SERVER_NAME' => $uri->getHost(),
            'HTTPS' => ($uri->getScheme() === 'https') ? 'on' : 'off',
            'REQUEST_METHOD' => 'GET',
            'REQUEST_URI' => $uri->getPath() . (($uri->getQuery() === '') ? '' : '?' . $uri->getQuery()),
            'QUERY_STRING' => $uri->getQuery(),
            'REMOTE_ADDR' => '127.0.0.1',
            'SCRIPT_NAME' => '/index.php',
            'SCRIPT_FILENAME' => Environment::getPublicPath() . '/index.php',
            'DOCUMENT_ROOT' => Environment::getPublicPath(),
        ];
        // Parts of TYPO3 still read these instead of the request
        $_SERVER = [...$_SERVER, ...$server];
        unset($GLOBALS['BE_USER']);
        $cache = new CacheInstruction();
        $cache->disableCache('tw_base: the crawler collects the media of the page');
        parse_str($uri->getQuery(), $parameters);
        $request = new ServerRequest($uri, 'GET', 'php://temp', ['host' => [$uri->getAuthority()]], $server)
            ->withQueryParams($parameters)
            ->withAttribute('frontend.cache.instruction', $cache)
            ->withAttribute(PageCollection::ATTRIBUTE, $collection);
        $GLOBALS['TYPO3_REQUEST'] = $request;

        return $request;
    }
}
