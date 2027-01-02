<?php

/**
 * Sources of an animation
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://github.com/tollwerk/TYPO3-ext-tw_base
 */

declare(strict_types=1);

namespace Tollwerk\TwBase\ViewHelpers\File;

use Override;
use RuntimeException;
use Tollwerk\TwBase\Exception\UnexpectedValueException;
use TYPO3\CMS\Core\Resource\File;

/**
 * Returns the sources of an animation, the smallest first
 *
 * An animated GIF plays by itself, cannot be stopped and is many times larger than a video. {base:file.animation(files:
 * animations, width: 1200)} gives the videos of lean-media for a GIF, once they are there, and a file that is a video
 * as it is; several files are the same animation in several formats. An animated SVG stays an image, optimized by SVGO
 * once the result is there. Each source has "uri", "type" and "bytes". Without a source, the page shows the still image
 * alone.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://github.com/tollwerk/TYPO3-ext-tw_base
 */
final class AnimationViewHelper extends AbstractMeasurementViewHelper
{
    /**
     * Register the arguments
     *
     * @return void
     */
    #[Override]
    public function initializeArguments(): void
    {
        $this->registerArgument('files', 'array', 'The animation, in one or several formats', false, []);
        $this->registerArgument('width', 'int', 'Largest width of the video of a GIF', true);
    }

    /**
     * Return the sources
     *
     * @return list<array{uri: string, type: string, bytes: integer}>
     *
     * @throws RuntimeException If the storage of a file cannot be found
     * @throws UnexpectedValueException Never, see OptimizedPicture::animation()
     */
    #[Override]
    public function render(): array
    {
        $sources = [];
        foreach ((array) ($this->arguments['files'] ?? []) as $value) {
            $file = $this->tagged($value);
            if (!$file instanceof File) {
                continue;
            }

            array_push($sources, ...$this->sources($file));
        }

        usort($sources, static fn(array $one, array $other): int => $one['bytes'] <=> $other['bytes']);

        return $sources;
    }

    /**
     * Sources of one file
     *
     * @param File $file File
     *
     * @return list<array{uri: string, type: string, bytes: integer}>
     *
     * @throws RuntimeException If the storage of the file cannot be found
     * @throws UnexpectedValueException Never, see OptimizedPicture::animation()
     */
    private function sources(File $file): array
    {
        if (strtolower($file->getExtension()) === 'gif') {
            return $this->optimized->animation($file, $this->intArgument('width') ?? 0);
        }

        $vector = strtolower($file->getExtension()) === 'svg';
        $type = $vector ? 'image/svg+xml' : $file->getMimeType();
        $uri = ($vector ? $this->optimized->vector($file) : null) ?? (string) $file->getPublicUrl();

        return ($uri !== '') && ($vector || str_starts_with($type, 'video/'))
            ? [['uri' => $uri, 'type' => $type, 'bytes' => $file->getSize()]]
            : [];
    }
}
