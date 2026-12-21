<?php

/**
 * Configuration of the extension for tests
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBaseComponents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */

declare(strict_types=1);

use Tollwerk\TwBaseComponents\Controller\VerseController;
use TYPO3\CMS\Extbase\Utility\ExtensionUtility;

if (!defined('TYPO3')) {
    die();
}

// Extbase notices that the action is not cacheable when it renders the plugin
ExtensionUtility::configurePlugin(
    'TwBaseComponents',
    'Verse',
    [VerseController::class => 'show'],
    [VerseController::class => 'show'],
);
