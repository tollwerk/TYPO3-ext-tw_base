<?php

/**
 * Stands in for the console of TYPO3 and names its arguments
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */

declare(strict_types=1);

$arguments = $_SERVER['argv'] ?? [];
echo implode(' ', array_slice(is_array($arguments) ? array_filter($arguments, is_string(...)) : [], 1));
