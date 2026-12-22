<?php

/**
 * Tests of the fields for headings and titles
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */

declare(strict_types=1);

namespace Tollwerk\TwBase\Tests\Functional;

use Override;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Psr\Container\ContainerExceptionInterface;
use Tollwerk\TwBase\Localization\LanguageItems;
use TYPO3\CMS\Core\DataHandling\ItemsProcessorContext;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Schema\Exception\UndefinedSchemaException;
use TYPO3\CMS\Core\Schema\Struct\SelectItemCollection;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Core\Site\Entity\NullSite;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Tests of the fields for headings and titles
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */
final class HeadingFieldsTest extends FunctionalTestCase
{
    /**
     * Extensions under test
     *
     * @var array<non-empty-string>
     */
    #[Override]
    protected array $testExtensionsToLoad = ['tollwerk/tw-base'];

    /**
     * Extensions of the core that tw_base needs
     *
     * @var array<non-empty-string>
     */
    #[Override]
    protected array $coreExtensionsToLoad = ['filemetadata'];

    /**
     * Every language has one entry with its own and its English name, after the entry for the language of the page
     *
     * @return void
     */
    #[Test]
    public function languagesHaveTheirOwnAndTheirEnglishName(): void
    {
        $items = SelectItemCollection::createFromArray([['label' => 'Current', 'value' => '']], 'select');
        $context = new ItemsProcessorContext('tt_content', 'tx_twbase_heading_language', [], [], [], 0, new NullSite());
        $labels = [];
        foreach (new LanguageItems()->processItems($items, $context) as $item) {
            self::assertArrayNotHasKey((string) $item->getValue(), $labels);
            $labels[(string) $item->getValue()] = $item->getLabel();
        }

        self::assertSame('', array_key_first($labels));
        self::assertSame(
            ['de' => 'Deutsch (German)', 'is' => 'íslenska (Icelandic)', 'la' => 'Latin'],
            array_intersect_key($labels, ['de' => true, 'is' => true, 'la' => true]),
        );
    }

    /**
     * The fields exist in the database, and their labels are translated
     *
     * @param string $table    Table
     * @param string $column   Column
     * @param string $expected Label in German
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws UndefinedSchemaException If the table is missing
     */
    #[Test]
    #[TestWith(['tt_content', 'tx_twbase_heading_type', 'Darstellung'])]
    #[TestWith(['tt_content', 'tx_twbase_heading_language', 'Sprache der Überschrift'])]
    #[TestWith(['pages', 'tx_twbase_title_language', 'Sprache des Titels'])]
    #[TestWith(['tt_content', 'tx_twbase_tracks', 'Textspuren und Transkripte'])]
    #[TestWith(['tx_twbase_track', 'parent', ''])]
    #[TestWith(['tx_twbase_track', 'kind', 'Art'])]
    #[TestWith(['tx_twbase_track', 'language', 'Sprache'])]
    #[TestWith(['tx_twbase_track', 'render', 'Auf der Seite zeigen'])]
    #[TestWith(['tx_twbase_track', 'file', 'Datei (WebVTT, SRT oder Text)'])]
    #[TestWith(['tx_twbase_track', 'transcript', 'Transkript'])]
    public function fieldsExistWithLabels(string $table, string $column, string $expected): void
    {
        $columns = $this->getConnectionPool()->getConnectionForTable($table)->getSchemaInformation()
            ->listTableColumnNames($table);
        self::assertContains($column, $columns);

        $label = $this->get(TcaSchemaFactory::class)->get($table)->getField($column)->getLabel();
        self::assertSame($expected, $this->get(LanguageServiceFactory::class)->create('de')->sL($label));
    }
}
