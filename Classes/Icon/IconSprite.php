<?php

/**
 * Puts the icons of a page into its markup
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

use DOMException;
use InvalidArgumentException;
use Override;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TYPO3\CMS\Core\Http\StreamFactory;

/**
 * Puts the icons of a page into its markup: one that the page has several times into a sprite at its beginning, which
 * all of its places refer to, and one that it has only once into its place. An icon with a class in its drawing goes
 * into every place, as the former extension wrote each icon: the stylesheet of the page reaches its parts there, but
 * not through a reference, such as the tick of a checked box.
 *
 * This happens in the complete page, as uncached parts such as a form may have icons, too.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */
final readonly class IconSprite implements MiddlewareInterface
{
    /**
     * Beginning of the id of an icon in the sprite, before its name
     *
     * @var string
     */
    public const string ID = 'icon-';

    /**
     * Reference to an icon; the shrunk HTML of a page has no quotes
     *
     * @var string
     */
    private const string REFERENCE = '~<use xlink:href=("?)#' . self::ID . '([^"\s>]+)\1\s*(?:/>|></use>)~';

    /**
     * Class of a part of an icon, which the stylesheet of the page may style
     *
     * @var string
     */
    private const string CLASSES = '~<[a-z]+\b[^>]*\sclass=~i';

    /**
     * Beginning of the body
     *
     * @var string
     */
    private const string BODY = '~<body\b(?:[^>"\']++|"[^"]*+"|\'[^\']*+\')*+>\K~i';

    /**
     * Beginning of the sprite, hidden without a stylesheet
     *
     * @var string
     */
    private const string SPRITE = '<svg style="position:absolute!important;overflow:hidden!important;'
        . 'clip:rect(0 0 0 0)!important;height:1px!important;width:1px!important;margin:-1px!important;'
        . 'padding:0!important;border:0!important" aria-hidden="true">';

    /**
     * Constructor
     *
     * @param IconLibrary   $iconLibrary   Icons
     * @param StreamFactory $streamFactory Factory for the body of the response
     */
    public function __construct(private IconLibrary $iconLibrary, private StreamFactory $streamFactory) {}

    /**
     * Put the icons into a page
     *
     * @param ServerRequestInterface  $request Request
     * @param RequestHandlerInterface $handler Handler
     *
     * @return ResponseInterface
     *
     * @throws DOMException If an icon cannot be written as markup
     * @throws InvalidArgumentException If the response takes no other body
     */
    #[Override]
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $response = $handler->handle($request);
        if (!str_starts_with($response->getHeaderLine('Content-Type'), 'text/html')) {
            return $response;
        }

        $content = (string) $response->getBody();
        $complete = $this->insert($content);
        if ($content === $complete) {
            return $response;
        }

        // TYPO3 has measured the page before; with the former length, its end would not arrive
        if ($response->hasHeader('Content-Length')) {
            $response = $response->withHeader('Content-Length', (string) \strlen($complete));
        }

        return $response->withBody($this->streamFactory->createStream($complete));
    }

    /**
     * Put the icons into HTML; without a body, such as for a part of a page, each icon goes into its place
     *
     * @param string $html HTML
     *
     * @return string
     *
     * @throws DOMException If an icon cannot be written as markup
     */
    private function insert(string $html): string
    {
        preg_match_all(self::REFERENCE, $html, $references);
        $hasBody = 1 === preg_match(self::BODY, $html);
        $places = [];
        $sprite = '';
        foreach (array_count_values($references[2]) as $name => $count) {
            $content = $this->iconLibrary->icon((string) $name)->content ?? '';
            if ($hasBody && ($count > 1) && (1 !== preg_match(self::CLASSES, $content))) {
                $sprite .= '<g id="' . self::ID . $name . '">' . $content . '</g>';
            } else {
                $places[$name] = $content;
            }
        }

        $html = preg_replace_callback(
            self::REFERENCE,
            static fn(array $reference): string => $places[$reference[2]] ?? $reference[0],
            $html,
        ) ?? $html;

        if ('' === $sprite) {
            return $html;
        }

        $sprite = self::SPRITE . $sprite . '</svg>';

        return preg_replace_callback(self::BODY, static fn(): string => $sprite, $html, 1) ?? $html;
    }
}
