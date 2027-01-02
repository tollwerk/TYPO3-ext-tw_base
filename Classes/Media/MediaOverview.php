<?php

/**
 * The state of lean-media, of its results and of the crawler in one place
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

use Doctrine\DBAL\Exception as DatabaseException;
use Tollwerk\TwBase\Exception\RuntimeException;
use Tollwerk\TwBase\Exception\UnexpectedValueException;
use Tollwerk\TwBase\Media\Page\PageRegister;

/**
 * The state of lean-media, of its results and of the crawler in one place
 *
 * The module of the backend shows it, and a website can ask whether everything is ready, such as before it publishes
 * its content. The class knows nothing about who asks.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://github.com/tollwerk/TYPO3-ext-tw_base
 */
final readonly class MediaOverview
{
    /**
     * Seconds of the past that tell how fast lean-media works
     *
     * @var integer
     */
    private const int PERIOD = 3600;

    /**
     * Constructor
     *
     * @param MediaConfiguration $configuration Settings
     * @param MediaRepository    $repository    Results
     * @param PageRegister       $pages         Pages the crawler checks
     * @param LeanMedia          $leanMedia     lean-media
     */
    public function __construct(
        private MediaConfiguration $configuration,
        private MediaRepository $repository,
        private PageRegister $pages,
        private LeanMedia $leanMedia,
    ) {}

    /**
     * Whether the website has a connection to lean-media
     *
     * @return boolean
     */
    public function isEnabled(): bool
    {
        return $this->configuration->isEnabled();
    }

    /**
     * Number of media that are done, waiting or failed
     *
     * @return array{done: integer, open: integer, failed: integer}
     *
     * @throws DatabaseException If the database fails
     */
    public function media(): array
    {
        $states = $this->repository->states();

        return [
            'done' => $states['done'] ?? 0,
            'open' => ($states['queued'] ?? 0) + ($states['running'] ?? 0)
                + ($states[MediaRepository::RENEWING] ?? 0),
            'failed' => $states['failed'] ?? 0,
        ];
    }

    /**
     * Number of pages that are checked, waiting or failed
     *
     * @return array{checked: integer, open: integer, failed: integer}
     *
     * @throws DatabaseException If the database fails
     */
    public function pages(): array
    {
        return $this->pages->counts();
    }

    /**
     * Addresses of pages that could not be rendered
     *
     * @param integer $number Most addresses
     *
     * @return list<string>
     *
     * @throws DatabaseException If the database fails
     */
    public function failedPages(int $number): array
    {
        return $this->pages->failed($number);
    }

    /**
     * What is wrong with lean-media
     *
     * @return string Message, or an empty string if it answers and every tool passes
     */
    public function problem(): string
    {
        try {
            return $this->leanMedia->failingTools();
        } catch (RuntimeException|UnexpectedValueException $exception) {
            return $exception->getMessage();
        }
    }

    /**
     * Cause for which media wait, such as a wrong token or a full queue
     *
     * @return string Message, or an empty string if nothing keeps them from being processed
     *
     * @throws DatabaseException If the database fails
     */
    public function obstacle(): string
    {
        return $this->repository->obstacle();
    }

    /**
     * Minutes until every waiting medium is done, at the pace of the last hour
     *
     * @return integer|null Minutes, or NULL if nothing was done in the last hour
     *
     * @throws DatabaseException If the database fails
     */
    public function remainingMinutes(): ?int
    {
        [$number, $seconds] = $this->repository->pace(self::PERIOD);

        return ($number === 0) ? null : (int) ceil($this->media()['open'] * max(60, $seconds) / $number / 60);
    }

    /**
     * The media that changed last in a state
     *
     * @param string  $state  State
     * @param integer $number Most media
     *
     * @return list<array{file: string, time: integer, error: string}>
     *
     * @throws DatabaseException If the database fails
     */
    public function latest(string $state, int $number): array
    {
        return $this->repository->latest($state, $number);
    }
}
