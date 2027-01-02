<?php

/**
 * Results of lean-media in the database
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

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Exception as DatabaseException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\ParameterType;
use JsonException;
use Tollwerk\TwBase\Record\Field;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;

/**
 * Results of lean-media in the database
 *
 * One row for each file, content and request. The hash of the content is the SHA-1 that TYPO3 keeps for a file, so a
 * replaced file gets new rows, and the old ones stay for files that still link to them until they are cleaned up.
 *
 * States: "queued" until lean-media has the job, "running" while it works on it, "done" with the result and the
 * files in the folder, "failed" with an error. "renewing" is a row that was done and whose files are produced anew; its
 * former files still count.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://github.com/tollwerk/TYPO3-ext-tw_base
 */
final class MediaRepository
{
    /**
     * Table
     *
     * @var string
     */
    public const string TABLE = 'tx_twbase_media';

    /**
     * State of a finished row whose files lean-media produces anew
     *
     * @var string
     */
    public const string RENEWING = 'renewing';

    /**
     * Finished rows that a page has asked for, by file, content and request, as it asks for some several times
     *
     * @var array<string, array<string, mixed>>
     */
    private array $done = [];

    /**
     * Constructor
     *
     * @param ConnectionPool $connections Database connections
     */
    public function __construct(private readonly ConnectionPool $connections) {}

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
        $key = implode(' ', $criteria);
        if (isset($this->done[$key])) {
            return $this->done[$key];
        }

        $row = $this->connection()->select(['*'], self::TABLE, $criteria)->fetchAssociative();
        // Any other state changes soon, and a worker lives on
        if (($row !== false) && (($row['state'] ?? null) === 'done')) {
            $this->done[$key] = $row;
        }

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
     * Remove the failed rows, so that their files can be requested again
     *
     * @return list<integer> Identifiers of their files, one for each row
     *
     * @throws DatabaseException If the database fails
     */
    public function removeFailed(): array
    {
        $files = $this->connection()->select(['file'], self::TABLE, ['state' => 'failed'])->fetchFirstColumn();
        $this->connection()->delete(self::TABLE, ['state' => 'failed']);

        return array_map(\intval(...), array_values(array_filter($files, is_numeric(...))));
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
        $states = $query->createNamedParameter(
            ['queued', 'running', self::RENEWING],
            ArrayParameterType::STRING,
        );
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
        $criteria = ['sha256' => $sha256, 'recipe' => $recipe];
        foreach (['done', self::RENEWING] as $state) {
            $row = $this->connection()->select(['*'], self::TABLE, [...$criteria, 'state' => $state], [], [], 1)
                ->fetchAssociative();
            if (\is_array($row)) {
                return $row;
            }
        }

        return null;
    }

    /**
     * Finished rows for the current content of existing files, the oldest first
     *
     * @param integer      $before     Timestamp of the last change, exclusive
     * @param list<string> $extensions Extensions of the files
     *
     * @return list<array<string, mixed>> Rows with "uid", "file", "sha256" and "recipe"
     *
     * @throws DatabaseException If the database fails
     */
    public function finishedBefore(int $before, array $extensions): array
    {
        $query = $this->connection()->createQueryBuilder();
        $rows = $query->select('medium.uid', 'medium.file', 'medium.sha256', 'medium.recipe')
            ->from(self::TABLE, 'medium')
            ->join('medium', 'sys_file', 'file', (string) $query->expr()->and(
                $query->expr()->eq('file.uid', 'medium.file'),
                $query->expr()->eq('file.sha1', 'medium.sha1'),
            ))
            ->where(
                $query->expr()->eq('medium.state', $query->createNamedParameter('done')),
                $query->expr()->lt('medium.tstamp', $query->createNamedParameter($before, ParameterType::INTEGER)),
                $query->expr()->eq('file.missing', 0),
                $query->expr()->in(
                    'file.extension',
                    $query->createNamedParameter($extensions, ArrayParameterType::STRING),
                ),
            )
            ->orderBy('medium.tstamp')->addOrderBy('medium.uid')
            ->executeQuery()->fetchAllAssociative();

        return array_values($rows);
    }

