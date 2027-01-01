<?php

/**
 * Answers the question for an unchanged page without its content
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2027 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://github.com/tollwerk/TYPO3-ext-tw_base
 */

declare(strict_types=1);

namespace Tollwerk\TwBase\Http;

use InvalidArgumentException;
use Override;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use RuntimeException;
use TYPO3\CMS\Core\Http\Response;

/**
 * Answers the question for an unchanged page without its content
 *
 * TYPO3 gives a page that a browser may keep an entity tag, but sends the whole page to a browser that returns with it.
 * The tag of TYPO3 knows nothing of what later middlewares change, such as the icons, so the page gets the hash of its
 * final content. A page without the tag of TYPO3, such as one with a form, stays as it is.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2027 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://github.com/tollwerk/TYPO3-ext-tw_base
 */
final readonly class UnchangedPage implements MiddlewareInterface
{
    /**
     * Headers that describe the content, which the short answer does not have
     *
     * @var list<string>
     */
    private const array CONTENT_HEADERS = ['Content-Length', 'Content-Type', 'Content-Language', 'Content-Encoding'];

    /**
     * Answer with the page, or with the status 304 if the browser has it already
     *
     * @param ServerRequestInterface  $request Request
     * @param RequestHandlerInterface $handler Handler
     *
     * @return ResponseInterface
     *
     * @throws InvalidArgumentException Never, the header and the status are valid
     * @throws RuntimeException If the body cannot be read
     */
    #[Override]
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $response = $handler->handle($request);
        if (!\in_array($request->getMethod(), ['GET', 'HEAD'], true)
            || ($response->getStatusCode() !== 200)
            || !$response->hasHeader('ETag')) {
            return $response;
        }

        $hash = hash('xxh128', (string) $response->getBody());
        $response = $response->withHeader('ETag', '"' . $hash . '"');
        if (!self::knows($request->getHeaderLine('If-None-Match'), $hash)) {
            return $response;
        }

        $headers = array_diff_ukey(
            $response->getHeaders(),
            array_flip(self::CONTENT_HEADERS),
            static fn(int|string $left, int|string $right): int => strcasecmp((string) $left, (string) $right),
        );

        return new Response(null, 304, $headers);
    }

    /**
     * Whether a browser names a hash among the entity tags it has
     *
     * A server that compresses a page marks its tag as weak, with "W/", and the browser returns it that way.
     *
     * @param string $header Header "If-None-Match"
     * @param string $hash   Hash of the page
     *
     * @return boolean
     */
    private static function knows(string $header, string $hash): bool
    {
        $tags = preg_split('/\s*,\s*/', trim($header));

        return ($tags !== false) && array_any(
            $tags,
            static fn(string $tag): bool => ($tag === '*') || (preg_replace('~^W/~', '', $tag) === '"' . $hash . '"'),
        );
    }
}
