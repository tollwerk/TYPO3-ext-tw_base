<?php

/**
 * The page cache holds shrunk HTML, and uncached parts are shrunk before TYPO3 inserts them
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

use InvalidArgumentException;
use Jkphl\HtmlShrink\Html;
use Jkphl\HtmlShrink\Option;
use Jkphl\HtmlShrink\Sourceopt;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Container\ContainerExceptionInterface;
use RuntimeException;
use Tollwerk\TwBase\Exception\UnexpectedValueException;
use TYPO3\CMS\Core\Cache\Backend\TaggableBackendInterface;
use TYPO3\CMS\Core\Cache\Backend\Typo3DatabaseBackend;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Cache\Exception\NoSuchCacheException;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * The page cache holds shrunk HTML, and uncached parts are shrunk before TYPO3 inserts them
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */
final class PageShrinkerTest extends FunctionalTestCase
{
    /**
     * Address of the page under test
     *
     * @var string
     */
    private const string PAGE = 'https://example.org/legal-notice';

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
        'EXTCONF' => ['tw_base' => ['iconFolders' => [
            100 => 'EXT:tw_base/tests/Functional/Fixtures/Icons/Site',
            10 => 'EXT:tw_base/tests/Functional/Fixtures/Icons/Base',
        ]]],
        'SYS' => ['caching' => ['cacheConfigurations' => ['pages' => ['backend' => Typo3DatabaseBackend::class]]]],
    ];

    /**
     * The page cache holds the shrunk page
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws InvalidArgumentException If the address is invalid
     * @throws NoSuchCacheException If there is no page cache
     * @throws RuntimeException If the folder of the site cannot be created
     */
    #[Test]
    public function theCacheHoldsTheShrunkPage(): void
    {
        $this->site('config.tx_twbase.shrink = html');

        $first = $this->page();

        self::assertStringContainsString('<p>One two three</p> <pre>a' . "\n" . '  b</pre>', $first);
        self::assertStringContainsString('<p>One two three</p> <pre>a' . "\n" . '  b</pre>', $this->cachedPage());
        self::assertSame($first, $this->page());
    }

    /**
     * The page cache holds the shrunk page with placeholders, and each request shrinks the uncached parts, also those
     * within another one
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws InvalidArgumentException If the address is invalid
     * @throws NoSuchCacheException If there is no page cache
     * @throws RuntimeException If the folder of the site cannot be created
     */
    #[Test]
    public function uncachedPartsAreShrunkInEachRequest(): void
    {
        $this->site(<<<'TYPOSCRIPT'
            config.tx_twbase.shrink = html
            page.20 = COA_INT
            page.20.10 = TEXT
            page.20.10.value (
            <p>Three

              four</p>
            )
            page.20.20 = COA_INT
            page.20.20.10 = TEXT
            page.20.20.10.value (
            <p>Five

              six</p>
            )
            page.30 = USER_INT
            page.30.userFunc = Tollwerk\TwBaseComponents\Verse->render
            page.40 = EXTBASEPLUGIN
            page.40.extensionName = TwBaseComponents
            page.40.pluginName = Verse
            TYPOSCRIPT);

        $first = $this->page();
        $cached = $this->cachedPage();

        self::assertStringContainsString('<p>One two three</p> <pre>a' . "\n" . '  b</pre>', $cached);
        self::assertStringContainsString('<!--INT_SCRIPT.', $cached);
        self::assertStringNotContainsString('Three', $cached);
        self::assertStringNotContainsString('Nine', $cached);
        self::assertStringContainsString(
            '<p>Three four</p><p>Five six</p><p>Seven eight</p><p>Nine ten</p>',
            $first,
        );
        self::assertSame($first, $this->page());
    }

    /**
     * The head of a page with uncached parts, which TYPO3 completes in each request, is shrunk as well, and the header
     * has the length of the shrunk page
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws InvalidArgumentException If the address is invalid
     * @throws RuntimeException If the folder of the site cannot be created
     */
    #[Test]
    public function theHeadOfAPageWithUncachedPartsIsShrunk(): void
    {
        $this->site(<<<'TYPOSCRIPT'
            config.tx_twbase.shrink = html
            config.tx_twbase.shrink.comments = 0
            page.meta.description = One
            page.meta.author = Two
            page.20 = COA_INT
            page.20.10 = TEXT
            page.20.10.value = <p>Three</p>
            TYPOSCRIPT);

        $this->page();
        $response = $this->executeFrontendSubRequest(new InternalRequest(self::PAGE));
        $page = (string) $response->getBody();
        $head = strstr($page, '<body', true);

        self::assertIsString($head);
        self::assertStringContainsString('<meta name=description content=One>', $head);
        self::assertStringContainsString('<title>Legal notice</title>', $head);
        self::assertStringNotContainsString("\n", $head);
        self::assertSame(rtrim($page), $page);
        self::assertContains($response->getHeaderLine('Content-Length'), ['', (string) \strlen($page)]);
    }

    /**
     * Markup around an uncached part and the part
     *
     * @return iterable<string, array{string, string}>
     */
    public static function places(): iterable
    {
        yield 'form in a block' => ["<div>\n|\n</div>", "\n<form>\n <p>b</p>\n</form>\n"];
        yield 'block behind a section' => ["<section>a</section>\n|\n<section>c</section>", "\n<div>b</div>\n"];
        yield 'form between sections' => ["<section>a</section>\n|\n<section>c</section>", "\n<form>b</form>\n"];
        yield 'word in a text' => ['<p>Hello | world</p>', ' new '];
        yield 'word without a space' => ['<p>Key|board</p>', 'b'];
        yield 'element in a line' => ['<p><b>a</b> | <b>c</b></p>', "\n<i>b</i>\n"];
        yield 'nothing' => ['<p>Hello | world</p>', ''];
        yield 'nothing in a block' => ["<div>\n|\n</div>", ' '];
        yield 'rows of a table' => ["<table>\n|\n</table>", "\n<tr> <td>b</td> </tr>\n"];
        yield 'icons' => ['<p>a</p> | <p>c</p>', str_repeat('<svg><use xlink:href="#icon-Plus"/></svg> ', 2)];
        yield 'icon' => ['<p>a</p> | <p>c</p>', '<svg><use xlink:href="#icon-Plus"/></svg>'];
    }

    /**
     * A page with an uncached part has nothing left to shrink, and looks as if the whole of it had been shrunk at once
     *
     * @param string $wrap Markup around the part
     * @param string $part Uncached part
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws InvalidArgumentException If the address is invalid
     * @throws RuntimeException If the folder of the site cannot be created
     */
    #[Test]
    #[DataProvider('places')]
    public function aPageWithAnUncachedPartHasNothingLeftToShrink(string $wrap, string $part): void
    {
        $before = (string) strstr($wrap, '|', true);
        $after = substr((string) strstr($wrap, '|'), 1);
        $this->site(<<<TYPOSCRIPT
            config.tx_twbase.shrink = html
            config.tx_twbase.shrink.options = BlockWhitespace, DocumentEndTags
            config.tx_twbase.shrink.comments = 0
            page.20 = COA
            page.20.10 = TEXT
            page.20.10.value (
            $before
            )
            page.20.20 = COA_INT
            page.20.20.10 = TEXT
            page.20.20.10.value (
            $part
            )
            page.20.30 = TEXT
            page.20.30.value (
            $after
            )
            TYPOSCRIPT);

        $page = $this->page();

        self::assertSame(new Html([], [Option::BlockWhitespace, Option::DocumentEndTags])->shrink($page), $page);
        self::assertSame($page, $this->page());
    }

    /**
     * Markup in which whitespace counts
     *
     * @return iterable<string, array{string}>
     */
    public static function whitespaceCounts(): iterable
    {
        yield 'preformatted text' => ['<pre>|</pre>'];
        yield 'text field' => ['<textarea name=text>|</textarea>'];
        yield 'script' => ['<script>|</script>'];
        yield 'attribute' => ['<p title="|">Title</p>'];
    }

    /**
     * An uncached part stays as it is if whitespace counts in its place
     *
     * @param string $wrap Markup around the part
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws InvalidArgumentException If the address is invalid
     * @throws RuntimeException If the folder of the site cannot be created
     */
    #[Test]
    #[DataProvider('whitespaceCounts')]
    public function anUncachedPartKeepsWhitespaceThatCounts(string $wrap): void
    {
        $this->site(<<<TYPOSCRIPT
            config.tx_twbase.shrink = html
            page.20 = COA
            page.20.wrap = $wrap
            page.20.10 = COA_INT
            page.20.10.10 = TEXT
            page.20.10.10.value (
            three

              four
            )
            TYPOSCRIPT);

        self::assertStringContainsString(str_replace('|', "three\n\n  four", $wrap), $this->page());
    }

    /**
     * "sourceopt" removes a line break without a space, as the extension does
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws InvalidArgumentException If the address is invalid
     * @throws RuntimeException If the folder of the site cannot be created
     */
    #[Test]
    public function sourceoptIsTheOtherWay(): void
    {
        $this->site('config.tx_twbase.shrink = sourceopt');

        self::assertStringContainsString('<p>One twothree</p>', $this->page());
    }

    /**
     * Text with an uncached part in it: in front of the part, the part, behind it
     *
     * @return iterable<string, array{string, string, string}>
     */
    public static function edges(): iterable
    {
        yield 'space at the end' => ['<p>', 'Hello ', 'world</p>'];
        yield 'space at the beginning' => ['<p>Hello', ' world', '</p>'];
        yield 'no space behind a tag' => ['<p><b>Key</b>', 'board', '</p>'];
        yield 'no space in front of a tag' => ['<p>', 'Key', '<b>board</b></p>'];
        yield 'space around the part' => ['<p><b>Hello</b> ', 'new', ' <b>world</b></p>'];
        yield 'space only' => ['<p>Hello', ' ', 'world</p>'];
        yield 'nothing' => ['<p>Key', '', 'board</p>'];
        yield 'script behind a text' => ['<p>Key', '<script>a</script>', 'board</p>'];
        yield 'blocks' => ["<div>a</div>\n", "\n<form>\n  <p>b</p>\n</form>\n", "\n<div>c</div>"];
        yield 'elements in a line' => ["<p><b>a</b>\n", "<i>b</i>\n", '<b>c</b></p>'];
    }

    /**
     * An uncached part looks as if "sourceopt" had shrunk the page with the part in it, as the extension does
     *
     * @param string $before Markup in front of the part
     * @param string $part   Uncached part
     * @param string $after  Markup behind it
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws InvalidArgumentException If the address is invalid
     * @throws RuntimeException If the folder of the site cannot be created
     */
    #[Test]
    #[DataProvider('edges')]
    public function sourceoptKeepsTheEdgesOfAnUncachedPart(string $before, string $part, string $after): void
    {
        $this->site(<<<TYPOSCRIPT
            config.tx_twbase.shrink = sourceopt
            page.20 = COA
            page.20.10 = TEXT
            page.20.10.value (
            <section>$before
            )
            page.20.20 = COA_INT
            page.20.20.10 = TEXT
            page.20.20.10.value (
            $part
            )
            page.20.30 = TEXT
            page.20.30.value (
            $after</section>
            )
            TYPOSCRIPT);

        self::assertStringContainsString(
            new Sourceopt()->shrink('<section>' . $before . $part . $after . '</section>'),
            // A space of the part and one of the page around it look like one
            str_replace('  ', ' ', $this->page()),
        );
    }

    /**
     * TypoScript that leaves the page as it is
     *
     * @return iterable<string, array{string}>
     */
    public static function unchanged(): iterable
    {
        yield 'no option' => [''];
        yield 'off' => ['config.tx_twbase.shrink = 0'];
        yield 'off for one page' => [<<<'TYPOSCRIPT'
            config.tx_twbase.shrink = html
            [page["uid"] == 2]
            config.tx_twbase.shrink = 0
            [global]
            TYPOSCRIPT];
        yield 'no HTML' => [<<<'TYPOSCRIPT'
            config.tx_twbase.shrink = html
            config.disableAllHeaderCode = 1
            config.additionalHeaders.10.header = Content-Type: text/plain
            TYPOSCRIPT];
    }

    /**
     * A page stays as it is without the option, or if it is no HTML
     *
     * @param string $typoScript TypoScript
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws InvalidArgumentException If the address is invalid
     * @throws RuntimeException If the folder of the site cannot be created
     */
    #[Test]
    #[DataProvider('unchanged')]
    public function thePageStaysAsItIs(string $typoScript): void
    {
        $this->site($typoScript);

        self::assertStringContainsString("<p>One\n\n  two\nthree</p>\n<pre>a\n  b</pre>", $this->page());
    }

    /**
     * An unknown way to shrink is an error
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws InvalidArgumentException If the address is invalid
     * @throws RuntimeException If the folder of the site cannot be created
     */
    #[Test]
    public function anUnknownWayIsAnError(): void
    {
        $this->site('config.tx_twbase.shrink = everything');

        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionCode(1797843001);
        $this->page();
    }

    /**
     * The options apply to the page and to its uncached parts, and the structured data are in the head without its end
     * tag
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws InvalidArgumentException If the address is invalid
     * @throws RuntimeException If the folder of the site cannot be created
     */
    #[Test]
    public function optionsGoBeyondTheRulesOfHtml(): void
    {
        $this->site(<<<'TYPOSCRIPT'
            config.tx_twbase.shrink = html
            config.tx_twbase.shrink.options = BlockWhitespace, DocumentEndTags
            page.20 = FLUIDTEMPLATE
            page.20.template = TEXT
            page.20.template.value = <base:structuredData.register type="WebPage" id="#webpage" />
            page.30 = COA_INT
            page.30.10 = TEXT
            page.30.10.value = <ul> <li>c</li> <li>d</li> </ul>
            TYPOSCRIPT);

        $page = $this->page();

        self::assertStringContainsString("<p>One two three<pre>a\n  b</pre>", $page);
        self::assertStringContainsString('<ul><li>c<li>d</ul>', $page);
        self::assertMatchesRegularExpression('~<script type=application/ld\+json>[^<]*</script><body>~', $page);
        self::assertStringNotContainsString('</html>', $page);
    }

    /**
     * Without comments, the note of TYPO3 goes, but its placeholders stay in the cache, so that the uncached parts and
     * the head arrive in each request
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws InvalidArgumentException If the address is invalid
     * @throws NoSuchCacheException If there is no page cache
     * @throws RuntimeException If the folder of the site cannot be created
     */
    #[Test]
    public function commentsGoButPlaceholdersStay(): void
    {
        $this->site(<<<'TYPOSCRIPT'
            config.tx_twbase.shrink = html
            config.tx_twbase.shrink.comments = 0
            page.20 = COA_INT
            page.20.10 = TEXT
            page.20.10.value = <p>Three<!-- four --></p>
            TYPOSCRIPT);

        $first = $this->page();

        self::assertStringNotContainsString('<!--', $first);
        self::assertStringContainsString('<title>Legal notice</title>', $first);
        self::assertStringContainsString('<meta name=generator ', $first);
        self::assertStringContainsString('<p>Three</p>', $first);
        self::assertStringContainsString('<!--INT_SCRIPT.', $this->cachedPage());
        self::assertSame($first, $this->page());
    }

    /**
     * An unknown option is an error
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws InvalidArgumentException If the address is invalid
     * @throws RuntimeException If the folder of the site cannot be created
     */
    #[Test]
    public function anUnknownOptionIsAnError(): void
    {
        $this->site("config.tx_twbase.shrink = html\nconfig.tx_twbase.shrink.options = Everything");

        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionCode(1798370001);
        $this->page();
    }

    /**
     * An icon in the cached page and in an uncached part counts twice, so the page gets a sprite in each request, while
     * the cache holds the references
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws InvalidArgumentException If the address is invalid
     * @throws NoSuchCacheException If there is no page cache
     * @throws RuntimeException If the folder of the site cannot be created
     */
    #[Test]
    public function iconsOfUncachedPartsCount(): void
    {
        $this->site(<<<'TYPOSCRIPT'
            config.tx_twbase.shrink = html
            page.20 = TEXT
            page.20.value = <svg><use xlink:href="#icon-Plus"/></svg>
            page.30 = COA_INT
            page.30.10 = TEXT
            page.30.10.value = <svg><use xlink:href="#icon-Plus"/></svg><b><use xlink:href="#icon-WindowExternal"/></b>
            TYPOSCRIPT);

        foreach ([$this->page(), $this->page()] as $page) {
            self::assertStringContainsString('aria-hidden=true><g id=icon-Plus>', $page);
            self::assertSame(2, substr_count($page, 'href=#icon-Plus '));
            self::assertStringContainsString('<b><path d="M2 2h2"/></b>', $page);
        }

        self::assertStringNotContainsString('<g id=icon-Plus>', $this->cachedPage());
    }

    /**
     * Set up the site
     *
     * @param string $typoScript TypoScript besides the content of the page
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws RuntimeException If the folder of the site cannot be created
     */
    private function site(string $typoScript): void
    {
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
            page.10 = TEXT
            page.10.value (
            <p>One

              two
            three</p>
            <pre>a
              b</pre>
            )

            TYPOSCRIPT . $typoScript);
        // The tests share an instance, whose caches would keep the TypoScript of the test before
        $this->get(CacheManager::class)->flushCaches();
    }

    /**
     * HTML of the page
     *
     * @return string HTML
     *
     * @throws InvalidArgumentException If the address is invalid
     */
    private function page(): string
    {
        return (string) $this->executeFrontendSubRequest(new InternalRequest(self::PAGE))->getBody();
    }

    /**
     * HTML of the page in the page cache
     *
     * @return string HTML
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws NoSuchCacheException If there is no page cache
     */
    private function cachedPage(): string
    {
        $cache = $this->get(CacheManager::class)->getCache('pages');
        $backend = $cache->getBackend();
        self::assertInstanceOf(TaggableBackendInterface::class, $backend);
        $entry = $cache->get((string) array_key_first($backend->findIdentifiersByTag('pageId_2')));
        self::assertIsArray($entry);
        self::assertIsString($entry['content'] ?? null);

        return $entry['content'];
    }
}
