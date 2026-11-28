<?php

/**
 * Examples of the attribution of a file
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */

declare(strict_types=1);

use TYPO3\CMS\Core\Resource\FileReference;

return [
    'examples' => [
        'default' => [
            'label' => 'Source, creator, year and licence',
            'arguments' => [
                'file' => ['record' => 'sys_file_reference', 'uid' => 1, 'model' => FileReference::class],
            ],
        ],
    ],
];
