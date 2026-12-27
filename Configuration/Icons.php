<?php

/**
 * Icons of tw_base in the backend
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */

declare(strict_types=1);

use TYPO3\CMS\Core\Imaging\IconProvider\SvgIconProvider;

return [
    'module-media-optimization' => [
        'provider' => SvgIconProvider::class,
        'source' => 'EXT:tw_base/Resources/Public/Icons/module-media-optimization.svg',
    ],
];
