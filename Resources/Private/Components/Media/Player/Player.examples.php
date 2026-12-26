<?php

/**
 * Examples of the player of a video or audio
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

$reference = static fn(int $uid): array => [
    'record' => 'sys_file_reference',
    'uid' => $uid,
    'model' => FileReference::class,
];

return [
    'examples' => [
        'video' => [
            'label' => 'Video with a still image and captions',
            'arguments' => [
                'type' => 'video',
                'sources' => [$reference(7)],
                'poster' => $reference(8),
                'tracks' => [[
                    'data' => ['uid' => 1, 'kind' => 'captions', 'language' => 'de', 'render' => 1],
                    'files' => [$reference(16)],
                ]],
                'language' => 'de',
            ],
        ],
        'audio' => [
            'label' => 'Audio',
            'arguments' => ['type' => 'audio', 'sources' => [$reference(11)], 'language' => 'de'],
        ],
    ],
];
