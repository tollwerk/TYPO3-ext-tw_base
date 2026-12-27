<?php

/**
 * The check of a page starts in a process of its own
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */

declare(strict_types=1);

namespace Tollwerk\TwBase\Tests\Unit\Media;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Symfony\Component\Console\Exception\LogicException;
use Symfony\Component\Process\Exception\ExceptionInterface;
use Tollwerk\TwBase\Media\Command\CollectPageCommand;
use Tollwerk\TwBase\Media\Page\ConsoleProcesses;
use Tollwerk\TwBase\Media\Page\PageCollector;

/**
 * The check of a page starts in a process of its own
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */
final class ConsoleProcessesTest extends TestCase
{
    /**
     * The process runs the console of this one with the command that checks a page
     *
     * @return void
     *
     * @throws ExceptionInterface If the process fails
     * @throws LogicException Never, the command has a name
     */
    #[Test]
    public function theConsoleChecksThePage(): void
    {
        $arguments = $_SERVER['argv'] ?? [];
        $_SERVER['argv'] = [__DIR__ . '/Fixtures/console.php'];
        $process = new ConsoleProcesses()->start(7);
        $_SERVER['argv'] = $arguments;
        $process->wait();
        $collector = new ReflectionClass(PageCollector::class)->newInstanceWithoutConstructor();

        self::assertSame(new CollectPageCommand($collector)->getName() . ' 7', $process->getOutput());
    }
}
