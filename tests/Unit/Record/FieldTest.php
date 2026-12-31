<?php

/**
 * Tests of the values of a record
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */

declare(strict_types=1);

namespace Tollwerk\TwBase\Tests\Unit\Record;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tollwerk\TwBase\Record\Field;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * Tests of the values of a record
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */
final class FieldTest extends UnitTestCase
{
    /**
     * A value of any type is a text and a number
     *
     * @param mixed   $value  Value of the field
     * @param string  $text   Text
     * @param integer $number Number
     *
     * @return void
     */
    #[Test]
    #[TestWith(['12', '12', 12])]
    #[TestWith([12, '12', 12])]
    #[TestWith(['Titel', 'Titel', 0])]
    #[TestWith([null, '', 0])]
    #[TestWith([['1'], '', 0])]
    public function valueIsATextAndANumber(mixed $value, string $text, int $number): void
    {
        self::assertSame($text, Field::text(['field' => $value], 'field'));
        self::assertSame($number, Field::number(['field' => $value], 'field'));
    }

    /**
     * A missing field is empty and 0
     *
     * @return void
     */
    #[Test]
    public function missingFieldIsEmpty(): void
    {
        self::assertSame('', Field::text([], 'field'));
        self::assertSame(0, Field::number([], 'field'));
    }
}
