<?php

/**
 * Produces finished results anew, as with a new version of lean-media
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
use JsonException;
use RuntimeException;
use Symfony\Component\Messenger\Exception\ExceptionInterface as MessengerException;
use Symfony\Component\Messenger\MessageBusInterface;
use Tollwerk\TwBase\Exception\UnexpectedValueException;
use Tollwerk\TwBase\Media\Message\ProcessMedium;
use Tollwerk\TwBase\Record\Field;
use TYPO3\CMS\Core\Cache\Exception\NoSuchCacheGroupException;
use TYPO3\CMS\Core\Resource\Exception\FileDoesNotExistException;
use TYPO3\CMS\Core\Resource\ResourceFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Produces finished results anew, as with a new version of lean-media
 *
 * A request knows nothing of the version of lean-media, so a finished result stays as it is. Here its row gets the
 * state "renewing": the pages keep showing the former files until every new one has arrived, and a failure leaves
 * them in place. Rows with the same content and recipe share their files and change together.
 *
 * A former file without a successor of the same name stays, as an open page may still load it.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2027 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://github.com/tollwerk/TYPO3-ext-tw_base
 */
final readonly class MediaRenewal
{
    /**
     * Folder for the new files until all have arrived, below the folder of the result
     *
     * @var string
     */
    private const string FOLDER = '/renewal';

    /**
     * Extensions of the files whose results can be renewed
     *
     * Video and audio files are left out: lean-media only moves their index to the front.
     *
     * @var list<string>
     */
    private const array EXTENSIONS = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'jxl', 'svg'];

    /**
     * Constructor
     *
     * @param MediaConfiguration  $configuration Settings
     * @param MediaRepository     $repository    Results
     * @param MediaService        $media         Results for the pages
     * @param OutdatedMedia       $outdated      Results no page uses
     * @param LeanMedia           $leanMedia     lean-media
     * @param ResourceFactory     $resources     Files
     * @param MessageBusInterface $bus           Queue
     */
    public function __construct(
        private MediaConfiguration $configuration,
        private MediaRepository $repository,
        private MediaService $media,
        private OutdatedMedia $outdated,
        private LeanMedia $leanMedia,
        private ResourceFactory $resources,
        private MessageBusInterface $bus,
    ) {}

    /**
     * Results finished before a point in time, one row for each folder of files, the oldest first
     *
     * @param integer $before Timestamp
     *
     * @return list<array<string, mixed>> Rows with "uid", "file", "sha256" and "recipe"
     *
     * @throws DatabaseException If the database fails
     */
    public function candidates(int $before): array
    {
        $unused = array_map(static fn(array $row): int => Field::number($row, 'uid'), $this->outdated->rows());
        $rows = [];
        foreach ($this->repository->finishedBefore($before, self::EXTENSIONS) as $row) {
            if (\in_array(Field::number($row, 'uid'), $unused, true)) {
                continue;
            }

            $rows[Field::text($row, 'sha256') . '/' . Field::text($row, 'recipe')] ??= $row;
        }

        return array_values($rows);
    }

    /**
     * Queue the oldest results, until a number of them is being renewed
     *
     * The limit keeps the queue of lean-media short, in which a new file would otherwise wait behind all of them.
     *
     * @param integer $before Timestamp: only results finished before it
     * @param integer $limit  Most results being renewed at the same time
     *
     * @return integer Number of results queued
     *
     * @throws DatabaseException If the database fails
     * @throws MessengerException If a message cannot be queued
     * @throws RuntimeException If the storage of a file cannot be found
     */
    public function queue(int $before, int $limit): int
    {
        $free = $limit - $this->active();
        $queued = 0;
        foreach ($this->candidates($before) as $row) {
            if ($queued >= $free) {
                break;
            }

            $uid = Field::number($row, 'uid');
            if (!$this->accepts(Field::number($row, 'file'))) {
                // Counts as changed now, so that the next run does not find it again
                $this->repository->update($uid, []);

                continue;
            }

            $this->repository->update($uid, [
                'state' => MediaRepository::RENEWING,
                'job' => '',
                'error' => '',
                'attempts' => 0,
            ]);
            $this->bus->dispatch(new ProcessMedium($uid));
            ++$queued;
        }

        return $queued;
    }

    /**
     * Number of results being renewed
     *
     * @return integer
     *
     * @throws DatabaseException If the database fails
     */
    public function active(): int
    {
        return $this->repository->states()[MediaRepository::RENEWING] ?? 0;
    }

    /**
     * Put the files of a finished job in the place of the former ones, unless a tool failed
     *
     * @param array<string, mixed> $row Row being renewed
     * @param Job                  $job Finished job
     *
     * @return void
     *
     * @throws DatabaseException If the database fails
     * @throws JsonException If the result cannot be encoded
     * @throws NoSuchCacheGroupException Never, the group of the pages always exists
     * @throws RuntimeException If lean-media does not answer, a tool failed or a file cannot be written
     * @throws UnexpectedValueException If lean-media has no such result or file
     */
    public function finish(array $row, Job $job): void
    {
        $data = $this->leanMedia->result($job->sha256, $job->recipe);
        $errors = (array) ($data['errors'] ?? []);
        if ($errors !== []) {
            // A format may be missing that the former result has
            throw new RuntimeException('A tool failed: ' . json_encode($errors, JSON_THROW_ON_ERROR), 1798800002);
        }

        $result = new MediaResult($data, MediaResult::directory($this->configuration, $job->sha256, $job->recipe));
        $new = new MediaResult($data, $result->directory . self::FOLDER);
        GeneralUtility::rmdir($new->directory, true);
        GeneralUtility::mkdir_deep($new->directory);
        try {
            $files = MediaResult::files($data);
            foreach ($files as $name => $bytes) {
                $this->leanMedia->download($job->sha256, $job->recipe, $name, $new->path($name), $bytes);
            }

            foreach (array_keys($files) as $name) {
                if (!rename($new->path($name), $result->path($name))) {
                    throw new RuntimeException('The file ' . $result->path($name) . ' cannot be written', 1798800001);
                }
            }
        } finally {
            GeneralUtility::rmdir($new->directory, true);
        }

        $json = json_encode($data, JSON_THROW_ON_ERROR);
        $this->repository->update(Field::number($row, 'uid'), [
            'state' => 'done',
            'result' => $json,
            'error' => '',
        ]);
        foreach ($this->repository->replaceResult($job->sha256, $job->recipe, $json) as $file) {
            $this->media->refresh($file);
        }
    }

    /**
     * Whether lean-media still takes a file
     *
     * @param integer $file Identifier of the file
     *
     * @return boolean
     *
     * @throws RuntimeException If the storage of the file cannot be found
     */
    private function accepts(int $file): bool
    {
        try {
            return $this->media->accepts($this->resources->getFileObject($file));
        } catch (FileDoesNotExistException) {
            return false;
        }
    }
}
