<?php

/**
 * Who made a file and under which licence it may be used
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */

declare(strict_types=1);

namespace Tollwerk\TwBase\Tests\Unit\FileMetadata;

use Tollwerk\TwBase\FileMetadata\Attribution;
use Tollwerk\TwBase\FileMetadata\License;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * Who made a file and under which licence it may be used
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */
final class AttributionTest extends UnitTestCase
{
    /**
     * A Creative Commons licence names itself and its text
     *
     * @return void
     */
    public function testCreativeCommonsLicence(): void
    {
        $attribution = Attribution::fromMetadata([
            'creator' => ' Ada Lovelace ',
            'tx_twbase_creator_url' => 'https://example.org/ada',
            'source' => 'https://example.org/photo',
            'tx_twbase_creation_year' => 1843,
            'tx_twbase_license' => 'BY-NC-SA',
            'tx_twbase_license_name' => 'Ignored',
        ], $this->translate(...));

        self::assertNotNull($attribution);
        self::assertSame('Ada Lovelace', $attribution->creator);
        self::assertSame('https://example.org/ada', $attribution->creatorUrl);
        self::assertSame('https://example.org/photo', $attribution->source);
        self::assertSame(1843, $attribution->year);
        self::assertSame(License::ByNcSa, $attribution->license);
        self::assertSame('CC BY-NC-SA 4.0', $attribution->licenseName);
        self::assertSame('https://creativecommons.org/licenses/by-nc-sa/4.0/legalcode', $attribution->licenseUrl);

        // In another language, the legal code of Creative Commons in that language; an invalid code changes nothing
        $metadata = ['tx_twbase_license' => 'BY'];
        $german = Attribution::fromMetadata($metadata, $this->translate(...), 'de');
        $invalid = Attribution::fromMetadata($metadata, $this->translate(...), 'de/x');
        self::assertSame('https://creativecommons.org/licenses/by/4.0/legalcode.de', $german?->licenseUrl);
        self::assertSame('https://creativecommons.org/licenses/by/4.0/legalcode', $invalid?->licenseUrl);
    }

    /**
     * A custom licence names itself in the metadata
     *
     * @return void
     */
    public function testCustomLicenceComesFromTheMetadata(): void
    {
        $custom = Attribution::fromMetadata([
            'tx_twbase_license' => 'custom',
            'tx_twbase_license_name' => 'Press photo',
            'tx_twbase_license_url' => 'https://example.org/press',
            'tx_twbase_creation_year' => 0,
            'creator' => [],
        ], $this->translate(...));

        self::assertNotNull($custom);
        self::assertSame('', $custom->creator);
        self::assertNull($custom->year);
        self::assertSame('Press photo', $custom->licenseName);
        self::assertSame('https://example.org/press', $custom->licenseUrl);
    }

    /**
     * A file with a creator but no licence has an attribution without licence
     *
     * @return void
     */
    public function testCreatorWithoutLicence(): void
    {
        $creatorOnly = Attribution::fromMetadata(['creator' => 'Grace Hopper'], $this->translate(...));
        self::assertNotNull($creatorOnly);
        self::assertNull($creatorOnly->license);
        self::assertSame('', $creatorOnly->licenseName);
    }

    /**
     * A file without creator and without a known licence has no attribution
     *
     * @return void
     */
    public function testNoAttributionWithoutCreatorAndLicence(): void
    {
        self::assertNull(Attribution::fromMetadata([], $this->translate(...)));
        self::assertNull(Attribution::fromMetadata(['tx_twbase_license' => 'unknown'], $this->translate(...)));
    }

    /**
     * Every licence has a name, except a custom one; "All rights reserved" and the dedication to the public domain are
     * translations
     *
     * @return void
     */
    public function testLicenceNamesAndTexts(): void
    {
        self::assertSame('[tw_base.messages:license.all]', License::AllRightsReserved->title($this->translate(...)));
        self::assertNull(License::AllRightsReserved->url());
        self::assertSame('[tw_base.messages:license.cc0]', License::Cc0->title($this->translate(...)));
        self::assertSame('https://creativecommons.org/publicdomain/zero/1.0/deed', License::Cc0->url());
        self::assertNull(License::Custom->title($this->translate(...)));
        self::assertNull(License::Custom->url());
        self::assertSame('CC BY 4.0', License::By->title($this->translate(...)));
    }

    /**
     * Translation of a label, as a marker
     *
     * @param string $label Label
     *
     * @return string
     */
    private function translate(string $label): string
    {
        return '[' . $label . ']';
    }
}
