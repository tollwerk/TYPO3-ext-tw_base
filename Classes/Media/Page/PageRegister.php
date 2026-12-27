<?php

/**
 * Pages whose media the crawler checks, in the database
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */

declare(strict_types=1);

namespace Tollwerk\TwBase\Media\Page;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Exception as DatabaseException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Psr\Log\LoggerInterface;
use Tollwerk\TwBase\Media\MediaConfiguration;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;

/**
 * Pages whose media the crawler checks, in the database
 *
 * One row for each address, apart from the caches of TYPO3: emptying them leaves every page checked. The rows are the
 * queue of the crawler as well, so nothing gets lost when it stops.
 *
 * States: "open" until the crawler has rendered the page, "checked" once every medium of the page is requested,
 * "gone" if the address shows no page, "failed" if it cannot be rendered. A page is due if it is open, if it was
 * checked with another version of the website or its settings, or more than a day ago, after a failure an hour ago.
 *
 * The revision counts how often a page was opened: a change while the crawler renders the page keeps it open.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */
final readonly class PageRegister
{
    /**
     * Table of the pages
     *
     * @var string
     */
    public const string TABLE = 'tx_twbase_media_page';

    /**
     * Table of the cache tags of the pages
     *
     * @var string
     */
    public const string TAGS = 'tx_twbase_media_page_tag';

    /**
     * Tag of a sitemap: any change of content may add a page to it
     *
     * @var string
     */
    public const string SITEMAP = 'tx_twbase_media_sitemap';

    /**
     * Most pages in the register, against addresses without end, such as those of a calendar
     *
     * @var integer
     */
    public const int MAX_PAGES = 10000;

    /**
     * Seconds after which a page is due again
     *
     * @var integer
     */
    public const int MAX_AGE = 86400;

    /**
     * Seconds after which a page that failed is due again
     *
     * @var integer
     */
    private const int RETRY_AGE = 3600;

    /**
     * Longest address in bytes
     *
     * @var integer
     */
    private const int MAX_LENGTH = 2000;

    /**
     * Constructor
     *
     * @param ConnectionPool     $connections   Database connections
     * @param MediaConfiguration $configuration Settings
     * @param LoggerInterface    $logger        Log
     */
    public function __construct(
        private ConnectionPool $connections,
        private MediaConfiguration $configuration,
        private LoggerInterface $logger,
    ) {}

    /**
     * Add an address, unless it is known
     *
     * @param string  $url     Absolute address
     * @param boolean $visible Whether it shows a page for sure, so that one that showed none before is open again
     *
     * @return void
     *
     * @throws DatabaseException If the database fails
     */
    public function add(string $url, bool $visible = false): void
    {
        $connection = $this->connection();
        $hash = sha1($url);
        if ($connection->count('*', self::TABLE, ['hash' => $hash]) > 0) {
            if ($visible) {
                $connection->update(self::TABLE, ['state' => 'open'], ['hash' => $hash, 'state' => 'gone']);
            }

            return;
        }

        if ((\strlen($url) > self::MAX_LENGTH) || $this->isFull()) {
            return;
        }

        try {
            $connection->insert(self::TABLE, ['hash' => $hash, 'url' => $url, 'state' => 'open']);
        } catch (UniqueConstraintViolationException) {
            // Another request added it at the same time
            return;
        }
    }

    /**
     * Whether the register takes no more pages
     *
     * @return boolean
     *
     * @throws DatabaseException If the database fails
     */
    public function isFull(): bool
    {
        return $this->connection()->count('*', self::TABLE, []) >= self::MAX_PAGES;
    }

    /**
     * Address and revision of a page
     *
     * @param integer $uid Identifier
     *
     * @return array{url: string, revision: integer}|null
     *
     * @throws DatabaseException If the database fails
     */
    public function page(int $uid): ?array
    {
        $row = $this->connection()->select(['url', 'revision'], self::TABLE, ['uid' => $uid])->fetchAssociative();

        return (\is_array($row) && \is_string($row['url'] ?? null) && is_numeric($row['revision'] ?? null))
            ? ['url' => $row['url'], 'revision' => (int) $row['revision']]
            : null;
    }

    /**
     * Pages that are due, those opened by a change first
     *
     * @return list<integer> Identifiers
     *
     * @throws DatabaseException If the database fails
     */
    public function due(): array
    {
        $query = $this->connection()->createQueryBuilder();
        $rows = $query->select('uid', 'state')->from(self::TABLE)->where($query->expr()->or(
            $query->expr()->eq('state', $query->createNamedParameter('open')),
            $query->expr()->neq('version', $query->createNamedParameter($this->configuration->version())),
            $query->expr()->lt('checked', $query->createNamedParameter(time() - self::MAX_AGE, Connection::PARAM_INT)),
            $query->expr()->and(
                $query->expr()->eq('state', $query->createNamedParameter('failed')),
                $query->expr()->lt(
                    'checked',
                    $query->createNamedParameter(time() - self::RETRY_AGE, Connection::PARAM_INT),
                ),
            ),
        ))->orderBy('uid')->executeQuery()->fetchAllKeyValue();
        $open = array_keys($rows, 'open', true);

        return array_map(\intval(...), [...$open, ...array_diff(array_keys($rows), $open)]);
    }

    /**
     * Keep the result of a check
     *
     * A page that is hidden or fails keeps its tags as well: the change that brings it back finds it by them.
     *
     * @param integer      $uid      Identifier
     * @param integer      $revision Revision before the check
     * @param string       $state    State: "checked", "gone" or "failed"
     * @param list<string> $tags     Cache tags of the page
     *
     * @return void
     *
     * @throws DatabaseException If the database fails
     */
    public function save(int $uid, int $revision, string $state, array $tags = []): void
    {
        // The tags first: a change from now on finds the page by them and opens it again
        $connection = $this->connection();
        if ($state === 'checked') {
            $connection->delete(self::TAGS, ['page' => $uid]);
        } else {
            $known = $connection->select(['tag'], self::TAGS, ['page' => $uid])->fetchFirstColumn();
            $tags = array_diff($tags, array_filter($known, \is_string(...)));
        }

        foreach (array_unique($tags) as $tag) {
            $connection->insert(self::TAGS, ['page' => $uid, 'tag' => $tag]);
        }

        $connection->update(
            self::TABLE,
            ['state' => $state, 'version' => $this->configuration->version(), 'checked' => time()],
            ['uid' => $uid, 'revision' => $revision],
        );
    }

    /**
     * Open the pages with one of the cache tags
     *
     * An editor waits for it, so a failure of the database goes into the log. Without lean-media there is nothing to
     * check.
     *
     * @param list<string> $tags Cache tags
     *
     * @return void
     */
    public function open(array $tags): void
    {
        if (!$this->configuration->isEnabled()) {
            return;
        }

        try {
            $this->openTagged($tags);
            // The tags of a page in its first check are not known yet, so any change may be one of it
            $query = $this->connection()->createQueryBuilder();
            $query->update(self::TABLE)->set('revision', 'revision + 1', false)->where(
                $query->expr()->eq('state', $query->createNamedParameter('open')),
                $query->expr()->eq('checked', $query->createNamedParameter(0, Connection::PARAM_INT)),
            )->executeStatement();
        } catch (DatabaseException $exception) {
            $this->logger->error('The crawler does not learn about a change: {error}', [
                'error' => $exception->getMessage(),
            ]);
        }
    }

    /**
     * Remove the addresses that show no page and were checked more than a day ago; a link to one adds it again
     *
     * @return void
     *
     * @throws DatabaseException If the database fails
     */
    public function clean(): void
    {
        $query = $this->connection()->createQueryBuilder();
        $removed = $query->delete(self::TABLE)->where(
            $query->expr()->eq('state', $query->createNamedParameter('gone')),
            $query->expr()->lt('checked', $query->createNamedParameter(time() - self::MAX_AGE, Connection::PARAM_INT)),
        )->executeStatement();
        if ($removed === 0) {
            return;
        }

        $query = $this->connection()->createQueryBuilder();
        $query->delete(self::TAGS)->where($query->expr()->notIn(
            'page',
            $this->connection()->createQueryBuilder()->select('uid')->from(self::TABLE)->getSQL(),
        ))->executeStatement();
    }

    /**
     * Number of pages checked, still to check and failed
     *
     * A page checked with this version counts as checked, even if it is due again after a day; after two days without
     * a check no crawler is at work, so it counts as still to check.
     *
     * @return array{checked: integer, open: integer, failed: integer}
     *
     * @throws DatabaseException If the database fails
     */
    public function counts(): array
    {
        $connection = $this->connection();
        $version = $this->configuration->version();
        $query = $connection->createQueryBuilder();
        $checked = $query->count('*')->from(self::TABLE)->where(
            $query->expr()->eq('state', $query->createNamedParameter('checked')),
            $query->expr()->eq('version', $query->createNamedParameter($version)),
            $query->expr()->gte(
                'checked',
                $query->createNamedParameter(time() - 2 * self::MAX_AGE, Connection::PARAM_INT),
            ),
        )->executeQuery()->fetchOne();
        $checked = is_numeric($checked) ? (int) $checked : 0;
        $failed = $connection->count('*', self::TABLE, ['state' => 'failed', 'version' => $version]);
        $gone = $connection->count('*', self::TABLE, ['state' => 'gone']);
        $all = $connection->count('*', self::TABLE, []);

        return ['checked' => $checked, 'open' => max(0, $all - $gone - $checked - $failed), 'failed' => $failed];
    }

    /**
     * Addresses that could not be rendered
     *
     * @param integer $number Most addresses
     *
     * @return list<string>
     *
     * @throws DatabaseException If the database fails
     */
    public function failed(int $number): array
    {
        $urls = $this->connection()
            ->select(['url'], self::TABLE, ['state' => 'failed'], [], ['checked' => 'DESC', 'uid' => 'ASC'], $number)
            ->fetchFirstColumn();

        return array_values(array_filter($urls, \is_string(...)));
    }

    /**
     * Open the pages with one of the cache tags
     *
     * @param list<string> $tags Cache tags
     *
     * @return void
     *
     * @throws DatabaseException If the database fails
     */
    private function openTagged(array $tags): void
    {
        foreach (array_chunk($tags, 500) as $chunk) {
            $query = $this->connection()->createQueryBuilder();
            $pages = $query->selectLiteral('DISTINCT page')->from(self::TAGS)->where($query->expr()->in(
                'tag',
                $query->createNamedParameter($chunk, ArrayParameterType::STRING),
            ))->executeQuery()->fetchFirstColumn();
            foreach (array_chunk($pages, 500) as $uids) {
                $update = $this->connection()->createQueryBuilder();
                $update->update(self::TABLE)->set('state', 'open')->set('revision', 'revision + 1', false)
                    ->where($update->expr()->in(
                        'uid',
                        $update->createNamedParameter($uids, ArrayParameterType::INTEGER),
                    ))->executeStatement();
            }
        }
    }

    /**
     * Connection to the tables
     *
     * @return Connection
     */
    private function connection(): Connection
    {
        return $this->connections->getConnectionForTable(self::TABLE);
    }
}
