<?php

/**
 * Files among the arguments of a view helper
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */

declare(strict_types=1);

namespace Tollwerk\TwBase\ViewHelpers;

use Tollwerk\TwBase\Media\MediaService;
use TYPO3\CMS\Core\Cache\CacheDataCollector;
use TYPO3\CMS\Core\Cache\CacheTag;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\FileInterface;
use TYPO3\CMS\Core\Resource\FileReference;
use TYPO3\CMS\Extbase\Domain\Model\FileReference as ExtbaseFileReference;

/**
 * Files among the arguments of a view helper
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */
trait FileArguments
{
    use TypedArguments;

    /**
     * Register an argument that takes a file or a reference to one
     *
     * @param string $name        Name
     * @param string $description Description
     *
     * @return void
     */
    protected function registerFileArgument(string $name, string $description): void
    {
        $this->registerArgument($name, FileInterface::class . '|' . ExtbaseFileReference::class, $description, true);
    }

    /**
     * File or reference of a value, without the model of Extbase around it
     *
     * @param mixed $file File, reference or model of a reference
     *
     * @return FileInterface|null File or reference, or NULL if the value is none
     */
    protected function resource(mixed $file): ?FileInterface
    {
        $file = $file instanceof ExtbaseFileReference ? $file->getOriginalResource() : $file;

        return $file instanceof FileInterface ? $file : null;
    }

    /**
     * File of a value, behind any reference
     *
     * @param mixed $file File, reference or model of a reference
     *
     * @return File|null File, or NULL if the value is none
     */
    protected function original(mixed $file): ?File
    {
        $file = $this->resource($file);
        $file = $file instanceof FileReference ? $file->getOriginalFile() : $file;

        return $file instanceof File ? $file : null;
    }

    /**
     * Give the page the cache tag of a file, so that it renders again when a result of lean-media arrives
     *
     * @param File $file File
     *
     * @return void
     */
    protected function tag(File $file): void
    {
        $collector = $this->request()?->getAttribute('frontend.cache.collector');
        if (!($collector instanceof CacheDataCollector)) {
            return;
        }

        $collector->addCacheTags(new CacheTag(MediaService::TAG . $file->getUid()));
    }
}
