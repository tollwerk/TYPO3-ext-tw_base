<?php

/**
 * Shrinks the HTML of a page
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */

declare(strict_types=1);

namespace Tollwerk\TwBase\Html;

use InvalidArgumentException;
use Jkphl\HtmlShrink\Html;
use Jkphl\HtmlShrink\Option;
use Jkphl\HtmlShrink\Shrinker;
use Jkphl\HtmlShrink\Sourceopt;
use Override;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Tollwerk\TwBase\Exception\UnexpectedValueException;
use TYPO3\CMS\Core\Attribute\AsAllowedCallable;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Http\StreamFactory;
use TYPO3\CMS\Core\TypoScript\FrontendTypoScript;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\StringUtility;
use TYPO3\CMS\Frontend\Event\AfterCacheableContentIsGeneratedEvent;
use TYPO3\CMS\Frontend\Page\PageParts;

/**
 * Shrinks the HTML of a page before TYPO3 caches it, as config.tx_twbase.shrink of its TypoScript says
 *
 * What goes beyond the rules of HTML depends on the stylesheets and scripts of the website, so "html" does it only for
 * the options in config.tx_twbase.shrink.options. It removes the comments with config.tx_twbase.shrink.comments = 0.
 *
 * TYPO3 renders the uncached parts of a page, such as a form, in each request, puts them in the place of comments and
 * has no event for them. Each part therefore gets a wrapper that shrinks it before TYPO3 inserts it. The head of such a
 * page is complete only then, too, so the middleware shrinks it in the response.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */
