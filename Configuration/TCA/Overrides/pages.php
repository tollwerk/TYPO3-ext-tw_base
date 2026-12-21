<?php

/**
 * Language of the titles of pages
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

// A site package places the field in the palettes "title" and "titleonly" when its templates output it
ExtensionManagementUtility::addTCAcolumns('pages', [
    'tx_twbase_title_language' => [
        'label' => 'tw_base.db:pages.tx_twbase_title_language',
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
