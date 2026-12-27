<?php

/**
 * Tells the crawler about the pages TYPO3 renders
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */

declare(strict_types=1);

namespace Tollwerk\TwBase\Media\EventListener;

use InvalidArgumentException;
use Psr\Log\LoggerInterface;
use Throwable;
use Tollwerk\TwBase\Media\MediaConfiguration;
use Tollwerk\TwBase\Media\Page\PageCollection;
use Tollwerk\TwBase\Media\Page\PageRegister;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Cache\CacheDataCollector;
use TYPO3\CMS\Core\Cache\CacheTag;
use TYPO3\CMS\Core\Routing\PageArguments;
use TYPO3\CMS\Frontend\Event\AfterCacheableContentIsGeneratedEvent;
use TYPO3\CMS\Frontend\Page\PageInformation;

/**
 * Tells the crawler about the pages TYPO3 renders
 *
 * A page rendered for a visitor joins the register, so that the crawler also finds pages no link and no sitemap
 * names, except for one with arguments: its address may carry a personal key, such as a link of a mail that confirms
 * something. A failure goes into the log and never costs the visitor the page. A page rendered for the crawler hands
 * over its cache tags, by which a change opens it again.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */
final readonly class RememberPage
{
    /**
     * Constructor
     *
     * @param MediaConfiguration $configuration Settings
     * @param PageRegister       $register      Pages
     * @param LoggerInterface    $logger        Log
     */
    public function __construct(
        private MediaConfiguration $configuration,
        private PageRegister $register,
        private LoggerInterface $logger,
    ) {}

    /**
     * Take the tags of the page, or add the page to the register
     *
     * @param AfterCacheableContentIsGeneratedEvent $event Event
     *
     * @return void
     *
     * @throws InvalidArgumentException Never, the parts of the address are valid
     */
    #[AsEventListener('tw-base/media-page')]
    public function __invoke(AfterCacheableContentIsGeneratedEvent $event): void
    {
        $request = $event->getRequest();
        $page = $request->getAttribute('frontend.page.information');
        $collection = PageCollection::of($request);
        if ($collection instanceof PageCollection) {
            $collector = $request->getAttribute('frontend.cache.collector');
            $tags = ($collector instanceof CacheDataCollector) ? $collector->getCacheTags() : [];
            $collection->tags = [
                ...array_values(array_map(static fn(CacheTag $tag): string => $tag->name, $tags)),
                // TYPO3 adds these only when it writes the page into its cache
                ...(($page instanceof PageInformation)
                    ? ['pageId_' . $page->getId(), 'pageId_' . $page->getContentFromPid()]
                    : []),
            ];

            return;
        }

        $arguments = $request->getAttribute('routing');
        if (!$this->configuration->isEnabled() || !$event->isCachingEnabled()
            || !($arguments instanceof PageArguments) || ($arguments->getPageType() !== '0')
            || ($arguments->getRouteArguments() !== []) || isset($arguments->getQueryArguments()['cHash'])) {
            return;
        }

        // Without parameters, which may name a person; the log gets no more than the register
        $url = (string) $request->getUri()->withUserInfo('')->withFragment('')->withQuery('');
        try {
            $this->register->add($url, true);
        } catch (Throwable $exception) {
            $this->logger->error('The crawler does not learn about {url}: {error}', [
                'url' => $url,
                'error' => $exception->getMessage(),
            ]);
        }
    }
}