final readonly class PageShrinker implements MiddlewareInterface
{
    /**
     * Placeholder of an uncached part between tags; within a tag, a script or preformatted text whitespace counts
     *
     * @var string
     */
    private const string PLACEHOLDER = '~(?:<(pre|script|style|textarea)\b.*?</\1\s*>'
        . '|<[a-z](?:[^>"\']++|"[^"]*+"|\'[^\']*+\')*+>)(*SKIP)(*FAIL)'
        . '|<!--\KINT_SCRIPT\.[0-9a-f]{32}(?=-->)~is';

    /**
     * Beginnings of the comments that TYPO3 replaces in each request: uncached parts, and what they add to the head
     *
     * @var list<string>
     */
    private const array PLACEHOLDERS = ['INT_SCRIPT.', ' ###'];

    /**
     * Mark behind an uncached part while it is shrunk
     *
     * @var string
     */
    private const string END = '<end>';

    /**
     * Stands for the markup next to an uncached part while "html" shrinks it: something in a line, such as a text
     *
     * @var string
     */
    private const string INLINE = '<b></b>';

    /**
     * Stands for the markup next to an uncached part while "html" shrinks it: a block, next to which no space counts
     *
     * @var string
     */
    private const string BLOCK = '<div></div>';

    /**
     * Constructor
     *
     * @param StreamFactory $streamFactory Factory for the body of the response
     */
    public function __construct(private StreamFactory $streamFactory) {}

    /**
     * Shrink the head of a page with uncached parts, and remove the whitespace at its end
     *
     * The rest of the page is shrunk already, and to read all of it again takes a multiple of the time. "sourceopt"
     * leaves this head as it is.
     *
     * @param ServerRequestInterface  $request Request
     * @param RequestHandlerInterface $handler Handler
     *
     * @return ResponseInterface
     *
     * @throws InvalidArgumentException If the response takes no other body
     * @throws UnexpectedValueException If the TypoScript names an unknown option
     */
    #[Override]
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $response = $handler->handle($request);
        $pageParts = $request->getAttributes()['frontend.page.parts'] ?? null;
        $conf = $this->conf($request);
        if (
            $conf['shrink'] !== 'html'
            || !$pageParts instanceof PageParts
            || !$pageParts->hasNotCachedContentElements()
        ) {
            return $response;
        }

        $content = (string) $response->getBody();
        $end = stripos($content, '<body');
        if (false === $end || !$this->isPage($content)) {
            return $response;
        }

        // The body behind the head shows that the space between them does not count
        $head = substr($this->shrink(substr($content, 0, $end) . '<body>', $conf, $request), 0, -\strlen('<body>'));
        $content = $head . rtrim(substr($content, $end));
        // TYPO3 has measured the page before; with the former length, its end would not arrive
        if ($response->hasHeader('Content-Length')) {
            $response = $response->withHeader('Content-Length', (string) \strlen($content));
        }

        return $response->withBody($this->streamFactory->createStream($content));
    }

    /**
     * Shrink a page before TYPO3 caches it
     *
     * The document decides, not its type: TypoScript can set the header with the type of a text file or a feed that
     * TYPO3 renders as a page, unknown to the event. The structured data come first, as they look for the end tag of
     * the head, which HTML does not need.
     *
     * @param AfterCacheableContentIsGeneratedEvent $event Event
     *
     * @return void
     *
     * @throws UnexpectedValueException If the TypoScript names an unknown way to shrink
     */
    #[AsEventListener('tollwerk/tw-base/shrink-page', after: 'tw-base/embed-structured-data')]
    public function shrinkPage(AfterCacheableContentIsGeneratedEvent $event): void
    {
        $conf = $this->conf($event->getRequest());
        if (in_array($conf['shrink'], ['', '0'], true) || !$this->isPage($event->getContent())) {
            return;
        }

        $event->setContent($this->shrink($event->getContent(), $conf, $event->getRequest()));
    }

    /**
     * Shrink markup that the page gets after its cache, such as its icons
     *
     * @param string                 $content Complete elements
     * @param ServerRequestInterface $request Request
     *
     * @return string Content, as it is unless the page is shrunk by "html"
     *
     * @throws UnexpectedValueException If the TypoScript names an unknown option
     */
    public function shrinkAddition(string $content, ServerRequestInterface $request): string
    {
        $conf = $this->conf($request);

        return $conf['shrink'] === 'html' ? $this->shrink($content, $conf, $request) : $content;
    }

    /**
     * Shrink an uncached part, whose whitespace at both ends counts, as it stands within a text
     *
     * "html" gets the part between the whitespace and the kind of markup next to it, so that a space stays only where
     * it would in the complete page.
     *
     * "sourceopt" removes whitespace at the end of a page and puts some in front of a script or a comment, so the part
     * is shrunk with a tag behind it and gets no space at its beginning that it did not have.
     *
     * @param string                 $content Content
     * @param array<mixed>           $conf    TypoScript with the way to shrink, and what is next to the part
     * @param ServerRequestInterface $request Request
     *
     * @return string Content
     *
     * @throws UnexpectedValueException If the TypoScript names an unknown way to shrink
     */
    #[AsAllowedCallable]
    public function shrinkPart(string $content, array $conf, ServerRequestInterface $request): string
    {
        if (($conf['shrink'] ?? '') === 'html') {
            $before = ($conf['isBehindBlock'] ?? false) === true ? self::BLOCK : self::INLINE;
            $after = ($conf['isBeforeBlock'] ?? false) === true ? self::BLOCK : self::INLINE;
            $content = (($conf['hasSpaceBefore'] ?? false) === true ? ' ' : '') . $content
                . (($conf['hasSpaceAfter'] ?? false) === true ? ' ' : '');

            return substr(
                $this->shrink($before . $content . $after, $conf, $request),
                \strlen($before),
                -\strlen($after),
            );
        }

        $shrunk = substr($this->shrink($content . self::END, $conf, $request), 0, -strlen(self::END));

        return ltrim($content) === $content ? ltrim($shrunk) : $shrunk;
    }

    /**
     * Shrink HTML and see to it that the uncached parts it has placeholders for are shrunk, too
     *
     * For "sourceopt" the placeholders are tags in the meantime, because it puts a space in front of a comment.
     *
     * @param string                 $content Content
     * @param array<mixed>           $conf    TypoScript with the way to shrink
     * @param ServerRequestInterface $request Request
     *
     * @return string Content
     *
     * @throws UnexpectedValueException If the TypoScript names an unknown way to shrink
     */
    private function shrink(string $content, array $conf, ServerRequestInterface $request): string
    {
        $shrinker = match ($conf['shrink'] ?? '') {
            'html' => new Html($this->comments($conf), $this->options($conf)),
            'sourceopt' => new Sourceopt(),
            default => throw new UnexpectedValueException(
                'config.tx_twbase.shrink must be "html", "sourceopt" or 0',
                1797843001,
            ),
        };
        if ($shrinker instanceof Sourceopt) {
            $content = preg_replace('~<!--(INT_SCRIPT\.[0-9a-f]{32})-->~', '<$1>', $content) ?? $content;
            $content = $shrinker->shrink($content);
            $content = preg_replace('~<(INT_SCRIPT\.[0-9a-f]{32})>~', '<!--$1-->', $content) ?? $content;
        } else {
            $content = $shrinker->shrink($content);
        }

        $pageParts = $request->getAttributes()['frontend.page.parts'] ?? null;

        return $pageParts instanceof PageParts ? $this->wrap($pageParts, $content, $conf, $shrinker) : $content;
    }

    /**
     * Read the way to shrink the page
     *
     * @param ServerRequestInterface $request Request
     *
     * @return array{shrink: mixed, 'shrink.': mixed} TypoScript
     */
    private function conf(ServerRequestInterface $request): array
    {
        $typoScript = $request->getAttribute('frontend.typoscript');
        $options = $typoScript instanceof FrontendTypoScript ? $typoScript->getConfigArray()['tx_twbase.'] ?? [] : [];
        $options = is_array($options) ? $options : [];

        return ['shrink' => $options['shrink'] ?? '', 'shrink.' => $options['shrink.'] ?? []];
    }

    /**
     * Test for a page, whatever its type says
     *
     * @param string $content Content
     *
     * @return boolean It begins as an HTML document
     */
    private function isPage(string $content): bool
    {
        return 1 === preg_match('/\A\s*<!DOCTYPE html\b/i', $content);
    }

    /**
     * Read which comments "html" keeps
     *
     * @param array<mixed> $conf TypoScript with the way to shrink
     *
     * @return list<string>|null Beginnings of the comments to keep, or null for all
     */
    private function comments(array $conf): ?array
    {
        $settings = $conf['shrink.'] ?? [];

        return is_array($settings) && ($settings['comments'] ?? '') === '0' ? self::PLACEHOLDERS : null;
    }

    /**
     * Read the options for "html"
     *
     * @param array<mixed> $conf TypoScript with the way to shrink
     *
     * @return list<Option> Options
     *
     * @throws UnexpectedValueException If the TypoScript names an unknown option
     */
    private function options(array $conf): array
    {
        $settings = $conf['shrink.'] ?? [];
        $names = is_array($settings) ? $settings['options'] ?? '' : '';
        $known = array_column(Option::cases(), null, 'name');
        $options = [];
        foreach (GeneralUtility::trimExplode(',', is_string($names) ? $names : '', true) as $name) {
            $options[] = $known[$name] ?? throw new UnexpectedValueException(
                sprintf('config.tx_twbase.shrink.options has the unknown option "%s"', $name),
                1798370001,
            );
        }

        return $options;
    }

    /**
     * Wrap each uncached part the content has a placeholder for in one that shrinks it
     *
     * @param PageParts    $pageParts Parts of the page
     * @param string       $content   Content
     * @param array<mixed> $conf      TypoScript with the way to shrink
     * @param Shrinker     $shrinker  Shrinker of the content
     *
     * @return string Content with the placeholders of the wrappers
     */
    private function wrap(PageParts $pageParts, string $content, array $conf, Shrinker $shrinker): string
    {
        preg_match_all(self::PLACEHOLDER, $content, $matches);
        $keys = $matches[0] ?? [];
        $probe = $shrinker instanceof Html && $keys !== [] ? $this->probe($content, $shrinker) : '';
        foreach ($pageParts->getNotCachedContentElementRegistry() as $part) {
            if (
                !is_array($part)
                || !isset($part['substKey'], $part['type'], $part['cObjData'], $part['conf'])
                || !is_string($part['substKey'])
                || !in_array($part['type'], ['COA', 'FUNC'], true)
                || !in_array($part['substKey'], $keys, true)
            ) {
                continue;
            }

            $key = 'INT_SCRIPT.' . md5(StringUtility::getUniqueId());
            $place = $this->place($part['substKey'], $content, $probe);
            // The part gets the whitespace around it, as it depends on both whether a space stays
            $content = str_replace(
                ($place['hasSpaceBefore'] ? ' ' : '') . '<!--' . $part['substKey'] . '-->'
                    . ($place['hasSpaceAfter'] ? ' ' : ''),
                '<!--' . $key . '-->',
                $content,
            );
            $pageParts->addNotCachedContentElement([
                'substKey' => $key,
                'type' => 'COA',
                'cObjData' => $part['cObjData'],
                'conf' => [
                    '10' => 'FUNC' === $part['type'] ? 'USER' : 'COA',
                    '10.' => $part['conf'],
                    'stdWrap.' => ['postUserFunc' => self::class . '->shrinkPart', 'postUserFunc.' => $conf + $place],
                ],
            ]);
        }

        return $content;
    }

    /**
     * Describe the place of an uncached part
     *
     * @param string $key     Placeholder
     * @param string $content Content with placeholders
     * @param string $probe   Content with an element for each part, see probe()
     *
     * @return array{
     *     isBehindBlock: boolean,
     *     isBeforeBlock: boolean,
     *     hasSpaceBefore: boolean,
     *     hasSpaceAfter: boolean,
     * } Whether a block or a space is on each side, with neither around an unknown place
     */
    private function place(string $key, string $content, string $probe): array
    {
        $isKnown = str_contains($probe, '<b ' . $key . '>');

        return [
            'isBehindBlock' => $isKnown && !str_contains($probe, ' <b ' . $key . '>'),
            'isBeforeBlock' => $isKnown && !str_contains($probe, '<b ' . $key . '></b> '),
            'hasSpaceBefore' => $isKnown && str_contains($content, ' <!--' . $key . '-->'),
            'hasSpaceAfter' => $isKnown && str_contains($content, '<!--' . $key . '--> '),
        ];
    }

    /**
     * Find out next to which uncached parts a space would stay
     *
     * An element in a line between two spaces takes the place of each part. The head is left out, as such an element
     * would end it.
     *
     * @param string $content  Content with placeholders
     * @param Html   $shrinker Shrinker
     *
     * @return string Shrunk content with an element for each part
     */
    private function probe(string $content, Html $shrinker): string
    {
        $body = stripos($content, '<body');
        $start = false === $body ? 0 : $body;
        $parts = preg_replace('~<!--(INT_SCRIPT\.[0-9a-f]{32})-->~', ' <b $1></b> ', substr($content, $start)) ?? '';

        return $shrinker->shrink(substr($content, 0, $start) . $parts);
    }
}
