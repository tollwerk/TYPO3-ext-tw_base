<?php

/**
 * Text tracks and transcripts of a video or an audio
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

$tab = '--div--;core.form.tabs:access, hidden';
$track = '--palette--;;track, file, ' . $tab;

return [
    'ctrl' => [
        'title' => 'tw_base.db:tx_twbase_track',
        'label' => 'kind',
        'label_alt' => 'language',
        'label_alt_force' => true,
        'type' => 'kind',
        'tstamp' => 'tstamp',
        'crdate' => 'crdate',
        'delete' => 'deleted',
        'sortby' => 'sorting',
        'hideTable' => true,
        'versioningWS' => true,
        'enablecolumns' => ['disabled' => 'hidden'],
        'typeicon_classes' => ['default' => 'mimetypes-text-text'],
        'security' => ['ignorePageTypeRestriction' => true],
    ],
    'types' => [
        'subtitles' => ['showitem' => $track],
        'captions' => ['showitem' => $track],
        'descriptions' => ['showitem' => $track],
        'chapters' => ['showitem' => $track],
        'transcript' => ['showitem' => '--palette--;;track, transcript, ' . $tab],
    ],
    'palettes' => [
        'track' => ['showitem' => 'kind, language, render'],
    ],
    'columns' => [
        'parent' => ['config' => ['type' => 'passthrough']],
        'kind' => [
            'label' => 'tw_base.db:tx_twbase_track.kind',
            'config' => [
                'type' => 'select',
                'renderType' => 'selectSingle',
                'items' => array_map(
                    static fn(string $kind): array => [
                        'label' => 'tw_base.db:tx_twbase_track.kind.' . $kind,
                        'value' => $kind,
                    ],
                    ['captions', 'subtitles', 'descriptions', 'chapters', 'transcript'],
                ),
                'default' => 'captions',
            ],
        ],
        'language' => [
            'label' => 'tw_base.db:tx_twbase_track.language',
            'config' => [
                'type' => 'select',
                'renderType' => 'selectSingle',
                'items' => [['label' => 'tw_base.db:language.current', 'value' => '']],
                'itemsProcessors' => [10 => ['class' => LanguageItems::class]],
                'default' => '',
            ],
        ],
        // Whether the page shows the track; structured data name it in any case, as in tw_base 4.x
        'render' => [
            'label' => 'tw_base.db:tx_twbase_track.render',
            'config' => ['type' => 'check', 'renderType' => 'checkboxToggle', 'default' => 1],
        ],
        'file' => [
            'label' => 'tw_base.db:tx_twbase_track.file',
            'config' => [
                'type' => 'file',
                'allowed' => 'vtt, srt, txt',
                'maxitems' => 1,
                'appearance' => ['fileUploadAllowed' => false],
            ],
        ],
        'transcript' => [
            'label' => 'tw_base.db:tx_twbase_track.transcript',
            'config' => ['type' => 'text', 'enableRichtext' => true, 'cols' => 80, 'rows' => 15],
        ],
    ],
];
