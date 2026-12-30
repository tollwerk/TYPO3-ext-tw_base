<?php

/**
 * The files of a breakpoint from the result of lean-media
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */

declare(strict_types=1);

namespace Tollwerk\TwBase\Picture;

use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;
use Tollwerk\TwBase\Exception\UnexpectedValueException;
use Tollwerk\TwBase\Exception\ViewHelperException;
use Tollwerk\TwBase\Media\MediaRequest;
use Tollwerk\TwBase\Media\MediaResult;
use Tollwerk\TwBase\Media\MediaService;
use Tollwerk\TwBase\Media\Preview;
use TYPO3\CMS\Core\Html\Srcset\WidthSrcsetCandidate;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\FileInterface;

/**
 * The files of a breakpoint from the result of lean-media
 *
 * The result of the file for the crop and the widths of the breakpoint: a source for each format that is smaller than
 * the optimized original, the most economical first, and the optimized original as fallback. Only the image of a
 * picture asks for a preview and carries it, so a breakpoint shows the preview of the image's crop, as on the former
 * website. Without a result the request goes into the queue, and TYPO3 renders
 * the breakpoint; a failure of the database or the queue goes into the log and costs the page only the optimized
 * files.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */
final readonly class OptimizedPicture
{
    /**
     * Constructor
     *
     * @param MediaService    $media  Results of lean-media
     * @param LoggerInterface $logger Log
     */
    public function __construct(private MediaService $media, private LoggerInterface $logger) {}

    /**
     * Whether a file is missing, deleted or in a storage that is offline, so that no picture shows it
     *
     * @param File $file File of the image
     *
     * @return boolean
     *
     * @throws RuntimeException If the storage of the file cannot be found
     */
    public function isUnavailable(File $file): bool
    {
        return $file->isMissing() || $file->isDeleted() || !$file->getStorage()->isOnline();
    }

    /**
     * The files of a breakpoint
     *
     * @param File          $file       File of the image
     * @param FileInterface $image      Image, possibly a reference with crop variants
     * @param Breakpoint    $breakpoint Breakpoint
     * @param boolean       $preview    Whether the image wants a preview, as the image of a picture does
     *
     * @return PictureSources|null Files, or NULL if there is no result yet or the descriptors name pixel densities
     *
     * @throws ViewHelperException If the descriptors are invalid
     */
    public function sources(
        File $file,
        FileInterface $image,
        Breakpoint $breakpoint,
        bool $preview = true,
    ): ?PictureSources {
        $request = $this->request($image, $breakpoint, $preview && ($breakpoint->media === null));
        $result = ($request instanceof MediaRequest) ? $this->result($file, $request) : null;
        $renditions = ($request instanceof MediaRequest)
            ? ($result?->renditions($request->crop['name'], max([0, ...$request->widths])) ?? [])
            : [];
        $largest = end($renditions);
        if (!$result instanceof MediaResult || ($largest === false)) {
            return null;
        }

        $sources = [];
        foreach (MediaResult::sources($renditions) as $type => $files) {
            $sources[$type] = self::candidates($result, $files);
        }

        $fallbacks = [];
        foreach ($renditions as $rendition) {
            $fallbacks[$rendition['width']] = $rendition['fallback']['file'];
        }

        $preview = $request->preview ? $result->preview() : null;
        // A preview larger than the limit is no preview of lean-media, so the rest stays unread
        $markup = ($preview === null)
            ? false
            : file_get_contents($result->path($preview), false, null, 0, Preview::MAX_BYTES + 1);

        return new PictureSources(
            $sources,
            $result->url($largest['fallback']['file']),
            self::candidates($result, $fallbacks),
            $largest['width'],
            $largest['height'],
            \is_string($markup) ? Preview::markup($markup) : null,
        );
    }

    /**
     * Address of the vector graphic optimized by SVGO
     *
     * @param File $file File of the graphic
     *
     * @return string|null Address, or NULL if there is no result yet
     */
    public function vector(File $file): ?string
    {
        $result = $this->defaultResult($file);
        $vector = $result?->vector();

        return ($vector === null) ? null : $result?->url($vector);
    }

    /**
     * Address of the widest file of the whole image, prepared for every image without a request of a page
     *
     * @param File    $file  File of the image
     * @param integer $width Largest width, as the result may hold wider files that a page asked for
     *
     * @return string|null Address, or NULL if there is no result yet
     */
    public function whole(File $file, int $width): ?string
    {
        $result = $this->defaultResult($file);
        $renditions = $result?->renditions(MediaRequest::WHOLE, $width) ?? [];
        $largest = end($renditions);

        return ($largest === false) ? null : $result?->url($largest['fallback']['file']);
    }

    /**
     * Width and height of a medium, such as a video, as lean-media measured them
     *
     * @param File $file File of the medium
     *
     * @return array{width: integer, height: integer}|null Size, or NULL if there is no result yet
     */
    public function size(File $file): ?array
    {
        return $this->defaultResult($file)?->size();
    }

    /**
     * Duration of a video or audio, as lean-media measured it
     *
     * @param File $file File of the medium
     *
     * @return float|null Seconds, or NULL if there is no result yet
     */
    public function duration(File $file): ?float
    {
        return $this->defaultResult($file)?->duration();
    }

    /**
     * Videos of an animated GIF, the smallest first
     *
     * @param File    $file  File of the GIF
     * @param integer $width Largest width
     *
     * @return list<array{uri: string, type: string, bytes: integer}> Videos, empty if there is no result yet
     *
     * @throws UnexpectedValueException Never, see MediaService::animationRequest()
     */
    public function animation(File $file, int $width): array
    {
        $result = $this->result($file, $this->media->animationRequest($width));

        return ($result instanceof MediaResult) ? array_map(static fn(array $video): array => [
            'uri' => $result->url($video['file']),
            'type' => $video['type'],
            'bytes' => $video['bytes'],
        ], $result->animation()) : [];
    }

    /**
     * The request of a breakpoint
     *
     * @param FileInterface $image      Image, possibly a reference with crop variants
     * @param Breakpoint    $breakpoint Breakpoint
     * @param boolean       $preview    Whether the request asks for a preview
     *
     * @return MediaRequest|null Request, or NULL if lean-media cannot prepare the descriptors
     *
     * @throws ViewHelperException If the descriptors are invalid
     */
    private function request(FileInterface $image, Breakpoint $breakpoint, bool $preview): ?MediaRequest
    {
        $widths = [];
        foreach ($breakpoint->descriptors()->getCandidates() as $candidate) {
            if (!$candidate instanceof WidthSrcsetCandidate) {
                // lean-media prepares widths, not pixel densities
                return null;
            }

            $widths[] = $candidate->getCalculatedWidth();
        }

        $area = $breakpoint->area($image);
        try {
            return ($widths === []) ? null : $this->media->request($breakpoint->cropVariant, $area->isEmpty() ? null : [
                'x' => $area->getOffsetLeft(),
                'y' => $area->getOffsetTop(),
                'width' => $area->getWidth(),
                'height' => $area->getHeight(),
            ], $widths, $preview);
        } catch (UnexpectedValueException) {
            // A descriptor of 0w: TYPO3 handles it
            return null;
        }
    }

    /**
     * The result of lean-media for a file and the default request, queued if it is missing
     *
     * @param File $file File
     *
     * @return MediaResult|null Result, or NULL if there is none yet
     */
    private function defaultResult(File $file): ?MediaResult
    {
        try {
            $request = $this->media->defaultRequest();
        } catch (UnexpectedValueException $exception) {
            $this->logger->error('lean-media: no result for {file}: {error}', [
                'file' => $file->getIdentifier(),
                'error' => $exception->getMessage(),
            ]);

            return null;
        }

        return $this->result($file, $request);
    }

    /**
     * The result of lean-media for a file and a request, queued if it is missing
     *
     * @param File         $file    File
     * @param MediaRequest $request Request
     *
     * @return MediaResult|null Result, or NULL if there is none yet
     */
    private function result(File $file, MediaRequest $request): ?MediaResult
    {
        try {
            return $this->media->result($file, $request);
        } catch (Throwable $exception) {
            $this->logger->error('lean-media: no result for {file}: {error}', [
                'file' => $file->getIdentifier(),
                'error' => $exception->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * Candidates of a srcset attribute from files of a result
     *
     * @param MediaResult            $result Result
     * @param array<integer, string> $files  Names of files by width
     *
     * @return string
     */
    private static function candidates(MediaResult $result, array $files): string
    {
        $candidates = [];
        foreach ($files as $width => $name) {
            $candidates[] = $result->url($name) . ' ' . $width . 'w';
        }

        return implode(', ', $candidates);
    }
}
