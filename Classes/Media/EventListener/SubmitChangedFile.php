<?php

/**
 * Queues a file for lean-media when it is added or its content changes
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

use Doctrine\DBAL\Exception as DatabaseException;
use JsonException;
use RuntimeException;
use Symfony\Component\Messenger\Exception\ExceptionInterface as MessengerException;
use Tollwerk\TwBase\Exception\UnexpectedValueException;
use Tollwerk\TwBase\Media\MediaService;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Cache\Exception\NoSuchCacheGroupException;
use TYPO3\CMS\Core\Resource\Event\AfterFileAddedEvent;
use TYPO3\CMS\Core\Resource\Event\AfterFileContentsSetEvent;
use TYPO3\CMS\Core\Resource\Event\AfterFileReplacedEvent;
use TYPO3\CMS\Core\Resource\File;

/**
 * Queues a file for lean-media when it is added or its content changes
 *
 * The request covers the whole file in the widths prepared for every file, so most pages find its files ready; other
 * crops and widths follow when a page first asks for them. A new content drops the results of the former one with
 * their files.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */
final readonly class SubmitChangedFile
{
    /**
     * Constructor
     *
     * @param MediaService $media Results of lean-media
     */
    public function __construct(private MediaService $media) {}

    /**
     * Queue a file that was added, replaced or written
     *
     * @param AfterFileAddedEvent|AfterFileReplacedEvent|AfterFileContentsSetEvent $event Event
     *
     * @return void
     *
     * @throws DatabaseException If the database fails
     * @throws JsonException Never, see MediaRequest::json()
     * @throws MessengerException If the message cannot be queued
     * @throws NoSuchCacheGroupException Never, the group of the pages always exists
     * @throws RuntimeException If the storage of the file cannot be found
     * @throws UnexpectedValueException If a configured width is not positive
     */
    #[AsEventListener('tw-base/media-added', event: AfterFileAddedEvent::class)]
    #[AsEventListener('tw-base/media-replaced', event: AfterFileReplacedEvent::class)]
    #[AsEventListener('tw-base/media-contents-set', event: AfterFileContentsSetEvent::class)]
    public function __invoke(AfterFileAddedEvent|AfterFileReplacedEvent|AfterFileContentsSetEvent $event): void
    {
        $file = $event->getFile();
        if (!($file instanceof File)) {
            return;
        }

        if (!($event instanceof AfterFileAddedEvent)) {
            $this->media->forget($file, false);
        }

        $this->media->submit($file, $this->media->defaultRequest());
    }
}
