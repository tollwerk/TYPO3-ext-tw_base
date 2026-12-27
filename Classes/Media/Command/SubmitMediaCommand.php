<?php

/**
 * Queues every file that lean-media handles, as after an import
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */

declare(strict_types=1);

namespace Tollwerk\TwBase\Media\Command;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Exception as DatabaseException;
use JsonException;
use Override;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Exception\InvalidArgumentException;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Messenger\Exception\ExceptionInterface as MessengerException;
use Throwable;
use Tollwerk\TwBase\Exception\UnexpectedValueException;
use Tollwerk\TwBase\Media\MediaRepository;
use Tollwerk\TwBase\Media\MediaService;
use Tollwerk\TwBase\Media\Page\PageRegister;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Resource\ResourceFactory;

/**
 * Queues every file that lean-media handles, as after an import, and picks up lost rows
 *
 * Each file gets the request of a newly added file; a file that has it already is left alone, so the command can run
 * again at any time. An unfinished row without a change for an hour lost its message, as with a worker that stopped
 * in a step, and goes into the queue again. With "--retry" the failed rows go, so their files get a new job.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */
#[AsCommand('twbase:media:submit', 'Queue every image, vector graphic, MP4 and MP3 file for lean-media')]
final class SubmitMediaCommand extends Command
{
    /**
     * Constructor
     *
     * @param MediaService    $media       Results of lean-media
     * @param MediaRepository $repository  Rows of results
     * @param PageRegister    $pages       Pages the crawler checks
     * @param ConnectionPool  $connections Database connections
     * @param ResourceFactory $resources   Files
     */
    public function __construct(
        private readonly MediaService $media,
        private readonly MediaRepository $repository,
        private readonly PageRegister $pages,
        private readonly ConnectionPool $connections,
        private readonly ResourceFactory $resources,
    ) {
        parent::__construct();
    }

    /**
     * Configure the options
     *
     * @return void
     *
     * @throws InvalidArgumentException Never, the option is new
     */
    #[Override]
    protected function configure(): void
    {
        $this->addOption('retry', null, InputOption::VALUE_NONE, 'Submit the files of failed rows again');
    }

    /**
     * Queue the files
     *
     * @param InputInterface  $input  Input
     * @param OutputInterface $output Output
     *
     * @return integer Exit code: 0, or 1 if a file was skipped for an error
     *
     * @throws DatabaseException If the database fails
     * @throws InvalidArgumentException Never, the option exists
     * @throws JsonException Never, see MediaRequest::json()
     * @throws MessengerException If a message cannot be queued
     * @throws UnexpectedValueException If a configured width is not positive
     */
    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if ($input->getOption('retry') === true) {
            $files = $this->repository->removeFailed();
            // The crawler requests again what only the pages of these files ask for, such as a crop
            $this->pages->open(array_map(static fn(int $file): string => MediaService::TAG . $file, $files));
            $output->writeln(\sprintf('%d failed rows removed', \count($files)));
        }

        $output->writeln(\sprintf('%d lost rows queued again', $this->media->resume()));
        $query = $this->connections->getQueryBuilderForTable('sys_file');
        // All identifiers first: a result still open would lock the database of SQLite against the rows to add
        $uids = $query->select('uid')->from('sys_file')
            ->where($query->expr()->in(
                'extension',
                $query->createNamedParameter(MediaService::EXTENSIONS, ArrayParameterType::STRING),
            ))
            ->andWhere($query->expr()->eq('missing', 0))
            ->orderBy('uid')
            ->executeQuery()->fetchFirstColumn();
        $queued = 0;
        $skipped = 0;
        $request = $this->media->defaultRequest();
        foreach (array_filter($uids, is_numeric(...)) as $uid) {
            try {
                $queued += (int) $this->media->submit($this->resources->getFileObject((int) $uid), $request);
            } catch (Throwable $exception) {
                $output->writeln(\sprintf('File %d skipped: %s', $uid, $exception->getMessage()));
                ++$skipped;
            }
        }

        $output->writeln(\sprintf('%d files queued', $queued));

        return ($skipped === 0) ? self::SUCCESS : self::FAILURE;
    }
}
