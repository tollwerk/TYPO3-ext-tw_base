<?php

/**
 * A browser that has a page already gets a short answer
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2027 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://github.com/tollwerk/TYPO3-ext-tw_base
 */

declare(strict_types=1);

namespace Tollwerk\TwBase\Tests\Unit\Http;

use InvalidArgumentException;
use Override;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use RuntimeException;
use Tollwerk\TwBase\Http\UnchangedPage;
use TYPO3\CMS\Core\Http\HtmlResponse;
use TYPO3\CMS\Core\Http\ServerRequest;

/**
 * A browser that has a page already gets a short answer
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2027 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://github.com/tollwerk/TYPO3-ext-tw_base
 */
final class UnchangedPageTest extends TestCase
{
    /**
     * Headers of a page that a browser may keep
     *
     * @var array<string, string>
     */
    private const array KEPT = [
        'ETag' => '"typo3"', 'Cache-Control' => 'max-age=86400', 'Content-Length' => '11', 'content-language' => 'de',
    ];

    /**
     * The tag of the first answer brings a 304 without content, also in the forms of a server that compresses and
     * among others; the headers on keeping the page stay
     *
     * @param string $form Header with "%s" for the tag
     *
     * @return void
     *
     * @throws InvalidArgumentException If a header is invalid
     * @throws RuntimeException If a body cannot be read
     */
    #[Test]
    #[TestWith(['%s'])]
    #[TestWith(['W/%s'])]
    #[TestWith(['"other", W/%s'])]
    #[TestWith(['*'])]
    public function theTagOfThePageBringsAShortAnswer(string $form): void
    {
        $page = $this->answer('<p>Hallo</p>', self::KEPT);
        self::assertSame(200, $page->getStatusCode());
        self::assertSame('<p>Hallo</p>', (string) $page->getBody());
        $tag = $page->getHeaderLine('ETag');
        self::assertMatchesRegularExpression('/^"[0-9a-f]{32}"$/', $tag);

        $short = $this->answer('<p>Hallo</p>', self::KEPT, str_replace('%s', $tag, $form));
        self::assertSame(304, $short->getStatusCode());
        self::assertSame('', (string) $short->getBody());
        self::assertSame($tag, $short->getHeaderLine('ETag'));
        self::assertSame('max-age=86400', $short->getHeaderLine('Cache-Control'));
        foreach (['Content-Length', 'Content-Type', 'Content-Language'] as $header) {
            self::assertFalse($short->hasHeader($header), $header);
        }
    }

    /**
     * Another content, a page without a tag, another method and another status bring the whole answer
     *
     * @return void
     *
     * @throws InvalidArgumentException If a header is invalid
     * @throws RuntimeException If a body cannot be read
     */
    #[Test]
    public function everythingElseStays(): void
    {
        $tag = $this->answer('<p>Hallo</p>', self::KEPT)->getHeaderLine('ETag');
        self::assertSame(200, $this->answer('<p>Neu</p>', self::KEPT, $tag)->getStatusCode());
        self::assertSame(200, $this->answer('<p>Hallo</p>', self::KEPT, '"typo3"')->getStatusCode());
        self::assertSame(200, $this->answer('<p>Hallo</p>', self::KEPT, method: 'POST')->getStatusCode());
        $form = $this->answer('<p>Hallo</p>', [], $tag);
        self::assertSame(200, $form->getStatusCode());
        self::assertFalse($form->hasHeader('ETag'));
        $missing = $this->answer('<p>Hallo</p>', self::KEPT, $tag, status: 404);
        self::assertSame(404, $missing->getStatusCode());
        self::assertSame('"typo3"', $missing->getHeaderLine('ETag'));
    }

    /**
     * Answer of the middleware for a page
     *
     * @param string                $content Content of the page
     * @param array<string, string> $headers Headers of the page
     * @param string                $known   Header "If-None-Match" of the browser
     * @param string                $method  Method of the request
     * @param integer               $status  Status of the page
     *
     * @return ResponseInterface
     *
     * @throws InvalidArgumentException If a header is invalid
     * @throws RuntimeException If the body cannot be read
     */
    private function answer(
        string $content,
        array $headers,
        string $known = '',
        string $method = 'GET',
        int $status = 200,
    ): ResponseInterface {
        $request = new ServerRequest('https://example.org/', $method);

        return new UnchangedPage()->process(
            ($known === '') ? $request : $request->withHeader('If-None-Match', $known),
            new readonly class (new HtmlResponse($content, $status, $headers)) implements RequestHandlerInterface {
                /**
                 * Constructor
                 *
                 * @param ResponseInterface $response Response
                 */
                public function __construct(private ResponseInterface $response) {}

                /**
                 * Answer with the response
                 *
                 * @param ServerRequestInterface $request Request
                 *
                 * @return ResponseInterface
                 */
                #[Override]
                public function handle(ServerRequestInterface $request): ResponseInterface
                {
                    return $this->response;
                }
            },
        );
    }
}
