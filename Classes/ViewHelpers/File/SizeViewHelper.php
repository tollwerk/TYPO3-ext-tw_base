<?php

/**
 * Returns the width and height of a medium, as lean-media measured them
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
 * Returns the width and height of a medium, as lean-media measured them
 *
 * TYPO3 knows the size of an image, not that of a video: {base:file.size(file: video)} gives it as {width, height}
 * once lean-media has analyzed the file, and NULL until then. The page renders again when the result arrives.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */
final class SizeViewHelper extends AbstractViewHelper
{
    use TypedArguments;

    /**
     * Constructor
     *
     * @param OptimizedPicture $optimized Results of lean-media
     */
    public function __construct(private readonly OptimizedPicture $optimized) {}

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
     * Return the size
     *
     * @return array{width: integer, height: integer}|null Size, or NULL if lean-media has not measured the file
     */
    #[Override]
    public function render(): ?array
    {
        $file = $this->arguments['file'] ?? null;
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

        return $this->optimized->size($file);
    }
}
