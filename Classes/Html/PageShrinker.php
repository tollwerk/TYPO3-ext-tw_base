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

use Jkphl\HtmlShrink\Html;
use Jkphl\HtmlShrink\Sourceopt;
use Psr\Http\Message\ServerRequestInterface;
use Tollwerk\TwBase\Exception\UnexpectedValueException;
use TYPO3\CMS\Core\Attribute\AsAllowedCallable;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\TypoScript\FrontendTypoScript;
use TYPO3\CMS\Core\Utility\StringUtility;
use TYPO3\CMS\Frontend\Event\AfterCacheableContentIsGeneratedEvent;
use TYPO3\CMS\Frontend\Page\PageParts;

/**
 * Shrinks the HTML of a page before TYPO3 caches it, as config.tx_twbase.shrink of its TypoScript says
 *
 * TYPO3 renders the uncached parts of a page, such as a form, in each request, puts them in the place of comments and
 * has no event for them. Each part therefore gets a wrapper that shrinks it before TYPO3 inserts it.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */
final readonly class PageShrinker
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
     * Mark behind an uncached part while it is shrunk
     *
     * @var string
     */
    private const string END = '<end>';

    /**
     * Shrink a page before TYPO3 caches it
     *
     * The document decides, not its type: TypoScript can set the header with the type of a text file or a feed that
     * TYPO3 renders as a page, unknown to the event.
     *
     * @param AfterCacheableContentIsGeneratedEvent $event Event
     *
     * @return void
     *
     * @throws UnexpectedValueException If the TypoScript names an unknown way to shrink
     */
    #[AsEventListener('tollwerk/tw-base/shrink-page')]
    public function shrinkPage(AfterCacheableContentIsGeneratedEvent $event): void
    {
        $typoScript = $event->getRequest()->getAttribute('frontend.typoscript');
        $options = $typoScript instanceof FrontendTypoScript ? $typoScript->getConfigArray()['tx_twbase.'] ?? [] : [];
        $way = is_array($options) ? $options['shrink'] ?? '' : '';
        if (in_array($way, ['', '0'], true) || 1 !== preg_match('/\A\s*<!DOCTYPE html\b/i', $event->getContent())) {
            return;
        }

        $event->setContent($this->shrink($event->getContent(), ['shrink' => $way], $event->getRequest()));
    }

    /**
     * Shrink an uncached part, whose whitespace at both ends counts, as it stands within a text
     *
     * "sourceopt" removes whitespace at the end of a page and puts some in front of a script or a comment, so the part
     * is shrunk with a tag behind it and gets no space at its beginning that it did not have.
     *
     * @param string                 $content Content
     * @param array<mixed>           $conf    TypoScript with the way to shrink
     * @param ServerRequestInterface $request Request
     *
     * @return string Content
     *
     * @throws UnexpectedValueException If the TypoScript names an unknown way to shrink
     */
    #[AsAllowedCallable]
    public function shrinkPart(string $content, array $conf, ServerRequestInterface $request): string
    {
        $shrunk = substr($this->shrink($content . self::END, $conf, $request), 0, -strlen(self::END));

        return ltrim($content) === $content ? ltrim($shrunk) : $shrunk;
    }

    /**
     * Shrink HTML and see to it that the uncached parts it has placeholders for are shrunk, too
     *
     * The placeholders are tags in the meantime, because "sourceopt" puts a space in front of a comment.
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
            'html' => new Html(),
            'sourceopt' => new Sourceopt(),
            default => throw new UnexpectedValueException(
                'config.tx_twbase.shrink must be "html", "sourceopt" or 0',
                1797843001,
            ),
        };
        $content = preg_replace('~<!--(INT_SCRIPT\.[0-9a-f]{32})-->~', '<$1>', $content) ?? $content;
        $content = $shrinker->shrink($content);
        $content = preg_replace('~<(INT_SCRIPT\.[0-9a-f]{32})>~', '<!--$1-->', $content) ?? $content;
        $pageParts = $request->getAttributes()['frontend.page.parts'] ?? null;

        return $pageParts instanceof PageParts ? strtr($content, $this->wrap($pageParts, $content, $conf)) : $content;
    }

    /**
     * Wrap each uncached part the content has a placeholder for in one that shrinks it
     *
     * @param PageParts    $pageParts Parts of the page
     * @param string       $content   Content
     * @param array<mixed> $conf      TypoScript with the way to shrink
     *
     * @return array<string, string> Placeholder of the wrapper by placeholder of the part
     */
    private function wrap(PageParts $pageParts, string $content, array $conf): array
    {
        preg_match_all(self::PLACEHOLDER, $content, $matches);
        $wrappers = [];
        foreach ($pageParts->getNotCachedContentElementRegistry() as $part) {
            if (
                !is_array($part)
                || !isset($part['substKey'], $part['type'], $part['cObjData'], $part['conf'])
                || !in_array($part['type'], ['COA', 'FUNC'], true)
                || !in_array($part['substKey'], $matches[0] ?? [], true)
            ) {
                continue;
            }

            $key = 'INT_SCRIPT.' . md5(StringUtility::getUniqueId());
            $wrappers['<!--' . $part['substKey'] . '-->'] = '<!--' . $key . '-->';
            $pageParts->addNotCachedContentElement([
                'substKey' => $key,
                'type' => 'COA',
                'cObjData' => $part['cObjData'],
                'conf' => [
                    '10' => 'FUNC' === $part['type'] ? 'USER' : 'COA',
                    '10.' => $part['conf'],
                    'stdWrap.' => ['postUserFunc' => self::class . '->shrinkPart', 'postUserFunc.' => $conf],
                ],
            ]);
        }

        return $wrappers;
    }
}
