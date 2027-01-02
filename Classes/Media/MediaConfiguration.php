<?php

/**
 * Settings of the connection to lean-media
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://github.com/tollwerk/TYPO3-ext-tw_base
 */

declare(strict_types=1);

namespace Tollwerk\TwBase\Media;

use TYPO3\CMS\Core\Core\Environment;

/**
 * Settings of the connection to lean-media
 *
 * The settings live in $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['tw_base']['leanMedia'], because they belong to the
 * instance, not to a site: "url", the address of the service; "token", the token of the website for a service that
 * shares no folder with it; "widths", the widths prepared for a file when it is
 * added; "preview", the switch for a preview of images; "build", the version of the website. A new version lets the
 * crawler check every page again, as templates may ask for other widths. Without an address the connection is off,
 * and images come from the image processing of TYPO3 alone. The produced files lie in the folder "media" of the
 * public folder.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://github.com/tollwerk/TYPO3-ext-tw_base
 */
final readonly class MediaConfiguration
{
    /**
     * Widths prepared for a file when it is added, the default descriptors of base:picture
     *
     * @var list<integer>
     */
    public const array DEFAULT_WIDTHS = [320, 640, 960, 1280, 1920];

    /**
     * Folder of the produced files below the public folder
     *
     * @var string
     */
    public const string FOLDER = 'media';

    /**
     * Address of lean-media, such as "http://lean-media:8080", or an empty string
     *
     * @var string
     */
    public string $url;

    /**
     * Token of the website, or an empty string if lean-media reads the files itself
     *
     * @var string
     */
    public string $token;

    /**
     * Widths prepared for a file when it is added
     *
     * @var list<integer>
     */
    public array $widths;

    /**
     * Whether images get a preview
     *
     * @var boolean
     */
    public bool $preview;

    /**
     * Quality target of photos as a score of SSIMULACRA 2, or NULL for the default of lean-media
     *
     * @var float|null
     */
    public ?float $target;

    /**
     * Version of the website, such as the commit of its image
     *
     * @var string
     */
    public string $build;

    /**
     * Constructor
     */
    public function __construct()
    {
        $configuration = $GLOBALS['TYPO3_CONF_VARS'] ?? null;
        $extensions = \is_array($configuration) ? ($configuration['EXTCONF'] ?? null) : null;
        $base = \is_array($extensions) ? ($extensions['tw_base'] ?? null) : null;
        $settings = \is_array($base) && \is_array($base['leanMedia'] ?? null) ? $base['leanMedia'] : [];

        $url = $settings['url'] ?? '';
        $this->url = \is_string($url) ? rtrim($url, '/') : '';
        $token = $settings['token'] ?? '';
        $this->token = \is_string($token) ? trim($token) : '';
        $widths = $settings['widths'] ?? self::DEFAULT_WIDTHS;
        $widths = array_map(static fn(mixed $width): int => \is_numeric($width) ? (int) $width : 0, (array) $widths);
        $this->widths = array_values(array_filter($widths, static fn(int $width): bool => $width > 0));
        $this->preview = (bool) ($settings['preview'] ?? true);
        $target = $settings['target'] ?? null;
        $this->target = \is_numeric($target) && ($target > 0) && ($target <= 100) ? (float) $target : null;
        $build = $settings['build'] ?? '';
        $this->build = \is_scalar($build) ? (string) $build : '';
    }

    /**
     * Version of everything that decides which media a page needs: the website and the settings
     *
     * @return string Hash
     */
    public function version(): string
    {
        return sha1(serialize([$this->build, $this->widths, $this->preview, $this->target]));
    }

    /**
     * Whether the connection is on
     *
     * @return boolean
     */
    public function isEnabled(): bool
    {
        return $this->url !== '';
    }

    /**
     * Absolute path of the folder of the produced files
     *
     * @return string
     */
    public function path(): string
    {
        return Environment::getPublicPath() . '/' . self::FOLDER;
    }
}
