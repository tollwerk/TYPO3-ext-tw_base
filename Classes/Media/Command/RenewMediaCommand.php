<?php

/**
 * Lets lean-media produce finished results anew
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2027 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://github.com/tollwerk/TYPO3-ext-tw_base
 */

declare(strict_types=1);

namespace Tollwerk\TwBase\Media\Command;

use DateMalformedStringException;
use DateTimeImmutable;
use Doctrine\DBAL\Exception as DatabaseException;
use Override;
use RuntimeException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Exception\InvalidArgumentException;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Messenger\Exception\ExceptionInterface as MessengerException;
use Tollwerk\TwBase\Media\MediaConfiguration;
use Tollwerk\TwBase\Media\MediaRenewal;

/**
 * Lets lean-media produce finished results anew, as with a new version of it
 *
 * Each run fills the queue up to the limit and ends. Run it regularly with the same date until nothing is left.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2027 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://github.com/tollwerk/TYPO3-ext-tw_base
 */
#[AsCommand('twbase:media:renew', 'Let lean-media produce finished images and vector graphics anew')]
final class RenewMediaCommand extends Command
{
    /**
     * Most results being renewed at the same time by default
     *
     * @var integer
     */
    private const int LIMIT = 20;

    /**
     * Constructor
     *
     * @param MediaConfiguration $configuration Settings
     * @param MediaRenewal       $renewal       Renewal of results
     */
    public function __construct(
        private readonly MediaConfiguration $configuration,
        private readonly MediaRenewal $renewal,
    ) {
        parent::__construct();
    }

    /**
     * Configure the argument and the options
     *
     * @return void
     *
     * @throws InvalidArgumentException Never, the argument and the options are new
     */
    #[Override]
    protected function configure(): void
    {
        $this->addArgument(
            'before',
            InputArgument::REQUIRED,
            'Only results finished before this date, such as "2027-01-31 12:00"; the date of the new lean-media',
        );
        $this->addOption(
            'limit',
            null,
            InputOption::VALUE_REQUIRED,
            'Most results being renewed at the same time',
            self::LIMIT,
        );
        $this->addOption('dry-run', null, InputOption::VALUE_NONE, 'Only count the results');
    }

    /**
     * Queue the results
     *
     * @param InputInterface  $input  Input
     * @param OutputInterface $output Output
     *
     * @return integer Exit code: 0, or 2 for a wrong date or limit and without a connection
     *
     * @throws DatabaseException If the database fails
     * @throws InvalidArgumentException Never, the argument and the options exist
     * @throws MessengerException If a message cannot be queued
     * @throws RuntimeException If the storage of a file cannot be found
     */
    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $limit = filter_var($input->getOption('limit'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $before = self::timestamp($input->getArgument('before'));
        if (($limit === false) || ($before === null)) {
            $output->writeln(
                ($limit === false) ? 'The option "limit" needs a whole number from 1' : 'The date is not valid',
            );

            return self::INVALID;
        }

        $queued = 0;
        if ($input->getOption('dry-run') !== true) {
            if (!$this->configuration->isEnabled()) {
                $output->writeln('lean-media has no address, nothing can be renewed');

                return self::INVALID;
            }

            $queued = $this->renewal->queue($before, $limit);
        }

        $output->writeln(\sprintf(
            '%d results queued, %d in renewal, %d left',
            $queued,
            $this->renewal->active(),
            \count($this->renewal->candidates($before)),
        ));

        return self::SUCCESS;
    }

    /**
     * Timestamp of a date
     *
     * @param mixed $date Date
     *
     * @return integer|null Timestamp, or NULL if it is no date
     */
    private static function timestamp(mixed $date): ?int
    {
        try {
            return (\is_string($date) && (trim($date) !== '')) ? new DateTimeImmutable($date)->getTimestamp() : null;
        } catch (DateMalformedStringException) {
            return null;
        }
    }
}
