<?php

/**
 * Results of lean-media that no page uses any more
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2027 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://github.com/tollwerk/TYPO3-ext-tw_base
 */

declare(strict_types=1);

namespace Tollwerk\TwBase\Media;

use Doctrine\DBAL\Exception as DatabaseException;
use Tollwerk\TwBase\Record\Field;

/**
 * Results of lean-media that no page uses any more
 *
 * Two kinds are certain. A row with another quality target than the configured one: every request carries the
 * configured target, so no page finds the row again. And a folder that no row names, as after an import of the table
 * from another instance, which adds files but removes none. Widths and crops that templates no longer ask for are not
 * among them, because only the pages know them.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2027 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://github.com/tollwerk/TYPO3-ext-tw_base
 */
final readonly class OutdatedMedia
{
    /**
     * Seconds of a day
     *
     * @var integer
     */
    private const int DAY = 86400;

    /**
     * Constructor
     *
     * @param MediaConfiguration $configuration Settings
     * @param MediaRepository    $repository    Results
     */
    public function __construct(private MediaConfiguration $configuration, private MediaRepository $repository) {}

    /**
     * Finished rows with another quality target than the configured one
     *
     * The video of an animation has no target and stays.
     *
     * @return list<array<string, mixed>>
     *
     * @throws DatabaseException If the database fails
     */
    public function rows(): array
    {
        $rows = [];
        foreach ($this->repository->requests() as $row) {
            $recipe = json_decode(Field::text($row, 'spec'), true);
            if (!\is_array($recipe) || isset($recipe['video']) || (Field::text($row, 'state') !== 'done')) {
                continue;
            }

            $target = $recipe['target'] ?? null;
            if ((is_numeric($target) ? (float) $target : null) === $this->configuration->target) {
                continue;
            }

            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * Folders of produced files that no row names
     *
     * The age counts from the arrival of a folder on this server, not from the date of its files: a transfer keeps
     * that date and may bring the files before the rows.
     *
     * @param integer $days Least age in days
     *
     * @return array<string, integer> Bytes of the files, by the absolute path of the folder
     *
     * @throws DatabaseException If the database fails
     */
    public function folders(int $days): array
    {
        $named = [];
        foreach ($this->repository->requests() as $row) {
            $named[Field::text($row, 'sha256') . '/' . Field::text($row, 'recipe')] = true;
        }

        $folders = [];
        $before = time() - ($days * self::DAY);
        $found = glob($this->configuration->path() . '/*/*/*', GLOB_ONLYDIR | GLOB_NOSORT);
        foreach (($found === false) ? [] : $found as $folder) {
            $sha256 = basename(\dirname($folder));
            $recipe = basename($folder);
            if (!MediaResult::isHash($sha256) || !MediaResult::isHash($recipe) || isset($named["$sha256/$recipe"])
                || (MediaResult::directory($this->configuration, $sha256, $recipe) !== $folder)
                || is_link($folder) || (filectime($folder) > $before)) {
                continue;
            }

            $folders[$folder] = self::bytes($folder);
        }

        ksort($folders);

        return $folders;
    }

    /**
     * Size of the files in a folder
     *
     * @param string $folder Absolute path
     *
     * @return integer Bytes
     */
    private static function bytes(string $folder): int
    {
        $files = glob($folder . '/*', GLOB_NOSORT);

        return array_sum(array_map(
            static fn(string $file): int => (int) filesize($file),
            ($files === false) ? [] : $files,
        ));
    }
}
