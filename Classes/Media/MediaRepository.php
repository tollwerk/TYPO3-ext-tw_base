<?php

/**
 * Results of lean-media in the database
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

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Exception as DatabaseException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\ParameterType;
use JsonException;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;

/**
 * Results of lean-media in the database
 *
 * One row for each file, content and request. The hash of the content is the SHA-1 that TYPO3 keeps for a file, so a
 * replaced file gets new rows, and the old ones stay for files that still link to them until they are cleaned up.
 *
 * States: "queued" until lean-media has the job, "running" while it works on it, "done" with the result and the
 * files in the folder, "failed" with an error.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */
final readonly class MediaRepository
{
    /**
     * Table
     *
     * @var string
     */
    public const string TABLE = 'tx_twbase_media';

    /**
     * Constructor
     *
     * @param ConnectionPool $connections Database connections
     */
    public function __construct(private ConnectionPool $connections) {}

    /**
     * The row of a file, its content and a request
     *
     * @param integer $file    Identifier of the file
     * @param string  $sha1    SHA-1 of its content
     * @param string  $request Hash of the request
     *
     * @return array<string, mixed>|null
     *
     * @throws DatabaseException If the database fails
     */
    public function find(int $file, string $sha1, string $request): ?array
    {
        $criteria = ['file' => $file, 'sha1' => $sha1, 'request' => $request];
        $row = $this->connection()->select(['*'], self::TABLE, $criteria)->fetchAssociative();

        return ($row === false) ? null : $row;
    }

    /**
     * A row by its identifier
     *
     * @param integer $uid Identifier
     *
     * @return array<string, mixed>|null
     *
     * @throws DatabaseException If the database fails
     */
    public function byUid(int $uid): ?array
    {
        $row = $this->connection()->select(['*'], self::TABLE, ['uid' => $uid])->fetchAssociative();

        return ($row === false) ? null : $row;
    }

    /**
     * Add a queued row
     *
     * @param integer      $file    Identifier of the file
     * @param string       $sha1    SHA-1 of its content
     * @param MediaRequest $request Request
     *
     * @return integer|null Identifier of the row, or NULL if the row exists already
     *
     * @throws DatabaseException If the database fails
     * @throws JsonException Never, see MediaRequest::json()
     */
    public function add(int $file, string $sha1, MediaRequest $request): ?int
    {
        try {
            $this->connection()->insert(self::TABLE, [
                'file' => $file,
                'sha1' => $sha1,
                'request' => $request->hash(),
                'spec' => $request->json(),
                'state' => 'queued',
                'tstamp' => time(),
            ]);
        } catch (UniqueConstraintViolationException) {
            // Another request added it at the same time
            return null;
        }

        return (int) $this->connection()->lastInsertId();
    }

    /**
     * Remove the failed rows, so that their files are submitted again
     *
     * @return integer Number of rows removed
     *
     * @throws DatabaseException If the database fails
     */
    public function removeFailed(): int
    {
        return $this->connection()->delete(self::TABLE, ['state' => 'failed']);
    }

    /**
     * Unfinished rows that no step changed for a while, as after a message that got lost
     *
     * @param integer $seconds Age of the last change in seconds
     *
     * @return list<integer> Identifiers of the rows
     *
     * @throws DatabaseException If the database fails
     */
    public function stale(int $seconds): array
    {
        $query = $this->connection()->createQueryBuilder();
        $states = $query->createNamedParameter(['queued', 'running'], ArrayParameterType::STRING);
        $before = $query->createNamedParameter(time() - $seconds, ParameterType::INTEGER);
        $uids = $query->select('uid')->from(self::TABLE)
            ->where($query->expr()->in('state', $states), $query->expr()->lt('tstamp', $before))
            ->executeQuery()->fetchFirstColumn();

        return array_values(array_map(intval(...), array_filter($uids, is_numeric(...))));
    }

    /**
     * A finished row with a content and a recipe of lean-media
     *
     * @param string $sha256 Hash of the content
     * @param string $recipe Hash of the recipe in lean-media
     *
     * @return array<string, mixed>|null Row, or NULL if there is none
     *
     * @throws DatabaseException If the database fails
     */
    public function done(string $sha256, string $recipe): ?array
    {
        $row = $this->connection()
            ->select(['*'], self::TABLE, ['sha256' => $sha256, 'recipe' => $recipe, 'state' => 'done'], [], [], 1)
            ->fetchAssociative();

        return \is_array($row) ? $row : null;
    }

    /**
     * Rows of a file
     *
     * @param integer $file Identifier of the file
     *
     * @return list<array<string, mixed>>
     *
     * @throws DatabaseException If the database fails
     */
    public function ofFile(int $file): array
    {
        return array_values($this->connection()->select(['*'], self::TABLE, ['file' => $file])->fetchAllAssociative());
    }

    /**
     * Number of rows whose files lie in the same folder: the same content and the same recipe of lean-media
     *
     * @param string $sha256 Hash of the content
     * @param string $recipe Hash of the recipe in lean-media
     *
     * @return integer
     *
     * @throws DatabaseException If the database fails
     */
    public function sharing(string $sha256, string $recipe): int
    {
        return $this->connection()->count('*', self::TABLE, ['sha256' => $sha256, 'recipe' => $recipe]);
    }

    /**
     * Remove a row
     *
     * @param integer $uid Identifier
     *
     * @return void
     *
     * @throws DatabaseException If the database fails
     */
    public function remove(int $uid): void
    {
        $this->connection()->delete(self::TABLE, ['uid' => $uid]);
    }

    /**
     * Change a row
     *
     * @param integer              $uid    Identifier
     * @param array<string, mixed> $fields Fields and their values
     *
     * @return void
     *
     * @throws DatabaseException If the database fails
     */
    public function update(int $uid, array $fields): void
    {
        $this->connection()->update(self::TABLE, [...$fields, 'tstamp' => time()], ['uid' => $uid]);
    }

    /**
     * Number of rows in each state
     *
     * @return array<string, integer>
     *
     * @throws DatabaseException If the database fails
     */
    public function states(): array
    {
        $query = $this->connection()->createQueryBuilder();
        $rows = $query->select('state')->addSelectLiteral('COUNT(*) AS number')->from(self::TABLE)->groupBy('state')
            ->executeQuery()->fetchAllAssociative();
        $states = [];
        foreach ($rows as $row) {
            $state = $row['state'] ?? null;
            $number = $row['number'] ?? null;
            if (!\is_string($state) || !is_numeric($number)) {
                continue;
            }

            $states[$state] = (int) $number;
        }

        return $states;
    }

    /**
     * Connection to the table
     *
     * @return Connection
     */
    private function connection(): Connection
    {
        return $this->connections->getConnectionForTable(self::TABLE);
    }
}
