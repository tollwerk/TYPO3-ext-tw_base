<?php

/**
 * Middlewares of tw_base
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */

declare(strict_types=1);

use Tollwerk\TwBase\Heading\EventListener\ResetHeadingContext;
use Tollwerk\TwBase\Html\PageShrinker;
use Tollwerk\TwBase\Icon\IconSprite;

return [
    'frontend' => [
        'tollwerk/tw-base/uncached-headings' => [
            'target' => ResetHeadingContext::class,
            'after' => ['typo3/cms-frontend/prepare-tsfe-rendering'],
        ],
        'tollwerk/tw-base/icon-sprite' => [
            'target' => IconSprite::class,
            'after' => ['typo3/cms-frontend/prepare-tsfe-rendering'],
        ],
        'tollwerk/tw-base/shrink-head' => [
            'target' => PageShrinker::class,
            'after' => ['typo3/cms-frontend/prepare-tsfe-rendering'],
        ],
    ],
];
