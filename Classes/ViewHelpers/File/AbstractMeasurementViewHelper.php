<?php

/**
 * Base of the view helpers for measurements of a medium
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */

declare(strict_types=1);

namespace Tollwerk\TwBase\ViewHelpers\File;

use Override;
use Tollwerk\TwBase\Media\MediaService;
use Tollwerk\TwBase\Picture\OptimizedPicture;
use Tollwerk\TwBase\ViewHelpers\TypedArguments;
use TYPO3\CMS\Core\Cache\CacheDataCollector;
use TYPO3\CMS\Core\Cache\CacheTag;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\FileInterface;
use TYPO3\CMS\Core\Resource\FileReference;
use TYPO3\CMS\Extbase\Domain\Model\FileReference as ExtbaseFileReference;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;

/**
 * Base of the view helpers for what lean-media knows of a medium
 *
 * The page renders again when the result arrives, as it carries the cache tag of the file.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */
abstract class AbstractMeasurementViewHelper extends AbstractViewHelper
{
    use TypedArguments;

    /**
     * Constructor
     *
     * @param OptimizedPicture $optimized Results of lean-media
     */
    public function __construct(protected readonly OptimizedPicture $optimized) {}

    /**
     * Register the arguments
     *
     * @return void
     */
    #[Override]
    public function initializeArguments(): void
    {
        $this->registerArgument('file', FileInterface::class . '|' . ExtbaseFileReference::class, 'File', true);
    }

    /**
     * The file, whose cache tag the page carries from now on
     *
     * @return File|null File, or NULL if the argument is none
     */
    protected function file(): ?File
    {
        return $this->tagged($this->arguments['file'] ?? null);
    }

    /**
     * The file of a value, whose cache tag the page carries from now on
     *
     * @param mixed $file File or reference
     *
     * @return File|null File, or NULL if the value is none
     */
    protected function tagged(mixed $file): ?File
    {
        if ($file instanceof ExtbaseFileReference) {
            $file = $file->getOriginalResource();
        }

        if ($file instanceof FileReference) {
            $file = $file->getOriginalFile();
        }

        if (!$file instanceof File) {
            return null;
        }

        $collector = $this->request()?->getAttribute('frontend.cache.collector');
        if ($collector instanceof CacheDataCollector) {
            $collector->addCacheTags(new CacheTag(MediaService::TAG . $file->getUid()));
        }

        return $file;
    }
}
