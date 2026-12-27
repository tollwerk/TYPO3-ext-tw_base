<?php

/**
 * Renders one page of the register for the crawler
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

use Override;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Exception\InvalidArgumentException;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;
use Tollwerk\TwBase\Media\Page\PageCollector;

/**
 * Renders one page of the register for the crawler
 *
 * The command twbase:media:crawl starts it in a process for each page.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */
#[AsCommand('twbase:media:collect', 'Collect the media of one page, for twbase:media:crawl', hidden: true)]
final class CollectPageCommand extends Command
{
    /**
     * Constructor
     *
     * @param PageCollector $collector Renders a page
     */
    public function __construct(private readonly PageCollector $collector)
    {
        parent::__construct();
    }

    /**
     * Register the argument
     *
     * @return void
     *
     * @throws InvalidArgumentException Never, the mode is valid
     */
    #[Override]
    protected function configure(): void
    {
        $this->addArgument('page', InputArgument::REQUIRED, 'Identifier of the page in the register');
    }

    /**
     * Render the page
     *
     * @param InputInterface  $input  Input
     * @param OutputInterface $output Output
     *
     * @return integer Exit code
     *
     * @throws InvalidArgumentException Never, the argument exists
     * @throws Throwable                If the page cannot be rendered
     */
    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $page = $input->getArgument('page');
        $this->collector->collect(is_numeric($page) ? (int) $page : 0);

        return self::SUCCESS;
    }
}
