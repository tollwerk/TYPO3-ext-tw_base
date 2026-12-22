<?php

/**
 * The preview goes into the page with its shapes alone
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
use Tollwerk\TwBase\Media\Preview;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * The preview goes into the page with its shapes alone
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */
final class PreviewTest extends UnitTestCase
{
    /**
     * A preview of lean-media keeps its shapes and loses its filter with the identifier "b"
     *
     * @return void
     */
    #[Test]
    public function previewsKeepTheirShapes(): void
    {
        $markup = Preview::markup((string) file_get_contents(__DIR__ . '/Fixtures/preview.svg'));

        self::assertIsString($markup);
        self::assertStringStartsWith('<svg class="Picture__preview" aria-hidden="true" focusable="false"', $markup);
        self::assertStringContainsString('viewBox="0 0 1024 768"', $markup);
        self::assertSame(19, substr_count($markup, '<ellipse'));
        self::assertSame(1, substr_count($markup, '<circle'));
        self::assertStringContainsString('<g fill-opacity=".502" transform="matrix(4 0 0 4 2 2)">', $markup);
        self::assertStringNotContainsString('filter', $markup);
        self::assertStringNotContainsString('id=', $markup);
    }

    /**
     * Scripts, links, styles, event handlers and references leave nothing behind
     *
     * @return void
     */
    #[Test]
    public function foreignContentIsDropped(): void
    {
        $markup = Preview::markup(<<<'SVG'
            <svg xmlns="http://www.w3.org/2000/svg" xmlns:x="http://www.w3.org/1999/xlink" viewBox="0 0 10 10"
                onload="a()">
            <script>alert(1)</script><style>*{}</style>
            <a x:href="javascript:b()"><rect width="1" height="1"/></a>
            <rect width="2" height="2" fill="url(https://example.org/#x)" onclick="c()" style="fill:red"/>
            <foreignObject><div xmlns="http://www.w3.org/1999/xhtml">d</div></foreignObject>
            <ellipse cx="5" cy="5" rx="1&quot; onmouseover=&quot;e()" ry="2"/>
            </svg>
            SVG);

        self::assertSame('<svg class="Picture__preview" aria-hidden="true" focusable="false"'
            . ' preserveAspectRatio="xMidYMid slice" viewBox="0 0 10 10"><rect width="2" height="2"/>'
            . '<ellipse cx="5" cy="5" ry="2"/></svg>', $markup);
    }

    /**
     * No SVG, an SVG outside its namespace, no view box or too many bytes give no preview
     *
     * @return void
     */
    #[Test]
    public function invalidPreviewsAreLeftOut(): void
    {
        self::assertNull(Preview::markup('no xml'));
        self::assertNull(Preview::markup('<html xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1 1"/>'));
        self::assertNull(Preview::markup('<svg xmlns="http://www.w3.org/2000/svg" width="1" height="1"/>'));
        self::assertNull(Preview::markup('<svg viewBox="0 0 1 1"><rect width="1" height="1"/></svg>'));
        self::assertNull(Preview::markup('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1 1">'
            . str_repeat('<rect/>', 3000) . '</svg>'));
        self::assertNull(Preview::markup('<!DOCTYPE svg [<!ENTITY a SYSTEM "file:///etc/passwd">]>'
            . '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1 1"><g fill="&a;"/></svg>'));
    }
}
