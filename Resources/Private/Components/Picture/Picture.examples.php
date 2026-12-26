<?php

/**
 * Examples of the output of the view helper "base:picture", which has no template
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
            'label' => 'Picture in several widths',
            'source' => '<base:picture image="{image}" srcset="320w, 640w" sizes="50vw" alt="" />',
            'arguments' => [
                'image' => ['record' => 'sys_file_reference', 'uid' => 8, 'model' => FileReference::class],
            ],
        ],
    ],
];
