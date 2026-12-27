<?php

/**
 * Reports the state of lean-media and of the results, for operators and monitoring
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
use Override;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Tollwerk\TwBase\Exception\RuntimeException;
use Tollwerk\TwBase\Exception\UnexpectedValueException;
use Tollwerk\TwBase\Media\LeanMedia;
use Tollwerk\TwBase\Media\MediaConfiguration;
use Tollwerk\TwBase\Media\MediaRepository;
use Tollwerk\TwBase\Media\Page\PageRegister;

/**
 * Reports the state of lean-media and of the results, for operators and monitoring
 *
 * Exit code 0 if lean-media answers, every tool passes its self-test and no result failed; 1 otherwise; 2 if the
 * connection is off. The errors of failed results are in the log of TYPO3 and in the table tx_twbase_media.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */
#[AsCommand('twbase:media:status', 'Report the state of lean-media and of its results')]
final class MediaStatusCommand extends Command
{
    /**
     * Constructor
     *
     * @param MediaConfiguration $configuration Settings
     * @param LeanMedia          $leanMedia     lean-media
     * @param MediaRepository    $repository    Results
     * @param PageRegister       $pages         Pages the crawler checks
     */
    public function __construct(
        private readonly MediaConfiguration $configuration,
        private readonly LeanMedia $leanMedia,
        private readonly MediaRepository $repository,
        private readonly PageRegister $pages,
    ) {
        parent::__construct();
    }

    /**
     * Report the state
     *
     * @param InputInterface  $input  Input
     * @param OutputInterface $output Output
     *
     * @return integer Exit code
     *
     * @throws DatabaseException If the database fails
     */
    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if (!$this->configuration->isEnabled()) {
            $output->writeln('lean-media has no address, images come from TYPO3 alone');

            return 2;
        }

        try {
            $failing = $this->leanMedia->failingTools();
            $healthy = $failing === '';
            $output->writeln($healthy ? 'lean-media: every tool passes' : 'lean-media: failing tools: ' . $failing);
        } catch (RuntimeException|UnexpectedValueException $exception) {
            $healthy = false;
            $output->writeln($exception->getMessage());
        }

        $states = $this->repository->states();
        ksort($states);
        foreach ($states as $state => $number) {
            $output->writeln(\sprintf('%s: %d', $state, $number));
        }

        foreach ($this->pages->counts() as $state => $number) {
            $output->writeln(\sprintf('pages %s: %d', $state, $number));
        }

        return ($healthy && (($states['failed'] ?? 0) === 0)) ? self::SUCCESS : self::FAILURE;
    }
}
