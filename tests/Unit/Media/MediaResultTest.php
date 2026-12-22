<?php

/**
 * The result of lean-media becomes the sources of a picture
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
use Tollwerk\TwBase\Media\MediaResult;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * The result of lean-media becomes the sources of a picture
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */
final class MediaResultTest extends UnitTestCase
{
    /**
     * Result of an image in two widths and a crop of another name
     *
     * @var array<string, mixed>
     */
    private const array RESULT = [
        'recipe' => 'abc',
        'renditions' => [
            [
                'crop' => 'default', 'width' => 640, 'height' => 480,
                'fallback' => ['file' => 'default-640.jpg', 'format' => 'jpeg', 'bytes' => 1000],
                'variants' => [
                    ['file' => 'default-640.avif', 'format' => 'avif', 'bytes' => 500],
                    ['file' => 'default-640.webp', 'format' => 'webp', 'bytes' => 700],
                ],
            ],
            [
                'crop' => 'default', 'width' => 320, 'height' => 240,
                'fallback' => ['file' => 'default-320.jpg', 'format' => 'jpeg', 'bytes' => 400],
                'variants' => [
                    ['file' => 'default-320.webp', 'format' => 'webp', 'bytes' => 200],
                    ['file' => 'default-320.jxl', 'format' => 'jxl', 'bytes' => 380],
                    ['file' => '../escape.avif', 'format' => 'avif', 'bytes' => 10],
                    ['file' => 'default-320.bmp', 'format' => 'bmp', 'bytes' => 10],
                    ['file' => '.htaccess', 'format' => 'webp', 'bytes' => 10],
                    ['file' => 'x.php', 'format' => 'webp', 'bytes' => 10],
                    ['file' => '..', 'format' => 'webp', 'bytes' => 10],
                    ['file' => 'a b,c.webp', 'format' => 'webp', 'bytes' => 10],
                ],
            ],
            [
                'crop' => 'default', 'width' => 4000, 'height' => 3000,
                'fallback' => ['file' => 'default-4000.jpg', 'format' => 'jpeg', 'bytes' => 9000],
                'variants' => [],
            ],
            [
                'crop' => 'square', 'width' => 320, 'height' => 320,
                'fallback' => ['file' => 'square-320.jpg', 'format' => 'jpeg', 'bytes' => 300],
                'variants' => [],
            ],
        ],
        'preview' => ['file' => 'preview.svg', 'bytes' => 900],
        'faststart' => null,
    ];

    /**
     * The renditions of a crop up to a width, the narrowest first, with their valid files alone
     *
     * @return void
     */
    #[Test]
    public function renditionsOfACrop(): void
    {
        $renditions = new MediaResult(self::RESULT, '/media')->renditions('default', 1920);

        self::assertSame([320, 640], array_column($renditions, 'width'));
        $narrowest = reset($renditions);
        self::assertNotFalse($narrowest);
        self::assertSame('default-320.jpg', $narrowest['fallback']['file']);
        self::assertSame(['image/webp', 'image/jxl'], array_column($narrowest['variants'], 'type'));
        self::assertSame([], new MediaResult(self::RESULT, '/media')->renditions('wide', 1920));
    }

    /**
     * Each source covers every width, with the fallback where its type is missing, and the sources follow the
     * average share of the bytes of the fallback
     *
     * @return void
     */
    #[Test]
    public function sourcesCoverEveryWidth(): void
    {
        $sources = MediaResult::sources(new MediaResult(self::RESULT, '/media')->renditions('default', 1920));

        // WebP: 0.5 and 0.7, AVIF: 1.0 and 0.5, JPEG XL: 0.95 and 1.0
        self::assertSame(['image/webp', 'image/avif', 'image/jxl'], array_keys($sources));
        self::assertSame([320 => 'default-320.webp', 640 => 'default-640.webp'], $sources['image/webp'] ?? null);
        self::assertSame([320 => 'default-320.jpg', 640 => 'default-640.avif'], $sources['image/avif'] ?? null);
        // A gap at the largest width
        self::assertSame([320 => 'default-320.jxl', 640 => 'default-640.jpg'], $sources['image/jxl'] ?? null);
    }

    /**
     * Every file of a result with its size, without names lean-media does not write
     *
     * @return void
     */
    #[Test]
    public function filesOfAResult(): void
    {
        $files = MediaResult::files(self::RESULT);

        self::assertSame(500, $files['default-640.avif'] ?? null);
        self::assertSame(300, $files['square-320.jpg'] ?? null);
        self::assertSame(900, $files['preview.svg'] ?? null);
        self::assertCount(9, $files);
        self::assertTrue(MediaResult::isHash(str_repeat('0a', 32)));
        self::assertFalse(MediaResult::isHash('../' . str_repeat('a', 61)));
        self::assertFalse(MediaResult::isHash(str_repeat('A', 64)));

        $result = new MediaResult(self::RESULT, '/var/www/public/media/ab/abc/def');
        self::assertSame('preview.svg', $result->preview());
        self::assertNull($result->vector());
        self::assertNull($result->faststart());
        self::assertSame('/var/www/public/media/ab/abc/def/x.svg', $result->path('../x.svg'));
    }
}
