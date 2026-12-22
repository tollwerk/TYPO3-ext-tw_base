<?php

/**
 * Licence of a file
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */

declare(strict_types=1);

namespace Tollwerk\TwBase\FileMetadata;

use Closure;

/**
 * Licence of a file
 *
 * The values are those of earlier major versions. Creative Commons licences are taken as version 4.0, the current one,
 * since the files never stated a version.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */
enum License: string
{
    case AllRightsReserved = 'all';
    case Cc0 = 'CC0';
    case By = 'BY';
    case BySa = 'BY-SA';
    case ByNd = 'BY-ND';
    case ByNc = 'BY-NC';
    case ByNcSa = 'BY-NC-SA';
    case ByNcNd = 'BY-NC-ND';
    case Custom = 'custom';

    /**
     * Label of the name of the licence that is no proper name
     *
     * @var string
     */
    public const string ALL_RIGHTS_RESERVED = 'tw_base.messages:license.all';

    /**
     * Label of the name of the public domain dedication, which Creative Commons translates
     *
     * @var string
     */
    public const string NO_COPYRIGHT = 'tw_base.messages:license.cc0';

    /**
     * Version of the Creative Commons licences
     *
     * @var string
     */
    private const string CC_VERSION = '4.0';

    /**
     * Name of the licence
     *
     * @param Closure(string): string $translate Translation of a label, such as LanguageService::sL()
     *
     * @return string|null Name, or NULL for a custom licence, which names itself
     */
    public function title(Closure $translate): ?string
    {
        // The names of the Creative Commons licences are proper names in every language
        return match ($this) {
            self::AllRightsReserved => $translate(self::ALL_RIGHTS_RESERVED),
            self::Cc0 => $translate(self::NO_COPYRIGHT),
            self::Custom => null,
            default => 'CC ' . $this->value . ' ' . self::CC_VERSION,
        };
    }

    /**
     * Address of the licence text: the legal code of a licence, the deed of the public domain dedication
     *
     * @param string $language Code of the language of the page, such as "de", for the translation by Creative Commons
     *
     * @return string|null Address, or NULL without a public licence text
     */
    public function url(string $language = 'en'): ?string
    {
        // Creative Commons names the English text without a suffix
        $suffix = (($language === 'en') || (preg_match('/^[a-z]{2}$/', $language) !== 1)) ? '' : '.' . $language;

        return match ($this) {
            self::AllRightsReserved, self::Custom => null,
            self::Cc0 => 'https://creativecommons.org/publicdomain/zero/1.0/deed' . $suffix,
            default => \sprintf(
                'https://creativecommons.org/licenses/%s/%s/legalcode%s',
                strtolower($this->value),
                self::CC_VERSION,
                $suffix,
            ),
        };
    }
}
