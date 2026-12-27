<?php

/**
 * Tests of the bundles in place of single stylesheets and modules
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
use PHPUnit\Framework\Attributes\TestWith;
use Psr\Container\ContainerExceptionInterface;
use RuntimeException;
use Tollwerk\TwBase\Exception\UnexpectedValueException;
use TYPO3\CMS\Core\Cache\Backend\Typo3DatabaseBackend;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Tests of the bundles in place of single stylesheets and modules
 *
 * The bundles of the fixture "tw_base_components" are what a build would write. The stylesheet of the list is not in
 * the bundle, and its page loads the module of the page beside that of the item.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */
final class BundlesTest extends FunctionalTestCase
{
    /**
     * Folder of the lists of bundles
     *
     * @var string
     */
    private const string LISTS = 'EXT:tw_base_components/Resources/Private/Bundles/';

    /**
     * Template of a page with several components
     *
     * @var string
     */
    private const string TEMPLATE = '<twc:test.page><twc:test.list label="Tasks"><twc:test.item title="One" />'
        . '<twc:test.item title="Two" /></twc:test.list>'
        . '<base:script.module name="@tollwerk/tw-base-components/Components/Test/Page/Page.js" />'
        . '<base:script.write><button>Play</button></base:script.write>'
        . '<img src="{base:resource.uri(path: \'EXT:tw_base_components/Resources/Public/JavaScript/head.js\')}" alt="">'
        . '</twc:test.page>';

    /**
     * Extensions under test
     *
     * @var array<non-empty-string>
     */
    #[Override]
    protected array $testExtensionsToLoad = [
        'tollwerk/tw-base',
        __DIR__ . '/Fixtures/Extensions/tw_base_components',
    ];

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
     * Without a list, or without its file, every stylesheet and every module loads on its own
     *
     * @param string $setup TypoScript
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws InvalidArgumentException If the address is invalid
     * @throws RuntimeException If the folder of the site cannot be created
     */
    #[Test]
    #[TestWith([''])]
    #[TestWith(['config.tx_twbase.bundles = EXT:tw_base_components/Resources/Private/Bundles/missing.json'])]
    public function withoutBundlesEveryFileLoadsOnItsOwn(string $setup): void
    {
        $this->site($setup);
        $page = $this->page();

        self::assertSame(
            ['Page.css', 'List.css', 'Item.css'],
            $this->names($page, 'link[rel=stylesheet]', 'href'),
        );
        self::assertSame(
            ['enhance.js', 'Item.js', 'Page.js'],
            $this->names($page, 'script[type=module]', 'src'),
        );
        self::assertNotNull($page->querySelector('script[type=importmap]'));
        self::assertMatchesRegularExpression(
            '#/JavaScript/head\.js\?\w+#',
            (string) $page->querySelector('img')?->getAttribute('src'),
        );
    }

    /**
     * The bundles stand in the head, each once, also in a page from the cache; what no bundle has follows them
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws InvalidArgumentException If the address is invalid
     * @throws RuntimeException If the folder of the site cannot be created
     */
    #[Test]
    public function bundlesTakeThePlaceOfTheirFiles(): void
    {
        $this->site('config.tx_twbase.bundles = ' . self::LISTS . 'manifest.json');
        foreach ([$this->page(), $this->page()] as $page) {
            self::assertSame(
                ['site.AAAA1111.css', 'List.css'],
                $this->names($page, 'head > link[rel=stylesheet]', 'href'),
            );
            $core = $page->querySelectorAll('script[type=module][src]');
            self::assertCount(1, $core);
            $this->assertBundle($core->item(0), 'core.BBBB2222.js', 'high');

            $inline = $page->querySelectorAll('head > script[type=module]:not([src])');
            self::assertCount(1, $inline);
            $address = (string) $core->item(0)?->getAttribute('src');
            self::assertSame(
                'import{enhance as e}from"' . $address . '";e(".Item",()=>{});',
                $inline->item(0)?->textContent,
            );
            self::assertTrue($inline->item(0)->hasAttribute('async'));
            self::assertNull($page->querySelector('script[type=importmap]'));
            self::assertStringEndsWith(
                '/Bundles/head.CCCC3333.js',
                (string) $page->querySelector('img')?->getAttribute('src'),
            );
        }
    }

