<?php

/**
 * Brings a row of results forward: submits the job, waits for it and fetches its files
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://github.com/tollwerk/TYPO3-ext-tw_base
 */

declare(strict_types=1);

namespace Tollwerk\TwBase\Media\MessageHandler;

use Doctrine\DBAL\Exception as DatabaseException;
use InvalidArgumentException;
use JsonException;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\ExceptionInterface as MessengerException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DelayStamp;
use Throwable;
use Tollwerk\TwBase\Exception\RuntimeException as TwBaseRuntimeException;
use Tollwerk\TwBase\Exception\UnexpectedValueException;
use Tollwerk\TwBase\Media\Job;
use Tollwerk\TwBase\Media\LeanMedia;
use Tollwerk\TwBase\Media\MediaConfiguration;
use Tollwerk\TwBase\Media\MediaRenewal;
use Tollwerk\TwBase\Media\MediaRepository;
use Tollwerk\TwBase\Media\MediaResult;
use Tollwerk\TwBase\Media\MediaService;
use Tollwerk\TwBase\Media\Message\ProcessMedium;
use Tollwerk\TwBase\Record\Field;
use TYPO3\CMS\Core\Cache\Exception\NoSuchCacheGroupException;
use TYPO3\CMS\Core\Resource\Exception\InvalidUidException;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\Index\MetaDataRepository;
use TYPO3\CMS\Core\Resource\ResourceFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Brings a row of results forward: submits the job, waits for it and fetches its files
 *
 * Each message does one step and, while lean-media works, sends itself again with a delay that grows from 10 seconds
 * to 5 minutes, so a long job never blocks a worker. When lean-media does not answer, the next step tries again; after
 * about a day without an end the row fails. A refusal of lean-media, such as for an invalid recipe or a file that is
 * too large, fails the row at once. With a token, a wrong token, no access and a full queue do not count for the day,
 * as they say nothing about the file: the row waits until the cause is gone. A waiting row names the cause in its
 * error.
 *
 * When every file is in place, the row tells lean-media to remove the result, and the pages showing the file render
 * again. A row whose job is gone, as when another row with the same content and recipe released it, takes over the
 * stored result of that row or submits its file again.
 *
 * A row being renewed keeps its state and its former result until the new files are in place. If that fails, it is
 * done again with the former files, and the log has the error.
 *
 * A file of the MP4 family whose index lay at the end is replaced by the file with the index in front, if its content
 * is still the one lean-media read and nobody switched off the optimization. Every failed row and every failed tool
 * call goes into the log of TYPO3.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://github.com/tollwerk/TYPO3-ext-tw_base
 */
