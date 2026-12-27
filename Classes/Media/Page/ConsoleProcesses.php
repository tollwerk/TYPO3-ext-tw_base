<?php

/**
 * Starts the check of a page with the console of TYPO3
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */

declare(strict_types=1);

namespace Tollwerk\TwBase\Media\Page;

use Override;
use Symfony\Component\Process\Exception\InvalidArgumentException;
use Symfony\Component\Process\Exception\LogicException;
use Symfony\Component\Process\Exception\RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Starts the check of a page with the console of TYPO3
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */
final readonly class ConsoleProcesses implements PageProcesses
{
    /**
     * Longest time for a page in seconds
     *
     * @var integer
     */
    private const int TIMEOUT = 300;

    /**
     * Start the check of a page with the console that runs this process
     *
     * @param integer $uid Identifier of the page
     *
     * @return Process Process that has started
     *
     * @throws InvalidArgumentException Never, the timeout is positive
     * @throws LogicException           Never, the process is new
     * @throws RuntimeException         If the process cannot start
     */
    #[Override]
    public function start(int $uid): Process
    {
        $arguments = $_SERVER['argv'] ?? null;
        $console = \is_array($arguments) ? ($arguments[0] ?? null) : null;
        $console = \is_string($console) ? $console : '';
        $process = new Process([PHP_BINARY, $console, 'twbase:media:collect', (string) $uid]);
        $process->setTimeout(self::TIMEOUT);
        $process->start();

        return $process;
    }
}