    /**
     * A bundle with a low rank says so, as the browser would load a script in the head early
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws InvalidArgumentException If the address is invalid
     * @throws RuntimeException If the folder of the site cannot be created
     */
    #[Test]
    public function aBundleKeepsItsLowRank(): void
    {
        $name = '@tollwerk/tw-base-components/Components/Test/Late/Late.js';
        $this->site(<<<TYPOSCRIPT
            page.10.template.value = <base:script.module name="{$name}" />
            config.tx_twbase.bundles = EXT:tw_base_components/Resources/Private/Bundles/manifest.json
            TYPOSCRIPT);

        $this->assertBundle($this->page()->querySelector('script[type=module]'), 'late.DDDD4444.js', 'low');
    }

    /**
     * A part of the page outside the cache loads the same bundles as the rest, each once
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws InvalidArgumentException If the address is invalid
     * @throws RuntimeException If the folder of the site cannot be created
     */
    #[Test]
    public function anUncachedPartSharesTheBundles(): void
    {
        $this->site(<<<TYPOSCRIPT
            page.20 = COA_INT
            page.20.10 < page.10
            page.20.10.template.value = <twc:test.item title="Three" />
            page.10.template.value = <twc:test.page />
            config.tx_twbase.bundles = EXT:tw_base_components/Resources/Private/Bundles/manifest.json
            TYPOSCRIPT);
        foreach ([$this->page(), $this->page()] as $page) {
            self::assertSame(['site.AAAA1111.css'], $this->names($page, 'link[rel=stylesheet]', 'href'));
            self::assertCount(1, $page->querySelectorAll('head > script[type=module]'));
        }
    }

    /**
     * The stylesheet for some components alone follows that of the website, and only a page with them has it
     *
     * @param string       $component Component besides the page
     * @param list<string> $expected  Stylesheets
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws InvalidArgumentException If the address is invalid
     * @throws RuntimeException If the folder of the site cannot be created
     */
    #[Test]
    #[TestWith(['<twc:test.list label="Tasks" />', ['site.AAAA1111.css', 'list.EEEE5555.css']])]
    #[TestWith(['<twc:test.item title="One" />', ['site.AAAA1111.css']])]
    public function someComponentsHaveAStylesheetOfTheirOwn(string $component, array $expected): void
    {
        $this->site(<<<TYPOSCRIPT
            page.10.template.value = <twc:test.page>{$component}</twc:test.page>
            config.tx_twbase.bundles = EXT:tw_base_components/Resources/Private/Bundles/apart.json
            TYPOSCRIPT);

        self::assertSame($expected, $this->names($this->page(), 'head > link[rel=stylesheet]', 'href'));
    }

    /**
     * A stylesheet with an attribute stays beside the bundle, which would lose it
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws InvalidArgumentException If the address is invalid
     * @throws RuntimeException If the folder of the site cannot be created
     */
    #[Test]
    public function aStylesheetWithAttributesStays(): void
    {
        $style = '<f:asset.css identifier="a" media="print" '
            . 'href="EXT:tw_base_components/Resources/Public/Components/Test/Item/Item.css" />';
        $this->site(<<<TYPOSCRIPT
            page.10.template.value = <twc:test.page>{$style}</twc:test.page>
            config.tx_twbase.bundles = EXT:tw_base_components/Resources/Private/Bundles/manifest.json
            TYPOSCRIPT);
        $page = $this->page();

        self::assertSame(['site.AAAA1111.css', 'Item.css'], $this->names($page, 'link[rel=stylesheet]', 'href'));
        self::assertCount(1, $page->querySelectorAll('link[media=print]'));
    }