#[AsMessageHandler]
final readonly class ProcessMediumHandler
{
    /**
     * Steps before a row fails, about a day with the longest delay
     *
     * @var integer
     */
    public const int MAX_ATTEMPTS = 300;

    /**
     * Shortest delay in seconds
     *
     * @var integer
     */
    private const int MIN_DELAY = 10;

    /**
     * Longest delay in seconds
     *
     * @var integer
     */
    private const int MAX_DELAY = 300;

    /**
     * Steps until the longest delay
     *
     * @var integer
     */
    private const int LONGEST_AFTER = 6;

    /**
     * Constructor
     *
     * @param MediaRepository     $repository    Results
     * @param MediaService        $media         Results for the pages
     * @param LeanMedia           $leanMedia     lean-media
     * @param MediaConfiguration  $configuration Settings
     * @param ResourceFactory     $resources     Files
     * @param MetaDataRepository  $metadata      Metadata of files
     * @param MessageBusInterface $bus           Queue
     * @param LoggerInterface     $logger        Log
     * @param MediaRenewal        $renewal       Renewal of finished results
     */
    public function __construct(
        private MediaRepository $repository,
        private MediaService $media,
        private LeanMedia $leanMedia,
        private MediaConfiguration $configuration,
        private ResourceFactory $resources,
        private MetaDataRepository $metadata,
        private MessageBusInterface $bus,
        private LoggerInterface $logger,
        private MediaRenewal $renewal,
    ) {}

    /**
     * Do the next step of a row
     *
     * @param ProcessMedium $message Message
     *
     * @return void
     *
     * @throws DatabaseException If the database fails
     * @throws MessengerException If the next message cannot be queued
     */
    public function __invoke(ProcessMedium $message): void
    {
        $row = $this->repository->byUid($message->uid);
        if (($row === null) || \in_array($row['state'] ?? '', Job::FINISHED, true)) {
            return;
        }

        $attempts = Field::number($row, 'attempts') + 1;
        $error = '';
        try {
            if ($this->step($message->uid, $row)) {
                return;
            }
        } catch (TwBaseRuntimeException $exception) {
            $error = $exception->getMessage();
            if (($exception->getCode() === LeanMedia::TURNED_AWAY) && ($this->configuration->token !== '')) {
                // Only the delay grows, not the count of steps before the row fails
                $attempts = max($attempts - 1, min($attempts, self::LONGEST_AFTER));
            }

            // lean-media is away: the next step tries again
            $this->logger->warning('lean-media: step of row {row} failed: {error}', [
                'row' => $message->uid,
                'error' => $error,
            ]);
        } catch (Throwable $exception) {
            $this->fail($message->uid, $exception->getMessage());

            return;
        }

        $this->again($message->uid, $attempts, $error);
    }

    /**
     * Submit the job or look at it, and fetch its files when it is done
     *
     * @param integer              $uid Identifier of the row
     * @param array<string, mixed> $row Row
     *
     * @return boolean Whether the row is finished
     *
     * @throws Throwable If lean-media does not answer, refuses the job or a file cannot be fetched or written
     */
    private function step(int $uid, array $row): bool
    {
        $file = $this->resources->getFileObject(Field::number($row, 'file'));
        $renewing = Field::text($row, 'state') === MediaRepository::RENEWING;
        if (!$renewing && $this->adopt($uid, $file, Field::text($row, 'sha256'), Field::text($row, 'recipe'))) {
            return true;
        }

        try {
            $job = (Field::text($row, 'job') === '')
                ? $this->leanMedia->submit(
                    $file->getForLocalProcessing(false),
                    self::recipe(Field::text($row, 'spec')),
                )
                : $this->leanMedia->job(Field::text($row, 'job'));
            if ($renewing) {
                if (!$this->renew($uid, $file, $row, $job)) {
                    return true;
                }
            } else {
                $this->repository->update($uid, [
                    'job' => $job->id,
                    'sha256' => $job->sha256,
                    'recipe' => $job->recipe,
                    'state' => $job->isFinished() ? 'running' : $job->state,
                ]);
                if ($job->state === 'done') {
                    $this->finish($uid, $file, $job);
                }
            }
        } catch (UnexpectedValueException $exception) {
            if (Field::text($row, 'job') === '') {
                throw $exception;
            }

            // The job is gone, as after another row released its result: the next step submits the file again
            $this->repository->update($uid, ['job' => '']);

            return false;
        }

        if ($job->state === 'failed') {
            $this->fail($uid, $file->getIdentifier() . ': ' . $job->error);
        }

        return $job->isFinished();
    }

    /**
     * Take over the result of another row with the same content and recipe
     *
     * Not for a result with the index of a video in front: that file still needs the file of lean-media.
     *
     * @param integer $uid    Identifier of the row
     * @param File    $file   File
     * @param string  $sha256 Hash of the content, empty before the first step
     * @param string  $recipe Hash of the recipe in lean-media, empty before the first step
     *
     * @return boolean Whether the row took over a result
     *
     * @throws DatabaseException If the database fails
     * @throws NoSuchCacheGroupException Never, the group of the pages always exists
     */
    private function adopt(int $uid, File $file, string $sha256, string $recipe): bool
    {
        $done = (($sha256 === '') || ($recipe === '')) ? null : $this->repository->done($sha256, $recipe);
        $data = json_decode(Field::text($done ?? [], 'result'), true);
        if (!\is_array($data) || isset($data['faststart'])) {
            return false;
        }

        $data = array_filter($data, \is_string(...), ARRAY_FILTER_USE_KEY);
        $result = new MediaResult($data, MediaResult::directory($this->configuration, $sha256, $recipe));
        if (!$result->isComplete()) {
            return false;
        }

        $this->repository->update($uid, [
            'state' => 'done',
            'result' => Field::text($done ?? [], 'result'),
            'error' => '',
        ]);
        $this->media->refresh($file->getUid());

        return true;
    }

    /**
     * Fetch the files of a finished job, keep its result and release it in lean-media
     *
     * @param integer $uid  Identifier of the row
     * @param File    $file File
     * @param Job     $job  Finished job
     *
     * @return void
     *
     * @throws DatabaseException If the database fails
     * @throws RuntimeException If lean-media does not answer or a file or folder cannot be written
     * @throws UnexpectedValueException If lean-media has no such result or file
     * @throws JsonException If the result cannot be encoded
     * @throws InvalidArgumentException If the storage refuses the file with the index in front
     * @throws NoSuchCacheGroupException Never, the group of the pages always exists
     * @throws InvalidUidException Never, the file has an identifier
     */
    private function finish(int $uid, File $file, Job $job): void
    {
        $data = $this->leanMedia->result($job->sha256, $job->recipe);
        $result = new MediaResult($data, MediaResult::directory($this->configuration, $job->sha256, $job->recipe));
        $faststart = $result->faststart();
        foreach (MediaResult::files($data) as $name => $bytes) {
            if (($name === $faststart) || $result->has($name, $bytes)) {
                continue;
            }

            GeneralUtility::mkdir_deep($result->directory);
            $this->leanMedia->download($job->sha256, $job->recipe, $name, $result->path($name), $bytes);
        }

        if ($faststart !== null) {
            $this->replace($file, $job, $faststart, MediaResult::files($data)[$faststart] ?? -1);
        }

        foreach ((array) ($data['errors'] ?? []) as $error) {
            $this->logger->warning('lean-media: a tool failed for {file}: {error}', [
                'file' => $file->getIdentifier(),
                'error' => json_encode($error, JSON_THROW_ON_ERROR),
            ]);
        }

        $this->repository->update($uid, [
            'state' => 'done',
            'result' => json_encode($data, JSON_THROW_ON_ERROR),
            'error' => '',
        ]);
        $this->media->refresh($file->getUid());
        $this->release($file, $job);
    }

    /**
     * Keep the job of a row being renewed, and replace its files when the job is done
     *
     * @param integer              $uid  Identifier of the row
     * @param File                 $file File
     * @param array<string, mixed> $row  Row
     * @param Job                  $job  Job
     *
     * @return boolean Whether the job belongs to the row; if not, the row has failed
     *
     * @throws DatabaseException If the database fails
     * @throws JsonException If the result cannot be encoded
     * @throws NoSuchCacheGroupException Never, the group of the pages always exists
     * @throws RuntimeException If lean-media does not answer or a file or folder cannot be written
     * @throws UnexpectedValueException If lean-media has no such result or file
     */
    private function renew(int $uid, File $file, array $row, Job $job): bool
    {
        if (($job->sha256 !== Field::text($row, 'sha256')) || ($job->recipe !== Field::text($row, 'recipe'))) {
            // Another content or a recipe lean-media reads differently: its files belong into another folder
            $this->fail($uid, $file->getIdentifier() . ': the content or the recipe has changed');

            return false;
        }

        $this->repository->update($uid, ['job' => $job->id]);
        if ($job->state === 'done') {
            $this->renewal->finish($row, $job);
            $this->release($file, $job);
        }

        return true;
    }

    /**
     * Release a result in lean-media
     *
     * @param File $file File
     * @param Job  $job  Finished job
     *
     * @return void
     */
    private function release(File $file, Job $job): void
    {
        try {
            $this->leanMedia->release($job->sha256, $job->recipe);
        } catch (Throwable $exception) {
            // lean-media removes a result nobody released after a day
            $this->logger->warning('lean-media: result of {file} not released: {error}', [
                'file' => $file->getIdentifier(),
                'error' => $exception->getMessage(),
            ]);
        }
    }

    /**
     * Replace a file by the file with the index in front
     *
     * The content has to be the one lean-media read before and after the transfer, and the optimization must still be
     * on: an editor may have replaced the file or switched it off in the meantime.
     *
     * @param File    $file      File
     * @param Job     $job       Finished job
     * @param string  $faststart Name of the file with the index in front
     * @param integer $bytes     Its size, -1 if unknown
     *
     * @return void
     *
     * @throws RuntimeException If lean-media does not answer or the file cannot be replaced
     * @throws UnexpectedValueException If lean-media has no such file
     * @throws InvalidArgumentException If the storage refuses the file
     * @throws InvalidUidException Never, the file has an identifier
     */
    private function replace(File $file, Job $job, string $faststart, int $bytes): void
    {
        $path = $file->getForLocalProcessing(false);
        if (!$this->isUnchanged($file, $path, $job->sha256)) {
            return;
        }

        $local = GeneralUtility::tempnam('faststart-', '.' . $file->getExtension());
        try {
            $this->leanMedia->download($job->sha256, $job->recipe, $faststart, $local, $bytes);
            if (!$this->isUnchanged($file, $path, $job->sha256)) {
                return;
            }

            $file->getStorage()->replaceFile($file, $local);
        } finally {
            GeneralUtility::unlink_tempfile($local);
        }

        $this->logger->info('lean-media moved the index of {file} to the front', ['file' => $file->getIdentifier()]);
    }

    /**
     * Whether a file still has the content lean-media read and may be optimized
     *
     * The metadata comes from the database, since a worker keeps its file objects for an hour.
     *
     * @param File   $file   File
     * @param string $path   Its local path
     * @param string $sha256 Hash of the content lean-media read
     *
     * @return boolean
     *
     * @throws InvalidUidException Never, the file has an identifier
     *
     * @phpstan-impure
     */
    private function isUnchanged(File $file, string $path, string $sha256): bool
    {
        // A changed file gets a job of its own
        clearstatcache(true, $path);

        return is_file($path)
            && (hash_file('sha256', $path) === $sha256)
            && !(bool) ($this->metadata->findByFileUid($file->getUid())[MediaService::SKIP] ?? false);
    }

    /**
     * Send the message of a row again, later, or fail the row after too many steps
     *
     * @param integer $uid      Identifier of the row
     * @param integer $attempts Steps so far
     * @param string  $error    Cause of the delay, or an empty string while lean-media works
     *
     * @return void
     *
     * @throws DatabaseException If the database fails
     * @throws MessengerException If the message cannot be queued
     */
    private function again(int $uid, int $attempts, string $error): void
    {
        $this->repository->update($uid, ['attempts' => $attempts, 'error' => $error]);
        if ($attempts >= self::MAX_ATTEMPTS) {
            $this->fail($uid, 'lean-media did not finish in time');

            return;
        }

        $delay = min(self::MAX_DELAY, self::MIN_DELAY << min($attempts, self::LONGEST_AFTER) - 1);
        $this->bus->dispatch(new Envelope(new ProcessMedium($uid), [new DelayStamp($delay * 1000)]));
    }

    /**
     * Mark a row as failed, or as done with its former files if it was being renewed
     *
     * @param integer $uid   Identifier of the row
     * @param string  $error Error
     *
     * @return void
     *
     * @throws DatabaseException If the database fails
     */
    private function fail(int $uid, string $error): void
    {
        $renewing = ($this->repository->byUid($uid)['state'] ?? null) === MediaRepository::RENEWING;
        $this->repository->update($uid, ['state' => $renewing ? 'done' : 'failed', 'error' => $error]);
        $this->logger->error('lean-media: row {row} failed: {error}', ['row' => $uid, 'error' => $error]);
    }

    /**
     * The recipe of a row
     *
     * @param string $spec Recipe as JSON
     *
     * @return array<string, mixed>
     *
     * @throws JsonException If it is no JSON
     */
    private static function recipe(string $spec): array
    {
        $recipe = json_decode($spec, true, 16, JSON_THROW_ON_ERROR);

        return \is_array($recipe) ? array_filter($recipe, \is_string(...), ARRAY_FILTER_USE_KEY) : [];
    }
}
