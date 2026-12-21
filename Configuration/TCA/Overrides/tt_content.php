<?php

/**
 * Visual type and language of the headings of content elements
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
