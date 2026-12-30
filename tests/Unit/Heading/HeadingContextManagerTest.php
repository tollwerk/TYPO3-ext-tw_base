<?php

/**
 * Heading levels while a page renders
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */

declare(strict_types=1);

namespace Tollwerk\TwBase\Tests\Unit\Heading;

use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use stdClass;
use Tollwerk\TwBase\Heading\HeadingContextManager;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * Heading levels while a page renders
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */
final class HeadingContextManagerTest extends UnitTestCase
{
    /**
     * Headings without level get the next one, and the level returns when a section ends
     *
     * @return void
     */
    public function testLevelsFollowTheNesting(): void
    {
        $manager = new HeadingContextManager(new NullLogger());
        $page = $manager->setUp();
        $section = $manager->setUp();

        self::assertSame(1, $page->level);
        self::assertSame('xx-large', $page->visualType);
        self::assertSame(2, $section->level);
        self::assertSame(3, $manager->nextLevel());
        self::assertSame(5, $manager->nextLevel(5));

        $manager->tearDown($section);
        self::assertSame(1, $manager->currentLevel());
        self::assertSame(2, $manager->setUp()->level);
    }

    /**
     * A heading that skips levels records them
     *
     * @return void
     */
    public function testSkippedLevelsAreRecorded(): void
    {
        $manager = new HeadingContextManager(new NullLogger());

        self::assertSame([1, 2], $manager->setUp(3)->skipped);
        self::assertSame([], $manager->setUp(4)->skipped);
    }

    /**
     * A level counts as skipped after the previous heading, not after the one of the section around
     *
     * @return void
     */
    public function testSectionOnTheSameLevelSkipsNothing(): void
    {
        $manager = new HeadingContextManager(new NullLogger());
        $page = $manager->setUp();
        $manager->setUp();
        $manager->restore($page->marker);

        self::assertSame([], $manager->setUp(3)->skipped);

        $manager->reset();
        self::assertSame([1], $manager->setUp(2)->skipped);
    }

    /**
     * The first heading of each uncached part logs nothing, a skip within a part still does, and the next page starts
     * as before
     *
     * @return void
     */
    public function testUncachedPartsDoNotKnowTheHeadingBefore(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('warning')->with(self::anything(), ['levels' => '4']);
        $manager = new HeadingContextManager($logger);
        $manager->setUp();
        $manager->startUncachedParts();

        $part = new stdClass();
        self::assertSame([], $manager->setUp(3, part: $part)->skipped);
        self::assertSame([4], $manager->setUp(5, part: $part)->skipped);
        self::assertSame([], $manager->setUp(8, part: new stdClass())->skipped);

        $manager->reset();
        self::assertSame([], $manager->setUp()->skipped);
        self::assertSame([], $manager->setUp(2, part: $part)->skipped);
    }

    /**
     * The visual type can differ from the level; omitted or 0, it is the type of the level
     *
     * @return void
     */
    public function testVisualTypeCanDifferFromTheLevel(): void
    {
        $manager = new HeadingContextManager(new NullLogger());

        self::assertSame('xx-large', $manager->setUp(3, 1)->visualType);
        self::assertSame(1, $manager->currentType());
        self::assertSame('x-large', $manager->setUp(2, 0)->visualType);
        self::assertSame(2, $manager->currentType());
        self::assertSame('large', $manager->setUp(3)->visualType);
    }

    /**
     * Levels from HIDDEN_LEVELS on hide the heading at the next level, and levels below six look like six
     *
     * @return void
     */
    public function testHighLevelsHideTheHeading(): void
    {
        $manager = new HeadingContextManager(new NullLogger());
        $manager->setUp(3);

        $hidden = $manager->setUp(HeadingContextManager::HIDDEN_LEVELS);
        self::assertTrue($hidden->hidden);
        self::assertSame(4, $hidden->level);
        self::assertSame('medium', $hidden->visualType);
        self::assertSame('x-small', $manager->setUp(9)->visualType);
    }

    /**
     * After restoring a marker, the type is that of the heading of the restored context
     *
     * @return void
     */
    public function testRestoringATypeWithItsContext(): void
    {
        $manager = new HeadingContextManager(new NullLogger());
        $manager->setUp(1);
        $marker = $manager->currentMarker();
        $manager->setUp(2, 6);
        $manager->setUp(3, 5);

        $manager->restore($marker);
        self::assertSame(1, $manager->currentType());
        $manager->restore('');
        self::assertSame(0, $manager->currentType());
    }

    /**
     * Restoring a marker closes the contexts opened after it
     *
     * @return void
     */
    public function testRestoringAMarker(): void
    {
        $manager = new HeadingContextManager(new NullLogger());
        self::assertSame('', $manager->currentMarker());

        $manager->setUp();
        $marker = $manager->currentMarker();
        $manager->setUp();
        $manager->setUp();
        self::assertSame(3, $manager->currentLevel());

        self::assertSame(1, $manager->restore($marker));
        self::assertSame($marker, $manager->currentMarker());
        self::assertSame(1, $manager->restore(''));
        self::assertSame(0, $manager->restore('', true));
        self::assertSame(0, $manager->restore(''));

        $manager->setUp(2);
        $manager->reset();
        self::assertSame(0, $manager->currentLevel());
        self::assertSame(0, $manager->currentType());
        self::assertSame('', $manager->currentMarker());
    }
}
