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
use Tollwerk\TwBase\Picture\OptimizedPicture;
use Tollwerk\TwBase\ViewHelpers\FileArguments;
use TYPO3\CMS\Core\Resource\File;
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
    use FileArguments;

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
        $this->registerFileArgument('file', 'File');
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
        $file = $this->original($file);
        if ($file instanceof File) {
            $this->tag($file);
        }

        return $file;
    }
}
