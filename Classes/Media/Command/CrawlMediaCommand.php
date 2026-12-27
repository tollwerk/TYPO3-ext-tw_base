<?php

/**
 * Finds every medium the pages of the website need and requests it from lean-media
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

use Doctrine\DBAL\Exception as DatabaseException;
use InvalidArgumentException as InvalidPathException;
use Override;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Exception\InvalidArgumentException;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Process\Exception\ExceptionInterface as ProcessException;
use Symfony\Component\Process\Exception\LogicException as ProcessLogicException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;
use Tollwerk\TwBase\Media\MediaConfiguration;
use Tollwerk\TwBase\Media\Page\PageProcesses;
use Tollwerk\TwBase\Media\Page\PageRegister;
use TYPO3\CMS\Core\Locking\Exception as LockException;
use TYPO3\CMS\Core\Locking\LockFactory;
use TYPO3\CMS\Core\Locking\LockingStrategyInterface;
use TYPO3\CMS\Core\Site\SiteFinder;

/**
 * Finds every medium the pages of the website need and requests it from lean-media
 *
 * It starts with the home page and the sitemap of every language, follows the links and renders each page that is due,
 * a few at a time and with the lowest priority. It ends when no page is due, so it runs again and again in the
 * background; a second one at the same time ends at once. After a stop the next run continues with the pages left.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */
#[AsCommand('twbase:media:crawl', 'Request every medium the pages of the website need from lean-media')]
final class CrawlMediaCommand extends Command
{
    /**
     * Pause between two looks at the processes in microseconds
     *
     * @var integer
     */
    private const int PAUSE = 50000;

    /**
     * Constructor
     *
     * @param MediaConfiguration $configuration Settings
     * @param PageRegister       $register      Pages
     * @param PageProcesses      $processes     Starts the check of a page
     * @param SiteFinder         $sites         Sites
     * @param LockFactory        $locks         Locks
     * @param LoggerInterface    $logger        Log
     */
    public function __construct(
        private readonly MediaConfiguration $configuration,
        private readonly PageRegister $register,
        private readonly PageProcesses $processes,
        private readonly SiteFinder $sites,
        private readonly LockFactory $locks,
        private readonly LoggerInterface $logger,
    ) {
        parent::__construct();
    }

    /**
     * Register the option
     *
     * @return void
     *
     * @throws InvalidArgumentException Never, the mode is valid
     */
    #[Override]
    protected function configure(): void
    {
        $this->addOption('parallel', 'p', InputOption::VALUE_REQUIRED, 'Pages rendered at the same time', '2');
    }

    /**
     * Check every page that is due
     *
     * @param InputInterface  $input  Input
     * @param OutputInterface $output Output
     *
     * @return integer Exit code
     *
     * @throws DatabaseException        If the database fails
     * @throws InvalidArgumentException Never, the option exists
     * @throws InvalidPathException     Never, see seed()
     * @throws LockException            If the lock cannot be created
     * @throws ProcessException         If a process cannot start
     */
    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if (!$this->configuration->isEnabled()) {
            $output->writeln('lean-media has no address, there is nothing to request');

            return self::SUCCESS;
        }

        $lock = $this->locks->createLocker('tw_base_media_crawl');
        try {
            $lock->acquire(LockingStrategyInterface::LOCK_CAPABILITY_EXCLUSIVE
                | LockingStrategyInterface::LOCK_CAPABILITY_NOBLOCK);
        } catch (LockException) {
            $output->writeln('Another crawler is at work');

            return self::SUCCESS;
        }

        try {
            // Behind the pages of the visitors and the backend; the processes inherit it
            proc_nice(19);
            $this->register->clean();
            $this->seed();
            $parallel = $input->getOption('parallel');
            $number = $this->crawl(max(1, is_numeric($parallel) ? (int) $parallel : 1));
            if ($number > 0) {
                $output->writeln(\sprintf('%d pages checked', $number));
                if ($this->register->isFull()) {
                    $this->logger->warning('The crawler knows {number} pages and takes no more', [
                        'number' => PageRegister::MAX_PAGES,
                    ]);
                }
            }
        } finally {
            $lock->release();
        }

        return self::SUCCESS;
    }

    /**
     * Add the home page and the sitemap of every language
     *
     * @return void
     *
     * @throws DatabaseException     If the database fails
     * @throws InvalidPathException Never, the path begins with a slash
     */
    private function seed(): void
    {
        foreach ($this->sites->getAllSites() as $site) {
            foreach ($site->getLanguages() as $language) {
                $base = $language->getBase();
                if (($base->getHost() === '') || ($base->getScheme() === '')) {
                    // Without a host in the settings of the site there is no address to render
                    continue;
                }

                $this->register->add((string) $base);
                $this->register->add((string) $base->withPath(rtrim($base->getPath(), '/') . '/sitemap.xml'));
            }
        }
    }

    /**
     * Check the pages that are due and those found on the way, each once
     *
     * @param integer $parallel Pages at the same time
     *
     * @return integer Number of pages
     *
     * @throws DatabaseException If the database fails
     * @throws ProcessException  If a process cannot start
     */
    private function crawl(int $parallel): int
    {
        $seen = [];
        $running = [];
        do {
            $due = array_values(array_diff($this->register->due(), array_keys($seen)));
            while (($due !== []) || ($running !== [])) {
                while (($due !== []) && (\count($running) < $parallel)) {
                    $uid = array_shift($due);
                    $seen[$uid] = true;
                    // Before the process reads it: a change after a failure must not count as checked
                    $page = $this->register->page($uid);
                    $running[$uid] = [$this->processes->start($uid), $page];
                }

                usleep(self::PAUSE);
                foreach ($running as $uid => [$process, $page]) {
                    if ($this->isRunning($process, $uid, $page)) {
                        continue;
                    }

                    unset($running[$uid]);
                }
            }

            $more = array_diff($this->register->due(), array_keys($seen)) !== [];
        } while ($more);

        return \count($seen);
    }

    /**
     * Whether a process still runs; a page whose process fails is marked
     *
     * @param Process                                    $process Process
     * @param integer                                    $uid     Identifier of its page
     * @param array{url: string, revision: integer}|null $page    Page before the process started
     *
     * @return boolean
     *
     * @throws DatabaseException     If the database fails
     * @throws ProcessLogicException Never, the process has started
     */
    private function isRunning(Process $process, int $uid, ?array $page): bool
    {
        try {
            $process->checkTimeout();
            if ($process->isRunning()) {
                return true;
            }

            $error = $process->isSuccessful() ? '' : trim($process->getErrorOutput() . ' ' . $process->getOutput());
            $failed = !$process->isSuccessful();
        } catch (ProcessTimedOutException $exception) {
            $error = $exception->getMessage();
            $failed = true;
        }

        if ($failed && ($page !== null)) {
            $this->register->save($uid, $page['revision'], 'failed');
            $this->logger->error('The media of {url} cannot be collected: {error}', [
                'url' => $page['url'],
                'error' => mb_substr($error, 0, 2000),
            ]);
        }

        return false;
    }
}
