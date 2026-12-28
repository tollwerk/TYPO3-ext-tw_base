<?php

/**
 * Request of a website to lean-media for one file: crop, widths and preview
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

use JsonException;
use Tollwerk\TwBase\Exception\UnexpectedValueException;

/**
 * Request of a website to lean-media for one file: crop, widths and preview
 *
 * It becomes the recipe of lean-media. Its hash identifies the request in the table of results, so the same crop and
 * widths of a file are asked for once. The crop is relative to the image, as lean-media expects it, and lies inside
 * it; its name is the name of the crop variant, reduced to the letters lean-media allows in file names. An empty area
 * stands for the whole image.
 *
 * @phpstan-type Area array{x: float, y: float, width: float, height: float}
 * @phpstan-type Crop array{name: string, x: float, y: float, width: float, height: float}
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */
final readonly class MediaRequest
{
    /**
     * Name of the crop of the whole image
     *
     * @var string
     */
    public const string WHOLE = 'default';

    /**
     * The crop, relative to the image
     *
     * @var Crop
     */
    public array $crop;

    /**
     * Widths of the renditions, ascending and without repetition
     *
     * @var list<integer>
     */
    public array $widths;

    /**
     * Constructor
     *
     * @param string        $name    Name of the crop variant
     * @param Area|null     $area    Area relative to the image, or NULL for the whole image
     * @param list<integer> $widths  Widths
     * @param boolean       $preview Whether to draw a preview
     * @param float|null    $target  Quality target of photos, or NULL for the default of lean-media
     * @param integer|null  $video   Largest width of the video of an animated GIF, or NULL for no video
     *
     * @throws UnexpectedValueException If a width is not positive
     */
    public function __construct(
        string $name,
        ?array $area,
        array $widths,
        public bool $preview,
        public ?float $target = null,
        public ?int $video = null,
    ) {
        foreach ($widths as $width) {
            if ($width < 1) {
                throw new UnexpectedValueException('A width must be positive', 1797000004);
            }
        }

        $widths = array_values(array_unique($widths));
        sort($widths);
        $this->widths = $widths;
        $this->crop = self::crop($name, $area);
    }

    /**
     * Name of a crop as lean-media allows it: letters, digits, "-" and "_", at most 64 characters
     *
     * @param string $name Name of a crop variant
     *
     * @return string
     */
    public static function name(string $name): string
    {
        $name = (string) preg_replace('/[^A-Za-z0-9_-]+/', '-', $name);
        $name = substr(ltrim($name, '-_'), 0, 64);

        return ($name === '') ? self::WHOLE : $name;
    }

    /**
     * The recipe of lean-media
     *
     * Without a target of its own or a video, the recipe and its hash stay those of the default of lean-media.
     *
     * @return array{crops: list<Crop>, widths: list<integer>, preview: boolean, target?: float, video?: integer}
     */
    public function recipe(): array
    {
        return [
            'crops' => [$this->crop],
            'widths' => $this->widths,
            'preview' => $this->preview,
            ...(($this->target === null) ? [] : ['target' => $this->target]),
            ...(($this->video === null) ? [] : ['video' => $this->video]),
        ];
    }

    /**
     * The recipe as JSON
     *
     * @return string
     *
     * @throws JsonException Never, the recipe holds only numbers, booleans and short strings
     */
    public function json(): string
    {
        return json_encode($this->recipe(), JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);
    }

    /**
     * Hash that identifies the request
     *
     * @return string SHA-256 of the recipe as JSON
     *
     * @throws JsonException Never, see json()
     */
    public function hash(): string
    {
        return hash('sha256', $this->json());
    }

    /**
     * The crop inside the image
     *
     * Rounding can carry a value of the image cropper a little beyond the image, and lean-media refuses a crop that
     * leaves it. An area without width or height is the whole image.
     *
     * @param string    $name Name of the crop variant
     * @param Area|null $area Area relative to the image, or NULL for the whole image
     *
     * @return Crop
     */
    private static function crop(string $name, ?array $area): array
    {
        $x = min(1.0, max(0.0, $area['x'] ?? 0.0));
        $y = min(1.0, max(0.0, $area['y'] ?? 0.0));
        $width = min(1.0 - $x, max(0.0, $area['width'] ?? 0.0));
        $height = min(1.0 - $y, max(0.0, $area['height'] ?? 0.0));
        if (($area === null) || ($width <= 0.0) || ($height <= 0.0)) {
            return ['name' => self::WHOLE, 'x' => 0.0, 'y' => 0.0, 'width' => 1.0, 'height' => 1.0];
        }

        return ['name' => self::name($name), 'x' => $x, 'y' => $y, 'width' => $width, 'height' => $height];
    }
}
