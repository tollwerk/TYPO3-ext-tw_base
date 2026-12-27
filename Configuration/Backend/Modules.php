<?php

/**
 * Backend modules of tw_base
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */

declare(strict_types=1);

use Tollwerk\TwBase\Controller\MediaController;

return [
    'media_optimization' => [
        'parent' => 'media',
        'position' => ['after' => '*'],
        'access' => 'user',
        'path' => '/module/media/optimization',
        'iconIdentifier' => 'module-media-optimization',
        'labels' => 'tw_base.modules.media',
        // The state belongs to the whole website, not to a folder of the files
        'inheritNavigationComponentFromMainModule' => false,
        'routes' => ['_default' => ['target' => MediaController::class . '::index']],
    ],
];
