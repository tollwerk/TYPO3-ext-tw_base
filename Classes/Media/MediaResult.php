<?php

/**
 * The files lean-media produced for one request, ready for the page
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */

declare(strict_types=1);

namespace Tollwerk\TwBase\Media;

use TYPO3\CMS\Core\Utility\PathUtility;

/**
 * The files lean-media produced for one request, ready for the page
 *
 * The data is the result of the info document of lean-media; see its specification. The files lie in the folder of
 * the produced files, below the hash of the medium and the hash of the recipe.
 *
 * @phpstan-type Encoding array{file: string, type: string, bytes: integer}
 * @phpstan-type Rendition array{width: integer, height: integer, fallback: Encoding, variants: list<Encoding>}
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */
final readonly class MediaResult
{
    /**
     * Media types of the formats of lean-media
     *
     * A GIF is missing: lean-media returns one only for an animation, whose place is a video that people start
     * themselves. The codecs let a browser skip a video it cannot play without loading it.
     *
     * @var array<string, string>
     */
    public const array TYPES = [
        'jxl' => 'image/jxl',
        'avif' => 'image/avif',
        'webp' => 'image/webp',
        'png8' => 'image/png',
        'png' => 'image/png',
        'jpeg' => 'image/jpeg',
        'av1' => 'video/mp4; codecs=av01.0.08M.10',
        'vp9' => 'video/webm; codecs=vp9',
    ];

    /**
     * Pattern of a file name as lean-media writes it, so that no name leaves the folder, hides as a dot file or runs
     * as a script, and none breaks a "srcset"; without the copy of an animated GIF, which no page shows
     *
     * @var string
     */
    private const string NAME = '/^[A-Za-z0-9][A-Za-z0-9_-]*\\.(jpg|png|webp|avif|jxl|svg|mp4|m4v|m4a|mov|webm)$/';

    /**
     * Constructor
     *
     * @param array<string, mixed> $data      Result of the info document
     * @param string               $directory Absolute path of the folder of its files
     */
    public function __construct(public array $data, public string $directory) {}

    /**
     * Folder of the files of a result
     *
     * @param MediaConfiguration $configuration Settings
     * @param string             $sha256        Hash of the medium
     * @param string             $recipe        Hash of the recipe in lean-media
     *
     * @return string Absolute path
     */
    public static function directory(MediaConfiguration $configuration, string $sha256, string $recipe): string
    {
        return $configuration->path() . '/' . substr($sha256, 0, 2) . '/' . $sha256 . '/' . $recipe;
    }

    /**
     * Whether a value is a hash as lean-media writes it: 64 hexadecimal digits in lower case
     *
     * @param string $value Value
     *
     * @return boolean
     */
    public static function isHash(string $value): bool
    {
        return preg_match('/^[0-9a-f]{64}$/', $value) === 1;
    }

    /**
     * Every file of the result with its size
     *
     * A file with a name lean-media does not write is left out.
     *
     * @param array<string, mixed> $data Result of the info document
     *
     * @return array<string, integer> Size in bytes by name, -1 if lean-media gave none
     */
    public static function files(array $data): array
    {
        $encodings = [];
        foreach ((array) ($data['renditions'] ?? []) as $rendition) {
            if (!\is_array($rendition)) {
                continue;
            }

            $encodings[] = $rendition['fallback'] ?? null;
            array_push($encodings, ...array_values((array) ($rendition['variants'] ?? [])));
        }

        array_push($encodings, ...self::videos($data));
        $encodings[] = $data['preview'] ?? null;
        $encodings[] = $data['vector'] ?? null;
        $encodings[] = $data['faststart'] ?? null;
        $files = [];
        foreach ($encodings as $encoding) {
            $file = \is_array($encoding) ? ($encoding['file'] ?? null) : null;
            if (!\is_string($file) || !self::isName($file)) {
                continue;
            }

            $files[$file] = \is_int($encoding['bytes'] ?? null) ? $encoding['bytes'] : -1;
        }

        return $files;
    }

    /**
     * Whether a file lies in the folder with its size
     *
     * @param string  $file  Name
     * @param integer $bytes Size, -1 if unknown
     *
     * @return boolean
     */
    public function has(string $file, int $bytes): bool
    {
        $path = $this->path($file);
        clearstatcache(true, $path);

        return is_file($path) && (($bytes < 0) || (filesize($path) === $bytes));
    }

    /**
     * Whether every file of the result lies in the folder; the file with the index of a video in front replaced the
     * original and is no part of it
     *
     * @return boolean
     */
    public function isComplete(): bool
    {
        $faststart = $this->faststart();
        $present = fn(int $bytes, string $file): bool => ($file === $faststart) || $this->has($file, $bytes);

        return array_all(self::files($this->data), $present);
    }

    /**
     * Absolute path of a file
     *
     * @param string $file Name
     *
     * @return string
     */
    public function path(string $file): string
    {
        return $this->directory . '/' . basename($file);
    }

    /**
     * Address of a file on the website
     *
     * @param string $file Name
     *
     * @return string
     */
    public function url(string $file): string
    {
        return PathUtility::getAbsoluteWebPath($this->path($file));
    }

    /**
     * Renditions of a crop up to a width, the narrowest first
     *
     * @param string  $crop     Name of the crop
     * @param integer $maxWidth Largest width
     *
     * @return list<Rendition>
     */
    public function renditions(string $crop, int $maxWidth): array
    {
        $renditions = [];
        foreach ((array) ($this->data['renditions'] ?? []) as $rendition) {
            if (!\is_array($rendition) || (($rendition['crop'] ?? null) !== $crop)) {
                continue;
            }

            $width = \is_int($rendition['width'] ?? null) ? $rendition['width'] : 0;
            $height = \is_int($rendition['height'] ?? null) ? $rendition['height'] : 0;
            $fallback = self::encoding($rendition['fallback'] ?? null);
            if (($width < 1) || ($width > $maxWidth) || ($height < 1) || ($fallback === null)) {
                continue;
            }

            $variants = array_values(array_filter(
                array_map(self::encoding(...), (array) ($rendition['variants'] ?? [])),
                static fn(?array $variant): bool => $variant !== null,
            ));
            $renditions[$width] = [
                'width' => $width,
                'height' => $height,
                'fallback' => $fallback,
                'variants' => $variants,
            ];
        }

        ksort($renditions);

        return array_values($renditions);
    }

    /**
     * Sources of a picture: for each media type besides the fallback a file for every width, the most economical
     * type first
     *
     * A browser picks a single source and chooses among its widths alone. lean-media keeps a variant only if it is
     * smaller than the fallback, so a type can miss a width; there the source names the fallback of the width, which
     * every browser shows. The types follow their average share of the bytes of the fallback over all widths.
     *
     * @param list<Rendition> $renditions Renditions
     *
     * @return array<string, array<integer, string>> Names of files by width, by media type
     */
    public static function sources(array $renditions): array
    {
        $variants = [];
        foreach ($renditions as $rendition) {
            foreach ($rendition['variants'] as $variant) {
                $variants[$variant['type']][$rendition['width']] ??= $variant;
            }
        }

        $sources = [];
        $shares = [];
        foreach ($variants as $type => $byWidth) {
            foreach ($renditions as $rendition) {
                $file = $byWidth[$rendition['width']] ?? $rendition['fallback'];
                $sources[$type][$rendition['width']] = $file['file'];
                $shares[$type][] = $file['bytes'] / max(1, $rendition['fallback']['bytes']);
            }
        }

        $average = array_map(static fn(array $values): float => array_sum($values) / \count($values), $shares);
        $order = static fn(string $one, string $other): int => ($average[$one] ?? 1) <=> ($average[$other] ?? 1);
        uksort($sources, $order);

        return $sources;
    }

    /**
     * Videos of an animated GIF, the smallest first
     *
     * @return list<Encoding>
     */
    public function animation(): array
    {
        return array_values(array_filter(
            array_map(self::encoding(...), self::videos($this->data)),
            static fn(?array $video): bool => $video !== null,
        ));
    }

    /**
     * Name of the preview, if there is one
     *
     * @return string|null Name, or NULL without a preview
     */
    public function preview(): ?string
    {
        return $this->file('preview');
    }

    /**
     * Name of the optimized vector graphic, if there is one
     *
     * @return string|null Name, or NULL for a raster image or a medium
     */
    public function vector(): ?string
    {
        return $this->file('vector');
    }

    /**
     * Width and height of the medium, as lean-media measured them
     *
     * @return array{width: integer, height: integer}|null Size, or NULL if lean-media measured none
     */
    public function size(): ?array
    {
        $size = $this->data['size'] ?? null;
        $width = \is_array($size) ? ($size['width'] ?? null) : null;
        $height = \is_array($size) ? ($size['height'] ?? null) : null;

        return (\is_int($width) && \is_int($height) && ($width > 0) && ($height > 0))
            ? ['width' => $width, 'height' => $height]
            : null;
    }

    /**
     * Duration of the medium, as lean-media measured it
     *
     * @return float|null Seconds, or NULL if lean-media measured none
     */
    public function duration(): ?float
    {
        $duration = $this->data['duration'] ?? null;

        return (is_numeric($duration) && ($duration > 0)) ? (float) $duration : null;
    }

    /**
     * Name of the file with the index in front, if lean-media wrote one
     *
     * @return string|null Name, or NULL if the index was in front already
     */
    public function faststart(): ?string
    {
        return $this->file('faststart');
    }

    /**
     * Encodings of the video of an animated GIF
     *
     * @param array<string, mixed> $data Result of the info document
     *
     * @return list<mixed>
     */
    private static function videos(array $data): array
    {
        $video = $data['video'] ?? null;

        return array_values((array) (\is_array($video) ? ($video['variants'] ?? []) : []));
    }

    /**
     * A produced file with its media type
     *
     * @param mixed $encoding Encoding of the result
     *
     * @return Encoding|null File, or NULL if it is incomplete or of an unknown type
     */
    private static function encoding(mixed $encoding): ?array
    {
        if (!\is_array($encoding)) {
            return null;
        }

        $file = $encoding['file'] ?? null;
        $type = self::TYPES[\is_string($encoding['format'] ?? null) ? $encoding['format'] : ''] ?? null;
        $bytes = $encoding['bytes'] ?? null;
        if (!\is_string($file) || !self::isName($file) || ($type === null) || !\is_int($bytes)) {
            return null;
        }

        return ['file' => $file, 'type' => $type, 'bytes' => $bytes];
    }

    /**
     * Name of a single file of the result
     *
     * @param string $key Key in the result
     *
     * @return string|null Name, or NULL if the result has no such file
     */
    private function file(string $key): ?string
    {
        $encoding = $this->data[$key] ?? null;
        $file = \is_array($encoding) ? ($encoding['file'] ?? null) : null;

        return \is_string($file) && self::isName($file) ? $file : null;
    }

    /**
     * Whether a file name is one lean-media writes
     *
     * @param string $file Name
     *
     * @return boolean
     */
    private static function isName(string $file): bool
    {
        return preg_match(self::NAME, $file) === 1;
    }
}
