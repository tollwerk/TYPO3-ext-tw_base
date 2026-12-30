<?php

/**
 * Tests of the heading levels in the uncached parts of a page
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

use Dom\Element;
use Dom\HTMLDocument;
use InvalidArgumentException;
use Override;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use TYPO3\CMS\Core\Cache\Backend\Typo3DatabaseBackend;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Tests of the heading levels in the uncached parts of a page
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */
final class UncachedHeadingsTest extends FunctionalTestCase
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
     * Configuration with a page cache, which the testing framework turns off
     *
     * @var array<string, mixed>
     */
    #[Override]
    protected array $configurationToUseInTestInstance = [
        'SYS' => ['caching' => ['cacheConfigurations' => ['pages' => ['backend' => Typo3DatabaseBackend::class]]]],
    ];

    /**
     * A site whose page has a heading in the cache, a part with two templates and a part with the request of a plugin
     *
     * @return void
     *
     * @throws RuntimeException If the folder of the site cannot be created
     */
    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/Pages.csv');
        $site = $this->instancePath . '/typo3conf/sites/example';
        GeneralUtility::mkdir_deep($site);
        file_put_contents($site . '/config.yaml', <<<'YAML'
            rootPageId: 1
            base: 'https://example.org/'
            languages:
              - title: English
                languageId: 0
                base: /
                locale: en_US.UTF-8
            YAML);
        file_put_contents($site . '/setup.typoscript', <<<'TYPOSCRIPT'
            page = PAGE
            page.10 = FLUIDTEMPLATE
            page.10.template = TEXT
            page.10.template.value = <base:heading content="Cached" level="2" />
            page.20 = COA_INT
            page.20.10 = FLUIDTEMPLATE
            page.20.10.template = TEXT
            page.20.10.template.value = <base:heading content="First" level="3" />
            page.20.20 = FLUIDTEMPLATE
            page.20.20.template = TEXT
            page.20.20.template.value = <base:heading content="Skipping" level="5" />
            page.30 = COA_INT
            page.30.10 = FLUIDTEMPLATE
            page.30.10.extbase.pluginName = Form
            page.30.10.extbase.controllerExtensionName = TwBase
            page.30.10.template = TEXT
            page.30.10.template.value (
            <base:heading content="Plugin" level="7" />
            <base:heading.context.shift by="1"><base:heading content="Deep" level="9" /></base:heading.context.shift>
            )
            TYPOSCRIPT);
    }

    /**
     * The first heading of an uncached part skips no level, whether the page comes from the cache or not, as the part
     * does not know the heading in front of it; a skip within the part and one of the page itself still count
     *
     * @return void
     *
     * @throws InvalidArgumentException If the address is invalid
     */
    #[Test]
    public function theFirstHeadingOfAnUncachedPartSkipsNothing(): void
    {
        self::assertSame(['Cached', 'Skipping', 'Deep'], $this->skipping());
        self::assertSame(['Cached', 'Skipping', 'Deep'], $this->skipping());
    }

    /**
     * Headings of the page that skip a level
     *
     * @return list<string> Their contents
     *
     * @throws InvalidArgumentException If the address is invalid
     */
    private function skipping(): array
    {
        $response = $this->executeFrontendSubRequest(new InternalRequest('https://example.org/legal-notice'));
        $page = HTMLDocument::createFromString((string) $response->getBody(), LIBXML_NOERROR);
        self::assertCount(5, $page->querySelectorAll('.Heading'));

        return array_map(
            static fn(Element $heading): string => $heading->textContent ?? '',
            array_values(iterator_to_array($page->querySelectorAll('.Heading--skipped'))),
        );
    }
}
