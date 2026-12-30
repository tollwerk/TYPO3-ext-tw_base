<?php

/**
 * Starts the heading levels over once a page is rendered
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */

declare(strict_types=1);

namespace Tollwerk\TwBase\Heading\EventListener;

use Override;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Tollwerk\TwBase\Heading\HeadingContextManager;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Frontend\Event\AfterCacheableContentIsGeneratedEvent;
use TYPO3\CMS\Frontend\Event\BeforePageIsResolvedEvent;
use TYPO3\CMS\Frontend\Page\PageParts;

/**
 * Starts the heading levels over before and after a page is rendered
 *
 * One process can render several pages, such as subrequests or tests. An error page can even be rendered while
 * another page is, such as for a record that is not found, and must not continue its levels.
 *
 * What renders after the page are its uncached parts. For a page from the cache, no event tells that they are next, so
 * a middleware looks at the page.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */
#[AsEventListener('tw-base/reset-heading-context-before', event: BeforePageIsResolvedEvent::class)]
final readonly class ResetHeadingContext implements MiddlewareInterface
{
    /**
     * Constructor
     *
     * @param HeadingContextManager $headingContextManager Heading levels
     */
    public function __construct(private HeadingContextManager $headingContextManager) {}

    /**
     * Start the heading levels over
     *
     * @return void
     */
    public function __invoke(): void
    {
        $this->headingContextManager->reset();
    }

    /**
     * Start the heading levels over for the uncached parts of a page that has just been rendered
     *
     * @return void
     */
    #[AsEventListener('tw-base/reset-heading-context', event: AfterCacheableContentIsGeneratedEvent::class)]
    public function startUncachedParts(): void
    {
        $this->headingContextManager->startUncachedParts();
    }

    /**
     * Start the heading levels over for the uncached parts of a page from the cache
     *
     * @param ServerRequestInterface  $request Request
     * @param RequestHandlerInterface $handler Handler
     *
     * @return ResponseInterface
     */
    #[Override]
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $pageParts = $request->getAttributes()['frontend.page.parts'] ?? null;
        if ($pageParts instanceof PageParts && $pageParts->hasPageContentBeenLoadedFromCache()) {
            $this->headingContextManager->startUncachedParts();
        }

        return $handler->handle($request);
    }
}
