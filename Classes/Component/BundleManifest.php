<?php

/**
 * List of the bundles that the build of a website made
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */

declare(strict_types=1);

namespace Tollwerk\TwBase\Component;

use JsonException;
use Tollwerk\TwBase\Exception\UnexpectedValueException;

/**
 * List of the bundles that the build of a website made, a JSON file
 *
 * "styles" has the stylesheet for the whole website ("file") and those it replaces ("sources"), "modules" the name of
 * the bundle of each ES module, "bundles" each bundle by its name: a file with its "fetchpriority", or "code" for the
 * page itself with the files it imports ("imports"), and "files" the copy of each other file whose name has a checksum.
 * Every file is a path with "EXT:".
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */
final readonly class BundleManifest
{
    /**
     * Constructor
     *
     * @param array<string, list<string>>         $styleSheets Stylesheets that each stylesheet of the bundles replaces
     * @param array<string, string>               $modules     Names of the bundles by the specifier of a module
     * @param array<string, array<string, mixed>> $bundles     Bundles by their name
     * @param array<string, string>               $files       Files with a checksum in their name by their source
     */
    private function __construct(
        public array $styleSheets,
        private array $modules,
        private array $bundles,
        private array $files,
    ) {}

    /**
     * Read the list
     *
     * @param string $file Absolute path
     *
     * @return self
     *
     * @throws UnexpectedValueException If the file is no JSON
     */
    public static function fromFile(string $file): self
    {
        try {
            $data = json_decode((string) file_get_contents($file), true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new UnexpectedValueException(
                \sprintf('The list of bundles "%s" is no JSON', $file),
                1798329601,
                $exception,
            );
        }

        $styles = self::map(self::map($data)['styles'] ?? null);
        $styleSheets = [];
        foreach ([$styles, ...array_values(self::map($styles['apart'] ?? null))] as $bundle) {
            $bundle = self::map($bundle);
            if (!\is_string($bundle['file'] ?? null)) {
                continue;
            }

            $styleSheets[$bundle['file']] = array_values(self::strings($bundle['sources'] ?? null));
        }

        return new self(
            $styleSheets,
            self::strings(self::map($data)['modules'] ?? null),
            array_map(self::map(...), self::map(self::map($data)['bundles'] ?? null)),
            self::strings(self::map($data)['files'] ?? null),
        );
    }

    /**
     * Name of the bundle that has a module
     *
     * @param string $module Specifier of the module
     *
     * @return string|null Null if no bundle has it
     */
    public function bundle(string $module): ?string
    {
        return $this->modules[$module] ?? null;
    }

    /**
     * File of a bundle
     *
     * @param string $name Name of the bundle
     *
     * @return string|null Null if its code belongs into the page
     */
    public function file(string $name): ?string
    {
        return $this->text($name, 'file');
    }

    /**
     * Rank of the file of a bundle
     *
     * @param string $name Name of the bundle
     *
     * @return string "high" or "low"
     */
    public function fetchPriority(string $name): string
    {
        return $this->text($name, 'fetchpriority') ?? 'low';
    }

    /**
     * Code of a bundle for the page itself
     *
     * @param string $name Name of the bundle
     *
     * @return string
     */
    public function code(string $name): string
    {
        return $this->text($name, 'code') ?? '';
    }

    /**
     * Files that the code of a bundle imports by their path
     *
     * @param string $name Name of the bundle
     *
     * @return list<string>
     */
    public function imports(string $name): array
    {
        return array_values(self::strings($this->bundles[$name]['imports'] ?? null));
    }

    /**
     * Copy of a file whose name has a checksum
     *
     * @param string $source Path of the file
     *
     * @return string|null Null if there is none
     */
    public function copy(string $source): ?string
    {
        return $this->files[$source] ?? null;
    }

    /**
     * Text of a bundle
     *
     * @param string $name Name of the bundle
     * @param string $key  Key
     *
     * @return string|null Null if the bundle has none
     */
    private function text(string $name, string $key): ?string
    {
        $value = $this->bundles[$name][$key] ?? null;

        return \is_string($value) ? $value : null;
    }

    /**
     * A value with its keys as text, empty if it is no list
     *
     * @param mixed $value Value
     *
     * @return array<string, mixed>
     */
    private static function map(mixed $value): array
    {
        $map = [];
        foreach (\is_array($value) ? $value : [] as $key => $entry) {
            $map[(string) $key] = $entry;
        }

        return $map;
    }

    /**
     * The texts of a list
     *
     * @param mixed $value Value
     *
     * @return array<string, string>
     */
    private static function strings(mixed $value): array
    {
        return array_filter(self::map($value), \is_string(...));
    }
}
