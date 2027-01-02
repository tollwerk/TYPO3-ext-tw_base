<?php

/**
 * Removes the results of lean-media that no page uses any more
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

use Doctrine\DBAL\Exception as DatabaseException;
use Override;
use RuntimeException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Exception\InvalidArgumentException;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Tollwerk\TwBase\Media\MediaService;
use Tollwerk\TwBase\Media\OutdatedMedia;
use Tollwerk\TwBase\Record\Field;
use TYPO3\CMS\Core\Cache\Exception\NoSuchCacheGroupException;

/**
 * Removes the results of lean-media that no page uses any more
 *
 * It only reports them, until the option "--delete" removes them.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2027 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://github.com/tollwerk/TYPO3-ext-tw_base
 */
#[AsCommand('twbase:media:clean', 'Report or remove results of lean-media that no page uses any more')]
final class CleanMediaCommand extends Command
{
    /**
     * Days a folder without a row stays by default
     *
     * @var integer
     */
    private const int DAYS = 30;

    /**
     * Constructor
     *
     * @param OutdatedMedia $outdated Results no page uses
     * @param MediaService  $media    Results of lean-media
     */
    public function __construct(private readonly OutdatedMedia $outdated, private readonly MediaService $media)
    {
        parent::__construct();
    }

    /**
     * Configure the options
     *
     * @return void
     *
     * @throws InvalidArgumentException Never, the options are new
     */
    #[Override]
    protected function configure(): void
    {
        $this->addOption('delete', null, InputOption::VALUE_NONE, 'Remove them instead of reporting them');
        $this->addOption('days', null, InputOption::VALUE_REQUIRED, 'Least age of a folder in days', self::DAYS);
    }

    /**
     * Report or remove the results
     *
     * @param InputInterface  $input  Input
     * @param OutputInterface $output Output
     *
     * @return integer Exit code
     *
     * @throws DatabaseException If the database fails
     * @throws InvalidArgumentException Never, the options exist
     * @throws NoSuchCacheGroupException Never, the group of the pages always exists
     * @throws RuntimeException If a folder cannot be removed
     */
    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $days = filter_var($input->getOption('days'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        if ($days === false) {
            $output->writeln('The option "days" needs a whole number from 0');

            return self::INVALID;
        }

        $delete = $input->getOption('delete') === true;
        $rows = $this->outdated->rows();
        $folders = $this->outdated->folders($days);
        foreach ($delete ? $rows : [] as $row) {
            $this->media->discard($row);
            $this->media->refresh(Field::number($row, 'file'));
        }

        foreach ($delete ? array_keys($folders) : [] as $folder) {
            $this->media->remove($folder);
        }

        $output->writeln(\sprintf('%d results with a former quality target', \count($rows)));
        $output->writeln(\sprintf(
            '%d folders without a result for at least %d days, %.1f MB',
            \count($folders),
            $days,
            array_sum($folders) / 1_000_000,
        ));
        $output->writeln($delete ? 'Removed' : 'Nothing removed, "--delete" removes them');

        return self::SUCCESS;
    }
}
