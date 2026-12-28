<?php

/**
 * A request to lean-media becomes its recipe and a stable hash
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

use JsonException;
use PHPUnit\Framework\Attributes\Test;
use Tollwerk\TwBase\Exception\UnexpectedValueException;
use Tollwerk\TwBase\Media\MediaRequest;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * A request to lean-media becomes its recipe and a stable hash
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */
final class MediaRequestTest extends UnitTestCase
{
    /**
     * The widths are sorted and unique, so the same widths in another order are the same request
     *
     * @return void
     *
     * @throws JsonException Never
     * @throws UnexpectedValueException Never
     */
    #[Test]
    public function widthsAreSortedAndUnique(): void
    {
        $request = new MediaRequest(MediaRequest::WHOLE, null, [960, 320, 960], true);

        self::assertSame([320, 960], $request->widths);
        self::assertSame((new MediaRequest('x', null, [320, 960], true))->hash(), $request->hash());
        self::assertNotSame((new MediaRequest('x', null, [320, 960], false))->hash(), $request->hash());
        self::assertSame(
            '{"crops":[{"name":"default","x":0.0,"y":0.0,"width":1.0,"height":1.0}],"widths":[320,960],"preview":true}',
            $request->json(),
        );

        // A target of its own is part of the recipe and of its hash
        $target = new MediaRequest(MediaRequest::WHOLE, null, [320, 960], true, 70.0);
        self::assertSame(70.0, $target->recipe()['target'] ?? null);
        self::assertNotSame($target->hash(), $request->hash());

        // So is the video of an animated GIF
        $video = new MediaRequest(MediaRequest::WHOLE, null, [], false, video: 1200);
        self::assertStringEndsWith('"widths":[],"preview":false,"video":1200}', $video->json());
    }

    /**
     * The name of a crop variant keeps the letters lean-media allows
     *
     * @return void
     */
    #[Test]
    public function namesKeepAllowedLetters(): void
    {
        self::assertSame('desktop', MediaRequest::name('desktop'));
        self::assertSame('wide-2_1', MediaRequest::name('wide 2_1'));
        self::assertSame('Quer-format', MediaRequest::name('__Quer.format'));
        self::assertSame(MediaRequest::WHOLE, MediaRequest::name('äöü'));
        self::assertSame(64, \strlen(MediaRequest::name(str_repeat('a', 80))));
    }

    /**
     * A crop stays inside the image, as lean-media demands, and an empty area is the whole image
     *
     * @return void
     *
     * @throws UnexpectedValueException Never
     */
    #[Test]
    public function cropsStayInsideTheImage(): void
    {
        $request = new MediaRequest('wide', ['x' => 0.5, 'y' => -0.1, 'width' => 0.6, 'height' => 1.2], [320], true);
        self::assertSame(['name' => 'wide', 'x' => 0.5, 'y' => 0.0, 'width' => 0.5, 'height' => 1.0], $request->crop);

        $request = new MediaRequest('wide', ['x' => 0.2, 'y' => 0.2, 'width' => 0.0, 'height' => 0.5], [320], true);
        self::assertSame(MediaRequest::WHOLE, $request->crop['name']);
        self::assertSame(1.0, $request->crop['width']);
    }

    /**
     * A width below 1 is refused
     *
     * @return void
     *
     * @throws UnexpectedValueException Expected
     */
    #[Test]
    public function widthsBelowOneAreRefused(): void
    {
        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionCode(1797000004);

        new MediaRequest(MediaRequest::WHOLE, null, [320, 0], true);
    }
}