    /**
     * Give every finished row of a content and a recipe a new result, as they share their files
     *
     * @param string $sha256 Hash of the content
     * @param string $recipe Hash of the recipe in lean-media
     * @param string $result Result as JSON
     *
     * @return list<integer> Identifiers of their files
     *
     * @throws DatabaseException If the database fails
     */
    public function replaceResult(string $sha256, string $recipe, string $result): array
    {
        $this->done = [];
        $criteria = ['sha256' => $sha256, 'recipe' => $recipe, 'state' => 'done'];
        $this->connection()->update(self::TABLE, ['result' => $result, 'tstamp' => time()], $criteria);
        $files = $this->connection()->select(['file'], self::TABLE, $criteria)->fetchFirstColumn();

        return array_values(array_unique(array_map(\intval(...), array_filter($files, is_numeric(...)))));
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
     * What was asked for in each row and where its files lie
     *
     * @return list<array<string, mixed>> Rows with "uid", "file", "spec", "state", "sha256" and "recipe"
     *
     * @throws DatabaseException If the database fails
     */
    public function requests(): array
    {
        $fields = ['uid', 'file', 'spec', 'state', 'sha256', 'recipe'];

        return array_values($this->connection()->select($fields, self::TABLE)->fetchAllAssociative());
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
        $this->done = [];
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
        $this->done = [];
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
     * Number of rows done in the last seconds, and the seconds since the first of them
     *
     * @param integer $seconds Seconds
     *
     * @return array{integer, integer} Number and seconds, both 0 without any
     *
     * @throws DatabaseException If the database fails
     */
    public function pace(int $seconds): array
    {
        $query = $this->connection()->createQueryBuilder();
        $row = $query->selectLiteral('COUNT(*) AS number', 'MIN(tstamp) AS first')->from(self::TABLE)->where(
            $query->expr()->eq('state', $query->createNamedParameter('done')),
            $query->expr()->gte('tstamp', $query->createNamedParameter(time() - $seconds, ParameterType::INTEGER)),
        )->executeQuery()->fetchAssociative();
        $number = $row['number'] ?? null;
        $first = $row['first'] ?? null;

        return (is_numeric($number) && is_numeric($first)) ? [(int) $number, time() - (int) $first] : [0, 0];
    }

    /**
     * The files of the rows that changed last in a state
     *
     * @param string  $state  State
     * @param integer $number Most rows
     *
     * @return list<array{file: string, time: integer, error: string}>
     *
     * @throws DatabaseException If the database fails
     */
    public function latest(string $state, int $number): array
    {
        $query = $this->connection()->createQueryBuilder();
        $rows = $query->select('file.identifier', 'medium.tstamp', 'medium.error')->from(self::TABLE, 'medium')
            ->join('medium', 'sys_file', 'file', $query->expr()->eq('file.uid', 'medium.file'))
            ->where($query->expr()->eq('medium.state', $query->createNamedParameter($state)))
            ->orderBy('medium.tstamp', 'DESC')->addOrderBy('medium.uid', 'DESC')->setMaxResults($number)
            ->executeQuery()->fetchAllAssociative();

        return array_map(static fn(array $row): array => [
            'file' => \is_string($row['identifier'] ?? null) ? $row['identifier'] : '',
            'time' => Field::number($row, 'tstamp'),
            'error' => \is_string($row['error'] ?? null) ? $row['error'] : '',
        ], $rows);
    }

    /**
     * Cause for which the row that changed last waits, such as a wrong token
     *
     * @return string Error, or an empty string if no row waits for such a cause
     *
     * @throws DatabaseException If the database fails
     */
    public function obstacle(): string
    {
        $query = $this->connection()->createQueryBuilder();
        $error = $query->select('error')->from(self::TABLE)->where(
            $query->expr()->notIn('state', $query->createNamedParameter(Job::FINISHED, ArrayParameterType::STRING)),
            $query->expr()->neq('error', $query->createNamedParameter('')),
        )->orderBy('tstamp', 'DESC')->addOrderBy('uid', 'DESC')->setMaxResults(1)->executeQuery()->fetchOne();

        return \is_string($error) ? $error : '';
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
