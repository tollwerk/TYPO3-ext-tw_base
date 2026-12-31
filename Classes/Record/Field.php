<?php

/**
 * Values of a record as text and number
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */

declare(strict_types=1);

namespace Tollwerk\TwBase\Record;

/**
 * Values of a record as text and number
 *
 * A database gives numbers as text or as numbers, depending on its driver, and a missing field is no error: it is an
 * empty text or 0.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */
final class Field
{
    /**
     * Text of a field
     *
     * @param array<mixed> $record Record
     * @param string       $field  Field
     *
     * @return string
     */
    public static function text(array $record, string $field): string
    {
        return self::string($record[$field] ?? '');
    }

    /**
     * Number of a field
     *
     * @param array<mixed> $record Record
     * @param string       $field  Field
     *
     * @return integer
     */
    public static function number(array $record, string $field): int
    {
        return self::integer($record[$field] ?? 0);
    }

    /**
     * Value as text
     *
     * @param mixed $value Value
     *
     * @return string Text, empty for anything that is no scalar value
     */
    public static function string(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }

    /**
     * Value as a number
     *
     * @param mixed $value Value
     *
     * @return integer Number, 0 for anything that is no number
     */
    public static function integer(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }
}
