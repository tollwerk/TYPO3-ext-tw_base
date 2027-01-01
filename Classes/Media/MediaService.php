<?php

/**
 * Results of lean-media for the files of a website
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
use JsonException;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;
use Symfony\Component\Messenger\Exception\ExceptionInterface as MessengerException;
use Symfony\Component\Messenger\MessageBusInterface;
use Tollwerk\TwBase\Exception\UnexpectedValueException;
use Tollwerk\TwBase\Media\Message\ProcessMedium;
use Tollwerk\TwBase\Media\Page\PageRegister;
use Tollwerk\TwBase\Record\Field;
use TYPO3\CMS\Core\Cache\CacheDataCollector;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Cache\CacheTag;
use TYPO3\CMS\Core\Cache\Exception\NoSuchCacheGroupException;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Results of lean-media for the files of a website
 *
 * A page asks for the result of a file and a request and never waits: without a result it gets NULL and shows the
 * output of TYPO3, and the request goes into the queue. A result with a missing file goes into the queue again. A
 * page that shows a file carries its cache tag, so it renders again once the result is there.
 *
 * @phpstan-import-type Area from MediaRequest
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://github.com/tollwerk/TYPO3-ext-tw_base
 */
final readonly class MediaService
{
    /**
     * Extensions of the files lean-media handles: images, vector graphics, and video and audio of the MP4 family,
     * whose index it moves to the front, and MP3, which it only measures
     *
     * @var list<string>
     */
    public const array EXTENSIONS = [
        'jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'jxl', 'svg', 'mp4', 'm4v', 'mov', 'm4a', 'mp3',
    ];

    /**
     * Field of the metadata of a file that keeps it from lean-media
     *
     * @var string
     */
    public const string SKIP = 'tx_twbase_skip_optimization';

    /**
     * Seconds after which an unfinished row without a change counts as lost: well above the longest delay of a step
     *
     * @var integer
     */
    public const int STALE = 3600;

    /**
     * Prefix of the cache tag of a file
     *
     * @var string
     */
    public const string TAG = 'tx_twbase_media_';

    /**
     * Constructor
     *
     * @param MediaConfiguration  $configuration Settings
     * @param MediaRepository     $repository    Results
     * @param MessageBusInterface $bus           Queue
     * @param CacheManager        $caches        Caches
     * @param PageRegister        $pages         Pages the crawler checks
     */
    public function __construct(
        private MediaConfiguration $configuration,
        private MediaRepository $repository,
        private MessageBusInterface $bus,
        private CacheManager $caches,
        private PageRegister $pages,
    ) {}

    /**
     * Give a page the cache tag of a file, so that it renders again when a result of lean-media arrives
     *
     * @param File                        $file    File
     * @param ServerRequestInterface|null $request Request of the page
     *
     * @return void
     */
    public static function tag(File $file, ?ServerRequestInterface $request): void
    {
        $collector = $request?->getAttribute('frontend.cache.collector');
        if (!$collector instanceof CacheDataCollector) {
            return;
        }

        $collector->addCacheTags(new CacheTag(self::TAG . $file->getUid()));
    }

    /**
     * The result of a file and a request, queued if it is missing
     *
     * Without the connection, finished results still count, such as those a stage has published with its content.
     *
     * @param File         $file    File
     * @param MediaRequest $request Request
     *
     * @return MediaResult|null Result, or NULL if there is none yet or lean-media does not handle the file
     *
     * @throws DatabaseException If the database fails
     * @throws JsonException Never, see MediaRequest::json()
     * @throws MessengerException If the message cannot be queued
     * @throws RuntimeException If the storage of the file cannot be found
     */
    public function result(File $file, MediaRequest $request): ?MediaResult
    {
        if (!$this->suits($file)) {
            return null;
        }

        $row = $this->repository->find($file->getUid(), $file->getSha1(), $request->hash());
        if ($row === null) {
            if ($this->configuration->isEnabled()) {
                $this->queue($file, $request);
            }

            return null;
        }

        $result = $this->fromRow($row);
        if (($result instanceof MediaResult) && !$result->isComplete()) {
            if ($this->configuration->isEnabled()) {
                // Someone removed files, as with the folder emptied: lean-media produces them again
                $uid = Field::number($row, 'uid');
                $this->repository->update($uid, ['state' => 'queued', 'job' => '', 'attempts' => 0]);
                $this->bus->dispatch(new ProcessMedium($uid));
            }

            return null;
        }

        return $result;
    }

    /**
     * Queue a request for a file, unless it is known
     *
     * @param File         $file    File
     * @param MediaRequest $request Request
     *
     * @return boolean Whether the request was queued
     *
     * @throws DatabaseException If the database fails
     * @throws JsonException Never, see MediaRequest::json()
     * @throws MessengerException If the message cannot be queued
     * @throws RuntimeException If the storage of the file cannot be found
     */
    public function submit(File $file, MediaRequest $request): bool
    {
        return $this->accepts($file)
            && ($this->repository->find($file->getUid(), $file->getSha1(), $request->hash()) === null)
            && $this->queue($file, $request);
    }

    /**
     * Queue the unfinished rows again whose message got lost, such as with a worker that stopped in a step
     *
     * @return integer Number of rows queued again
     *
     * @throws DatabaseException If the database fails
     * @throws MessengerException If a message cannot be queued
     */
    public function resume(): int
    {
        $uids = $this->repository->stale(self::STALE);
        foreach ($uids as $uid) {
            $this->repository->update($uid, []);
            $this->bus->dispatch(new ProcessMedium($uid));
        }

        return \count($uids);
    }

    /**
     * Remove the rows of a file and the files produced for it that no other row uses
     *
     * @param File    $file    File
     * @param boolean $current Whether the rows of its current content go as well, as for a deleted file
     *
     * @return void
     *
     * @throws DatabaseException If the database fails
     * @throws NoSuchCacheGroupException Never, the group of the pages always exists
     * @throws RuntimeException If a folder of produced files cannot be removed
     */
    public function forget(File $file, bool $current): void
    {
        foreach ($this->repository->ofFile($file->getUid()) as $row) {
            if (!$current && (Field::text($row, 'sha1') === $file->getSha1())) {
                continue;
            }

            $this->discard($row);
        }

        // Another content needs its own results for every crop and width of the pages
        $this->pages->open([self::TAG . $file->getUid()]);
        $this->refresh($file->getUid());
    }

    /**
     * Remove a row, and its folder of produced files if no other row uses it
     *
     * @param array<string, mixed> $row Row
     *
     * @return void
     *
     * @throws DatabaseException If the database fails
     * @throws RuntimeException If the folder cannot be removed
     */
    public function discard(array $row): void
    {
        $this->repository->remove(Field::number($row, 'uid'));
        $sha256 = Field::text($row, 'sha256');
        $recipe = Field::text($row, 'recipe');
        if (!MediaResult::isHash($sha256) || !MediaResult::isHash($recipe)
            || ($this->repository->sharing($sha256, $recipe) !== 0)) {
            return;
        }

        $this->remove(MediaResult::directory($this->configuration, $sha256, $recipe));
    }

    /**
     * Remove a folder of produced files and the folders above it that are empty then, up to the folder "media"
     *
     * @param string $directory Absolute path
     *
     * @return void
     *
     * @throws RuntimeException If a folder cannot be removed
     */
    public function remove(string $directory): void
    {
        GeneralUtility::rmdir($directory, true);
        for ($level = 0; $level < 2; ++$level) {
            $directory = \dirname($directory);
            if (!is_dir($directory) || (scandir($directory) !== ['.', '..']) || !rmdir($directory)) {
                return;
            }
        }
    }

    /**
     * Let the pages showing a file render again
     *
     * @param integer $file Identifier of the file
     *
     * @return void
     *
     * @throws NoSuchCacheGroupException Never, the group of the pages always exists
     */
    public function refresh(int $file): void
    {
        $this->caches->flushCachesInGroupByTag('pages', self::TAG . $file);
    }

    /**
     * Request of the whole file in the widths prepared when a file is added
     *
     * @return MediaRequest
     *
     * @throws UnexpectedValueException If a configured width is not positive
     */
    public function defaultRequest(): MediaRequest
    {
        return new MediaRequest(
            MediaRequest::WHOLE,
            null,
            $this->configuration->widths,
            $this->configuration->preview,
            $this->configuration->target,
        );
    }

    /**
     * Request of an area of an image in widths
     *
     * @param string        $name    Name of the crop variant
     * @param Area|null     $area    Area relative to the image, or NULL for the whole image
     * @param list<integer> $widths  Widths
     * @param boolean       $preview Whether the picture shows a preview, if the configuration allows it
     *
     * @return MediaRequest
     *
     * @throws UnexpectedValueException If a width is not positive
     */
    public function request(string $name, ?array $area, array $widths, bool $preview = true): MediaRequest
    {
        return new MediaRequest(
            $name,
            $area,
            $widths,
            $preview && $this->configuration->preview,
            $this->configuration->target,
        );
    }

    /**
     * Request of the video of an animated GIF
     *
     * @param integer $width Largest width
     *
     * @return MediaRequest
     *
     * @throws UnexpectedValueException Never, the request has no widths
     */
    public function animationRequest(int $width): MediaRequest
    {
        return new MediaRequest(MediaRequest::WHOLE, null, [], false, video: $width);
    }

    /**
     * Whether lean-media takes a file: only with an address, and if the file suits it
     *
     * @param File $file File
     *
     * @return boolean
     *
     * @throws RuntimeException If the storage of the file cannot be found
     */
    public function accepts(File $file): bool
    {
        return $this->configuration->isEnabled() && $this->suits($file);
    }

    /**
     * Whether a file is one for lean-media
     *
     * A file in a public local storage that lean-media can read at the same path, of one of
     * the extensions and without the switch that keeps it from lean-media. The produced files are public, so a file
     * of a storage that is not public never gets any.
     *
     * @param File $file File
     *
     * @return boolean
     *
     * @throws RuntimeException If the storage of the file cannot be found
     */
    private function suits(File $file): bool
    {
        return \in_array(strtolower($file->getExtension()), self::EXTENSIONS, true)
            && ($file->getSha1() !== '')
            && !$file->isMissing()
            && ($file->getStorage()->getDriverType() === 'Local')
            && $file->getStorage()->isPublic()
            && !(bool) $file->getProperty(self::SKIP)
            // A record may name a file that is gone without being marked as missing, as after a copy of a database
            && $file->exists();
    }

    /**
     * The result of a finished row
     *
     * @param array<string, mixed> $row Row
     *
     * @return MediaResult|null Result, or NULL if the row is not done
     */
    private function fromRow(array $row): ?MediaResult
    {
        $sha256 = Field::text($row, 'sha256');
        $recipe = Field::text($row, 'recipe');
        $data = json_decode(Field::text($row, 'result'), true);
        if (!\in_array(Field::text($row, 'state'), ['done', MediaRepository::RENEWING], true) || !\is_array($data)
            || !MediaResult::isHash($sha256) || !MediaResult::isHash($recipe)) {
            return null;
        }

        $data = array_filter($data, \is_string(...), ARRAY_FILTER_USE_KEY);

        return new MediaResult($data, MediaResult::directory($this->configuration, $sha256, $recipe));
    }

    /**
     * Add a row and queue its message
     *
     * @param File         $file    File
     * @param MediaRequest $request Request
     *
     * @return boolean Whether a row was added
     *
     * @throws DatabaseException If the database fails
     * @throws JsonException Never, see MediaRequest::json()
     * @throws MessengerException If the message cannot be queued
     * @throws RuntimeException If the storage of the file cannot be found
     */
    private function queue(File $file, MediaRequest $request): bool
    {
        $uid = $this->repository->add($file->getUid(), $file->getSha1(), $request);
        if ($uid === null) {
            return false;
        }

        $this->bus->dispatch(new ProcessMedium($uid));

        return true;
    }
}
