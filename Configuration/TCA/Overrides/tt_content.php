<?php

/**
 * Visual type and language of the headings of content elements, and the elements for video and audio with their text
 * tracks and transcripts
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */

declare(strict_types=1);

use Tollwerk\TwBase\Localization\LanguageItems;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;

if (!defined('TYPO3')) {
    die();
}

// A site package places the fields in the palettes "header" and "headers" when its templates output them
ExtensionManagementUtility::addTCAcolumns('tt_content', [
    'tx_twbase_heading_type' => [
        'label' => 'tw_base.db:tt_content.tx_twbase_heading_type',
        'exclude' => true,
        'config' => [
            'type' => 'select',
            'renderType' => 'selectSingle',
            'items' => [
                ['label' => 'tw_base.db:tt_content.tx_twbase_heading_type.0', 'value' => 0],
                ['label' => 'tw_base.db:tt_content.tx_twbase_heading_type.1', 'value' => 1],
                ['label' => 'tw_base.db:tt_content.tx_twbase_heading_type.2', 'value' => 2],
                ['label' => 'tw_base.db:tt_content.tx_twbase_heading_type.3', 'value' => 3],
                ['label' => 'tw_base.db:tt_content.tx_twbase_heading_type.4', 'value' => 4],
                ['label' => 'tw_base.db:tt_content.tx_twbase_heading_type.5', 'value' => 5],
                ['label' => 'tw_base.db:tt_content.tx_twbase_heading_type.6', 'value' => 6],
            ],
            'default' => 0,
        ],
    ],
    'tx_twbase_heading_language' => [
        'label' => 'tw_base.db:tt_content.tx_twbase_heading_language',
        'exclude' => true,
        'config' => [
            'type' => 'select',
            'renderType' => 'selectSingle',
            'items' => [['label' => 'tw_base.db:language.current', 'value' => '']],
            'itemsProcessors' => [10 => ['class' => LanguageItems::class]],
            'default' => '',
        ],
    ],
]);

// Video and audio from the own server, as in tw_base 4.x: the sources, a still image for the video and the text
// tracks; the text is the fallback for browsers without the element
ExtensionManagementUtility::addTCAcolumns('tt_content', [
    'tx_twbase_tracks' => [
        'label' => 'tw_base.db:tt_content.tx_twbase_tracks',
        'exclude' => true,
        'config' => [
            'type' => 'inline',
            'foreign_table' => 'tx_twbase_track',
            'foreign_field' => 'parent',
            'foreign_sortby' => 'sorting',
            'appearance' => ['collapseAll' => true, 'useSortable' => true],
        ],
    ],
]);
$media = [
    'video' => 'assets, image;tw_base.db:tt_content.image.poster, tx_twbase_tracks',
    'audio' => 'assets, tx_twbase_tracks',
];
foreach ($media as $medium => $fields) {
    ExtensionManagementUtility::addRecordType(
        [
            'label' => 'tw_base.db:tt_content.CType.twbase_' . $medium,
            'description' => 'tw_base.db:tt_content.CType.twbase_' . $medium . '.description',
            'value' => 'twbase_' . $medium,
            'icon' => ($medium === 'video') ? 'mimetypes-media-video' : 'content-audio',
            'group' => 'default',
        ],
        '--palette--;;headers, bodytext;tw_base.db:tt_content.bodytext.' . $medium
            . ', --div--;core.form.tabs:media, ' . $fields
            . ', --div--;core.form.tabs:appearance, --palette--;;frames, --palette--;;appearanceLinks'
            . ', --div--;core.form.tabs:categories, categories, --div--;core.form.tabs:extended',
        ['columnsOverrides' => [
            'bodytext' => ['config' => ['enableRichtext' => true]],
            'assets' => ['config' => [
                'allowed' => ($medium === 'video') ? 'mp4, webm, ogv, m3u8' : 'mp3, m4a, ogg, oga, wav',
            ]],
        ]],
    );
}
