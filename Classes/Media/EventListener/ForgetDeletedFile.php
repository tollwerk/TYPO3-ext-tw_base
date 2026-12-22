<?php

/**
 * Removes the results of a deleted file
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
use RuntimeException;
use Tollwerk\TwBase\Media\MediaService;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Cache\Exception\NoSuchCacheGroupException;
use TYPO3\CMS\Core\Resource\Event\AfterFileDeletedEvent;
use TYPO3\CMS\Core\Resource\File;

/**
 * Removes the results of a deleted file
 *
 * The rows go, and with them the produced files no other file uses: a deleted image leaves no public copy behind.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */
final readonly class ForgetDeletedFile
{
    /**
     * Constructor
     *
     * @param MediaService $media Results of lean-media
     */
    public function __construct(private MediaService $media) {}

    /**
     * Remove the results of a deleted file
     *
     * @param AfterFileDeletedEvent $event Event
     *
     * @return void
     *
     * @throws DatabaseException If the database fails
     * @throws NoSuchCacheGroupException Never, the group of the pages always exists
     * @throws RuntimeException If a folder of produced files cannot be removed
     */
    #[AsEventListener('tw-base/media-deleted')]
    public function __invoke(AfterFileDeletedEvent $event): void
    {
        $file = $event->getFile();
        if (!($file instanceof File)) {
            return;
        }

        $this->media->forget($file, true);
    }
}
