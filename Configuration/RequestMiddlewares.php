<?php

/**
 * Middlewares of tw_base
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://github.com/tollwerk/TYPO3-ext-tw_base
 */

declare(strict_types=1);

use Tollwerk\TwBase\Heading\EventListener\ResetHeadingContext;
use Tollwerk\TwBase\Html\PageShrinker;
use Tollwerk\TwBase\Http\UnchangedPage;
use Tollwerk\TwBase\Icon\IconSprite;

return [
    'frontend' => [
        // Around every middleware that changes the content or measures it
        'tollwerk/tw-base/unchanged-page' => [
            'target' => UnchangedPage::class,
            'after' => ['typo3/cms-frontend/maintenance-mode'],
            'before' => ['typo3/cms-frontend/content-length-headers'],
        ],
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