    /**
     * A module outside of every bundle loads with its runtime through the import map
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws InvalidArgumentException If the address is invalid
     * @throws RuntimeException If the folder of the site cannot be created
     */
    #[Test]
    public function aModuleWithoutABundleLoadsOnItsOwn(): void
    {
        $this->site(<<<TYPOSCRIPT
            page.10.template.value = <base:script.module name="@tollwerk/tw-base-components/Other.js" />
            config.tx_twbase.bundles = EXT:tw_base_components/Resources/Private/Bundles/manifest.json
            TYPOSCRIPT);
        $page = $this->page();

        self::assertSame(['enhance.js', 'Other.js'], $this->names($page, 'script[type=module]', 'src'));
        self::assertNotNull($page->querySelector('script[type=importmap]'));
    }

    /**
     * A page without the resources of its components has no bundle of them
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws InvalidArgumentException If the address is invalid
     * @throws RuntimeException If the folder of the site cannot be created
     */
    #[Test]
    public function aPageWithoutResourcesHasNoBundle(): void
    {
        $this->site(<<<TYPOSCRIPT
            page.10.template.value = <twc:test.page><twc:test.item title="One" /></twc:test.page>
            config.tx_twbase.resources = 0
            config.tx_twbase.bundles = EXT:tw_base_components/Resources/Private/Bundles/manifest.json
            TYPOSCRIPT);

        self::assertCount(0, $this->page()->querySelectorAll('link[rel=stylesheet], script'));
    }

    /**
     * A broken list is an error of its own
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws InvalidArgumentException If the address is invalid
     * @throws RuntimeException If the folder of the site cannot be created
     */
    #[Test]
    public function aBrokenListIsAnError(): void
    {
        $this->site('config.tx_twbase.bundles = ' . self::LISTS . 'broken.json');

        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionCode(1798329601);
        $this->page();
    }

    /**
     * Assert that a script is a bundle in the head, at an address without a version
     *
     * @param Element|null $script        Script
     * @param string       $file          Name of the file
     * @param string       $fetchPriority Rank
     *
     * @return void
     */
    private function assertBundle(?Element $script, string $file, string $fetchPriority): void
    {
        self::assertSame('HEAD', $script?->parentElement?->tagName);
        self::assertStringEndsWith('/Bundles/' . $file, (string) $script->getAttribute('src'));
        self::assertSame($fetchPriority, $script->getAttribute('fetchpriority'));
        self::assertTrue($script->hasAttribute('async'));
    }

    /**
     * Names of the files of some elements
     *
     * @param HTMLDocument $page      Page
     * @param string       $selector  Selector of the elements
     * @param string       $attribute Attribute with the address
     *
     * @return list<string>
     */
    private function names(HTMLDocument $page, string $selector, string $attribute): array
    {
        $names = [];
        foreach ($page->querySelectorAll($selector) as $element) {
            $names[] = basename((string) parse_url((string) $element->getAttribute($attribute), PHP_URL_PATH));
        }

        return $names;
    }

    /**
     * Create a site
     *
     * @param string $setup Further TypoScript
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws RuntimeException If its folder cannot be created
     */
    private function site(string $setup): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/Pages.csv');
        // The tests share the table of the cache
        $this->get(CacheManager::class)->flushCaches();
        $sites = $this->instancePath . '/typo3conf/sites/example';
        GeneralUtility::mkdir_deep($sites);
        file_put_contents($sites . '/config.yaml', <<<'YAML'
            rootPageId: 1
            base: 'https://example.org/'
            languages:
              - title: English
                languageId: 0
                base: /
                locale: en_US.UTF-8
            YAML);
        file_put_contents($sites . '/setup.typoscript', implode("\n", [
            'page = PAGE',
            'page.10 = FLUIDTEMPLATE',
            'page.10.template = TEXT',
            'page.10.template.value = ' . self::TEMPLATE,
            $setup,
        ]));
    }

    /**
     * Fetch the page
     *
     * @return HTMLDocument
     *
     * @throws InvalidArgumentException If the address is invalid
     */
    private function page(): HTMLDocument
    {
        $response = $this->executeFrontendSubRequest(new InternalRequest('https://example.org/'));

        return HTMLDocument::createFromString((string) $response->getBody(), LIBXML_NOERROR);
    }
}
