<?php

/**
 * Tests of the text of a markup
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */

declare(strict_types=1);

namespace Tollwerk\TwBase\Tests\Unit\Html;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tollwerk\TwBase\Html\PlainText;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * Tests of the text of a markup
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */
final class PlainTextTest extends UnitTestCase
{
    /**
     * A text loses its tags and nothing else
     *
     * @param string $markup Markup
     * @param string $text   Text
     *
     * @return void
     */
    #[Test]
    #[TestWith(['An <abbr title="Subject Matter Expert">SME</abbr>&nbsp;speaks<br/>', 'An SME speaks'])]
    #[TestWith(['Our conference. <3 Follow us', 'Our conference. <3 Follow us'])]
    #[TestWith(["One\n    <!-- <b> -->two &amp; three", 'One two & three'])]
    public function textKeepsEverythingButTheTags(string $markup, string $text): void
    {
        self::assertSame($text, PlainText::of($markup));
    }

    /**
     * The other form keeps the spaces and lines, as in code
     *
     * @return void
     */
    #[Test]
    public function spacedTextKeepsItsLines(): void
    {
        self::assertSame("We <3\n  the web & more ", PlainText::spaced("We <3\n  the <em>web</em> &amp; more "));
    }
}
