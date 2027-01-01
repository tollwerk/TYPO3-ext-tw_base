<?php

/**
 * The ViewHelpers of tw_base in templates
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://github.com/tollwerk/TYPO3-ext-tw_base
 */

declare(strict_types=1);

namespace Tollwerk\TwBase\Tests\Functional;

use Dom\Element;
use Dom\HTMLDocument;
use Exception;
use GdImage;
use InvalidArgumentException;
use JsonException;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Psr\Container\ContainerExceptionInterface;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;
use Tollwerk\TwBase\Component\Bundles;
use Tollwerk\TwBase\Link\LinkInfoFactory;
use Tollwerk\TwBase\Picture\WholePicture;
use Tollwerk\TwBase\StructuredData\StructuredDataGraph;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Http\Uri;
use TYPO3\CMS\Core\Page\AssetCollector;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\FileReference;
use TYPO3\CMS\Core\Resource\ResourceFactory;
use TYPO3\CMS\Core\Resource\StorageRepository;
use TYPO3\CMS\Core\Routing\PageArguments;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Extbase\Domain\Model\FileReference as ExtbaseFileReference;
use TYPO3\CMS\Fluid\Core\Rendering\RenderingContextFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use TYPO3Fluid\Fluid\View\TemplateView;

/**
 * The ViewHelpers of tw_base in templates
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://github.com/tollwerk/TYPO3-ext-tw_base
 */
final class ViewHelpersTest extends FunctionalTestCase
{
    /**
     * Extensions under test
     *
     * @var non-empty-string[]
     */
    #[Override]
    protected array $testExtensionsToLoad = ['tollwerk/tw-base'];

    /**
     * System extensions tw_base needs
     *
     * @var non-empty-string[]
     */
    #[Override]
    protected array $coreExtensionsToLoad = ['filemetadata'];

    /**
     * Images are processed with ImageMagick, as in production and in the pipeline, and scaled up as TYPO3 does by
     * default; the path leads to a wrapper that can fail to write a format
     *
     * @var array<string, mixed>
     */
    #[Override]
    protected array $configurationToUseInTestInstance = [
        'GFX' => ['processor' => 'ImageMagick', 'processor_path' => __DIR__ . '/Fixtures/ImageMagick/'],
    ];

    /**
     * Forget the request of the test, which tests that run after it in the same process would take as theirs
     *
     * @return void
     */
    #[Override]
    protected function tearDown(): void
    {
        unset($GLOBALS['TYPO3_REQUEST']);
        parent::tearDown();
    }

    /**
     * Calls to action and their markup
     *
     * @return iterable<string, array{string, string}>
     */
    public static function callsToAction(): iterable
    {
        yield 'link' => [
            '<base:cta href="/contact" target="_blank" disabled="1" cta-style="" cta-theme="">'
            . 'Get in <em>touch</em></base:cta>',
            '<a href="/contact" target="_blank" class="CallToAction CallToAction--default CallToAction--theme-default">'
            . '<span class="CallToAction__content">Get in <em>touch</em></span></a>',
        ];
        yield 'button' => [
            '<base:cta cta-type="button" cta-style="outline" cta-theme="light" cta-invert="1" class="Extra"'
            . ' type="button" data="{play: \'Play\'}" target="_blank" disabled="1">{title}</base:cta>',
            '<button data-play="Play"'
            . ' class="CallToAction CallToAction--outline CallToAction--inverted CallToAction--theme-light Extra"'
            . ' type="button" disabled="disabled">'
            . '<span class="CallToAction__content">Rock &amp; Roll</span></button>',
        ];
    }

    /**
     * A call to action is a link or a button with the same classes
     *
     * @param string $template Template
     * @param string $expected Markup
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws InvalidArgumentException If the request is invalid
     */
    #[DataProvider('callsToAction')]
    public function testACallToActionIsALinkOrAButton(string $template, string $expected): void
    {
        self::assertSame($expected, $this->render($template, ['title' => 'Rock & Roll']));
    }

    /**
     * The text of a markup is escaped once when the template writes it, and a variable holds it as it is
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws InvalidArgumentException If the request is invalid
     */
    public function testTheTextOfAMarkupIsEscapedOnce(): void
    {
        $template = '<p title="{title -> base:format.plain()}">{title -> base:format.plain()}</p>'
            . '<f:variable name="text" value="{title -> base:format.plain()}" />{text}';
        $variables = ['title' => "Wir <3 <em>Kopf</em> &amp;\nFuß"];

        self::assertSame(
            '<p title="Wir &lt;3 Kopf &amp; Fuß">Wir &lt;3 Kopf &amp; Fuß</p>Wir &lt;3 Kopf &amp; Fuß',
            $this->render($template, $variables),
        );
    }

    /**
     * The text of a markup keeps its lines on request, as a transcript does
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws InvalidArgumentException If the request is invalid
     */
    public function testTheTextOfAMarkupKeepsItsLines(): void
    {
        $variables = ['text' => "<b>Ada:</b> Servus!\nJo: Hallo &amp; danke\n"];

        self::assertSame(
            "Ada: Servus!\nJo: Hallo &amp; danke",
            $this->render('{text -> base:format.plain(lines: 1)}', $variables),
        );
    }

    /**
     * Templates with markup that needs JavaScript, and what a page of type 2800 has of it
     *
     * @return iterable<string, array{string, string}>
     */
    public static function writtenMarkup(): iterable
    {
        yield 'markup' => [
            '<base:script.write> <button>{title}</button> </base:script.write>',
            '<script type="text/html" data-write=""><button>Rock &amp; Roll</button></script>',
        ];
        yield 'condition' => [
            '<base:script.write condition="navigator.share" excludeTypes="98, 99"><b>Share</b></base:script.write>',
            '<script type="text/html" data-write="navigator.share"><b>Share</b></script>',
        ];
        yield 'excluded type' => [
            '<base:script.write excludeTypes="99,2800"><button>Play</button></base:script.write>',
            '',
        ];
        yield 'no markup' => ['<base:script.write> <f:if condition="0">Play</f:if> </base:script.write>', ''];
    }

    /**
     * Markup that needs JavaScript is in a data block, and the page loads the script that puts it into its place
     *
     * @param string $template Template
     * @param string $expected Markup
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws InvalidArgumentException If the request is invalid
     */
    #[DataProvider('writtenMarkup')]
    public function testMarkupThatNeedsJavaScriptIsInADataBlock(string $template, string $expected): void
    {
        self::assertSame($expected, $this->render($template, ['title' => 'Rock & Roll'], null, '2800'));
        self::assertSame(
            '' === $expected ? [] : [Bundles::RUNTIME],
            $this->get(AssetCollector::class)->getJavaScriptModules(),
        );
    }

    /**
     * Headings get their levels from how they nest, and contexts restore them
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws InvalidArgumentException If the request is invalid
     */
    public function testHeadingsFollowTheNesting(): void
    {
        $page = $this->document(<<<'HTML'
            <base:heading content="{title}">
                <base:heading content="Section">
                    <f:variable name="marker" value="{base:heading.context.get()}" />
                    <base:heading content="Sub" class="Extra">
                        <p id="next">{base:heading.level.next()} {base:heading.type.get()}</p>
                    </base:heading>
                    <base:heading.context.restore context="{marker}" />
                    <base:heading content="Sibling" />
                    <base:heading.context.shift by="1"><base:heading content="Shifted" /></base:heading.context.shift>
                    <base:heading.context.shift><base:heading content="Unshifted" /></base:heading.context.shift>
                    <base:heading content="Hidden" hidden="1" />
                    <base:heading content="Deep" level="8" restoreContext="0" />
                </base:heading>
            </base:heading>
            HTML, ['title' => 'The <code>picture</code> element, <span lang="fr">s’il vous plaît</span>']);

        $title = $page->querySelector('h1.Heading--xx-large');
        self::assertSame('picture', $title?->querySelector('code')?->textContent);
        self::assertSame('fr', $title->querySelector('span')?->getAttribute('lang'));
        self::assertSame('Section', $page->querySelector('h2')?->textContent);
        self::assertSame('Heading Heading--large Extra', $page->querySelector('h3')?->getAttribute('class'));
        self::assertSame('4 3', $page->getElementById('next')?->textContent);
        self::assertSame(
            ['Sub', 'Sibling', 'Unshifted', 'Hidden'],
            array_map(
                static fn(Element $heading): string => $heading->textContent ?? '',
                iterator_to_array($page->querySelectorAll('h3')),
            ),
        );
        self::assertSame('Shifted', $page->querySelector('h4')?->textContent);
        self::assertSame('Hidden', $page->querySelector('.Heading--hidden')?->textContent);

        $deep = $page->querySelector('[role="heading"]');
        self::assertSame('8', $deep?->getAttribute('aria-level'));
        self::assertSame('Heading Heading--x-small Heading--skipped', $deep->getAttribute('class'));
    }

    /**
     * A shift after a restore to the start of the page keeps the first level, so no second h1 follows it
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws InvalidArgumentException If the request is invalid
     */
    public function testShiftAfterAnEmptyMarker(): void
    {
        $page = $this->document(<<<'HTML'
            <base:heading content="Title" />
            <base:heading.context.restore context="" />
            <base:heading.context.shift by="1"><p>Accordion</p></base:heading.context.shift>
            <base:heading content="After" />
            HTML);

        self::assertSame('After', $page->querySelector('h2')?->textContent);
        self::assertCount(1, $page->querySelectorAll('h1'));
    }

    /**
     * A content element that fails closes its heading, shift and entity, as TYPO3 renders the rest of the page in
     * production
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws InvalidArgumentException If the request is invalid
     */
    public function testFailingContentLeavesNoState(): void
    {
        try {
            $this->render(<<<'HTML'
                <base:heading content="Broken">
                    <base:heading.context.shift by="1">
                        <base:structuredData.entityContext.wrap id="#broken">
                            <f:render partial="Missing" />
                        </base:structuredData.entityContext.wrap>
                    </base:heading.context.shift>
                </base:heading>
                HTML);
            self::fail('The missing partial is an error');
        } catch (Exception $exception) {
            // Expected, as in a content element whose error TYPO3 shows
            self::assertStringContainsString('Missing', $exception->getMessage());
        }

        $page = $this->document('<base:heading content="Next" /><p>{base:structuredData.entityContext.get()}</p>');

        // As after the section of a heading of the first level that rendered
        self::assertSame('Next', $page->querySelector('h2')?->textContent);
        self::assertSame('', $page->querySelector('p')?->textContent);
    }

    /**
     * Templates build one graph; ids are relative to the page or the site
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws InvalidArgumentException If the request is invalid
     * @throws JsonException If the graph cannot be encoded
     */
    public function testTemplatesBuildOneGraph(): void
    {
        $output = $this->render(<<<'HTML'
            <base:structuredData.set id="#event" key="name" value="Summit" />
            <base:structuredData.register type="Event" id="#event" data="{url: 'https://example.org/'}" />
            <base:structuredData.entityContext.wrap id="#event">
                <base:structuredData.add id="{base:structuredData.entityContext.get()}" key="performer"
                    value="{base:structuredData.idref(id: '#ada', global: 1, object: 1)}" />
                <p>{base:structuredData.entityContext.get()}</p>
            </base:structuredData.entityContext.wrap>
            <p>{base:structuredData.idref()} {base:structuredData.idref(id: '#event')}</p>
            HTML);

        self::assertStringContainsString('<p>http://localhost/summit#event</p>', $output);
        self::assertStringContainsString('<p>http://localhost/summit http://localhost/summit#event</p>', $output);
        self::assertSame(
            '{"@context":"https://schema.org","@graph":[{"@type":"Event","@id":"http://localhost/summit#event",'
            . '"url":"https://example.org/","name":"Summit","performer":[{"@id":"http://localhost/summit#ada"}]}]}',
            $this->get(StructuredDataGraph::class)->toJson(),
        );
    }

    /**
     * Link targets are resolved into their parts
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws InvalidArgumentException If the request is invalid
     */
    public function testLinkTargetsResolveIntoTheirParts(): void
    {
        $output = $this->render(<<<'HTML'
            <f:for each="{links}" as="link">{f:variable(name: 'info', value: '{base:link.info(typolink: link)}')}
            [{info.type}|{info.host}|{info.email}|{info.phone}|{info.page}|{info.external ? 'external' : ''}]
            </f:for>
            HTML, ['links' => [
            'https://www.example.org/path _blank',
            'mailto:ada@example.org',
            'tel:+49123',
            't3://page?uid=7',
            '',
            't3://unknown?uid=1',
        ]]);

        self::assertStringContainsString('[url|www.example.org||||external]', $output);
        self::assertStringContainsString('[email|example.org|ada@example.org|||]', $output);
        self::assertStringContainsString('[telephone|||+49123||]', $output);
        self::assertStringContainsString('[page||||7|]', $output);
        self::assertStringContainsString('[none|||||]', $output);
        self::assertStringContainsString('[unknown|||||]', $output);
    }

    /**
     * An absolute address of the site, of any of its languages, is no external link
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     */
    public function testOwnAddressesAreNotExternal(): void
    {
        $site = new Site('example', 1, [
            'base' => 'https://example.org/',
            'languages' => [
                ['languageId' => 0, 'locale' => 'en_US.UTF-8', 'base' => '/', 'title' => 'English'],
                ['languageId' => 1, 'locale' => 'de_DE.UTF-8', 'base' => 'https://example.de/', 'title' => 'Deutsch'],
            ],
        ]);
        $links = $this->get(LinkInfoFactory::class);

        self::assertFalse($links->create('https://example.org/contact', $site)->isExternal());
        self::assertFalse($links->create('https://EXAMPLE.de/kontakt', $site)->isExternal());
        self::assertTrue($links->create('https://www.example.org/contact', $site)->isExternal());
        self::assertTrue($links->create('https://example.org/contact')->isExternal());
    }

    /**
     * A licence that is no proper name is named in the language of the page
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws InvalidArgumentException If the request is invalid
     */
    public function testAttributionInTheLanguageOfThePage(): void
    {
        $image = $this->file('rights.png');
        $image->getMetaData()->add(['creator' => 'Ada', 'tx_twbase_license' => 'all'])->save();
        $german = new SiteLanguage(1, 'de_DE.UTF-8', new Uri('/de/'), ['title' => 'Deutsch']);
        $source = '<f:variable name="attribution" value="{base:file.attribution(file: image)}" />'
            . '<p>{attribution.licenseName} {attribution.licenseUrl}</p>';

        self::assertSame('<p>All rights reserved </p>', trim($this->render($source, ['image' => $image])));
        self::assertSame('<p>Alle Rechte vorbehalten </p>', trim($this->render($source, ['image' => $image], $german)));

        // The dedication to the public domain has a name, and Creative Commons translates its deed
        $image->getMetaData()->add(['tx_twbase_license' => 'CC0'])->save();
        self::assertSame(
            '<p>Kein Urheberrechtsschutz (CC0) https://creativecommons.org/publicdomain/zero/1.0/deed.de</p>',
            trim($this->render($source, ['image' => $image], $german)),
        );
    }

    /**
     * The address of a file, or of a reference to it, is that of its original, absolute
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws InvalidArgumentException If the request is invalid
     */
    public function testUriOfAFile(): void
    {
        $image = $this->file('address.png');
        $reference = new FileReference(['uid' => 1, 'uid_local' => $image->getUid()]);
        $model = new ExtbaseFileReference();
        $model->setOriginalResource($reference);

        foreach ([$image, $reference, $model] as $file) {
            self::assertSame(
                'http://localhost/fileadmin/address.png',
                trim($this->render('{base:file.uri(file: image)}', ['image' => $file])),
            );
        }
    }

    /**
     * The attribution names source, creator, year and licence, linked and in RDFa about the file, and tells the image
     * in the structured data the same
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws InvalidArgumentException If the request is invalid
     * @throws JsonException If the graph cannot be encoded
     * @throws RuntimeException If the storage of the image cannot be found
     */
    public function testAttributionComponent(): void
    {
        $image = $this->file('credit.png');
        $image->getMetaData()->add([
            'creator' => 'Ada & Co',
            'tx_twbase_creator_url' => 'https://ada.example.org/',
            'source' => 'https://images.example.org/credit',
            'tx_twbase_creation_year' => 2019,
            'tx_twbase_license' => 'BY-ND',
        ])->save();
        $page = $this->attribution($image, 'class="Credit"');

        $attribution = $page->querySelector('div.Attribution.Credit');
        self::assertInstanceOf(Element::class, $attribution);
        // Never the original, whose metadata may name a place or a device
        $address = $this->get(WholePicture::class)->uri($image, $this->request());
        self::assertStringStartsWith('http://localhost/fileadmin/_processed_/', $address);
        self::assertSame($address, $attribution->getAttribute('about'));
        self::assertSame(
            'dc: http://purl.org/dc/terms/ cc: http://creativecommons.org/ns#',
            $attribution->getAttribute('prefix'),
        );
        self::assertSame(
            'Source: images.example.org, Ada & Co, 2019, CC BY-ND 4.0',
            $this->text($attribution),
        );
        self::assertSame(
            'https://images.example.org/credit',
            $attribution->querySelector('a:first-child')?->getAttribute('href'),
        );
        $creator = $attribution->querySelector('a[property="cc:attributionName"][rel="cc:attributionURL"]');
        self::assertSame('https://ada.example.org/', $creator?->getAttribute('href'));
        $year = $attribution->querySelector('time[property="dc:dateCopyrighted"]');
        self::assertSame('2019', $year?->getAttribute('datetime'));
        self::assertSame(
            'https://creativecommons.org/licenses/by-nd/4.0/legalcode',
            $attribution->querySelector('a[rel="license"]')?->getAttribute('href'),
        );
        self::assertSame(
            '{"@context":"https://schema.org","@graph":[{"@type":"ImageObject",'
            . '"@id":"' . $address . '","contentUrl":"' . $address . '",'
            . '"author":"Ada \\u0026 Co","creator":"Ada \\u0026 Co","copyrightHolder":"Ada \\u0026 Co",'
            . '"copyrightYear":2019,'
            . '"license":"https://creativecommons.org/licenses/by-nd/4.0/legalcode",'
            . '"sameAs":"https://images.example.org/credit"}]}',
            $this->get(StructuredDataGraph::class)->toJson(),
        );
    }

    /**
     * Without addresses, the attribution names creator and licence as text, after the title of the file if given;
     * without creator and licence, nothing renders
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws InvalidArgumentException If the request is invalid
     */
    public function testAttributionComponentWithoutAddresses(): void
    {
        $image = $this->file('rights.png');
        $image->getMetaData()->add(['creator' => 'Ada', 'tx_twbase_license' => 'all'])->save();
        $page = $this->attribution($image, 'title="Sunset"');

        self::assertSame(
            'Sunset, Source: Ada, All rights reserved',
            $this->text($page->querySelector('.Attribution')),
        );
        self::assertCount(0, $page->querySelectorAll('a'));
        self::assertNotNull($page->querySelector('span[property="cc:attributionName"]'));

        // An image without a copy is a nameless file, lest the licence count for the page
        $broken = $this->file('broken.png');
        file_put_contents($this->instancePath . '/fileadmin/broken.png', 'no image');
        $broken->getMetaData()->add(['creator' => 'Ada'])->save();
        self::assertSame(
            '[_:file-' . $broken->getUid() . ']',
            $this->attribution($broken)->querySelector('.Attribution')?->getAttribute('about'),
        );

        $unknown = $this->file('unknown.png');
        $unknown->getMetaData()->add(['source' => 'https://images.example.org/unknown'])->save();
        self::assertNull($this->attribution($unknown)->querySelector('.Attribution'));

        $german = new SiteLanguage(1, 'de_DE.UTF-8', new Uri('/de/'), ['title' => 'Deutsch']);
        self::assertSame(
            'Quelle: Ada, Alle Rechte vorbehalten',
            $this->text($this->attribution($image, '', $german)->querySelector('.Attribution')),
        );
    }

    /**
     * The attribution escapes every value of the metadata and of its title, and it links web addresses only
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws InvalidArgumentException If the request is invalid
     */
    public function testAttributionEscapesItsValues(): void
    {
        $image = $this->file('escape.png');
        $image->getMetaData()->add([
            'creator' => '<img src=x onerror=alert(1)> & Co',
            'tx_twbase_creator_url' => 'https://ada.example.org/" onmouseover="alert(2)',
            'source' => 'javascript:alert(3)',
            'tx_twbase_license' => 'custom',
            'tx_twbase_license_name' => '<b>Own</b>',
            'tx_twbase_license_url' => 'data:text/html,<script>alert(4)</script>',
        ])->save();
        $output = $this->render(
            '<twc:file.attribution file="{file}" title="{title}" />',
            ['file' => $image, 'title' => '<i>Dawn</i> & "Dusk"'],
            new SiteLanguage(0, 'en_US.UTF-8', new Uri('/'), ['title' => 'English']),
        );
        $page = HTMLDocument::createFromString('<!doctype html>' . $output, LIBXML_NOERROR);
        $attribution = $page->querySelector('.Attribution');

        self::assertSame(
            '<i>Dawn</i> & "Dusk", Source: <img src=x onerror=alert(1)> & Co, <b>Own</b>',
            $this->text($attribution),
        );
        self::assertCount(0, $page->querySelectorAll('img, i, b, script, [onmouseover]'));
        $links = $page->querySelectorAll('.Attribution a');
        self::assertCount(1, $links);
        self::assertSame('https://ada.example.org/" onmouseover="alert(2)', $links->item(0)?->getAttribute('href'));
    }

    /**
     * A video offers its sources, still image and shown text tracks, except in SRT, which no browser reads; the
     * structured data learn it with its files, captions and transcripts; its own escaped values stay text
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws InvalidArgumentException If the request is invalid
     * @throws JsonException If the graph is no JSON
     * @throws RuntimeException If the storage of the still image cannot be found
     */
    public function testPlayerOfAVideo(): void
    {
        $video = $this->reference($this->file('clip.mp4'), ['alternative' => 'Clip <b>&</b> more']);
        $transcript = '<h2>Talk</h2> <p>Hi &amp; bye</p>';
        $captions = ['kind' => 'captions', 'language' => '', 'render' => 1];
        $subtitles = ['kind' => 'subtitles', 'language' => 'ab', 'render' => 0];
        $tracks = [
            ['data' => $captions, 'files' => [$this->file('clip.vtt')]],
            ['data' => $captions, 'files' => [$this->file('clip.srt')]],
            ['data' => $subtitles, 'files' => [$this->file('clip.srt')]],
            ['data' => ['kind' => 'transcript', 'language' => 'en', 'render' => 1, 'transcript' => $transcript]],
        ];
        $page = $this->document(
            '<twc:media.player type="video" sources="{0: video}" tracks="{tracks}" poster="{poster}" language="en" />',
            ['video' => $video, 'tracks' => $tracks, 'poster' => $this->file('clip.png')],
        );

        $element = $page->querySelector('video[preload="metadata"]');
        // Until lean-media has measured the video, the still image is the original
        self::assertSame('/fileadmin/clip.png', $element?->getAttribute('poster'));
        $source = $page->querySelector('video source[src="/fileadmin/clip.mp4"]');
        self::assertSame('video/mp4', $source?->getAttribute('type'));
        $shown = $page->querySelectorAll('video track');
        self::assertCount(1, $shown);
        self::assertSame(
            ['captions (en)', '/fileadmin/clip.vtt', 'captions', 'en'],
            array_map(
                static fn(string $name): ?string => $shown->item(0)?->getAttribute($name),
                ['label', 'src', 'kind', 'srclang'],
            ),
        );
        self::assertSame('/fileadmin/clip.mp4', $page->querySelector('video p a')?->getAttribute('href'));

        $host = 'http://localhost/fileadmin/';
        $graph = json_decode($this->get(StructuredDataGraph::class)->toJson(), true, 8, JSON_THROW_ON_ERROR);
        $thumbnail = $this->get(WholePicture::class)->uri($this->file('clip.png'), $this->request());
        self::assertStringStartsWith($host . '_processed_/', $thumbnail);
        self::assertSame(['@context' => 'https://schema.org', '@graph' => [[
            '@type' => 'VideoObject',
            '@id' => $host . 'clip.mp4',
            'name' => 'Clip <b>&</b> more',
            'uploadDate' => '1970-01-01T00:00:00+00:00',
            'thumbnailUrl' => $thumbnail,
            'contentUrl' => [$host . 'clip.mp4'],
            'encoding' => [
                ['@type' => 'MediaObject', 'contentUrl' => $host . 'clip.mp4', 'encodingFormat' => 'video/mp4'],
            ],
            'caption' => [
                ['@type' => 'MediaObject', 'contentUrl' => $host . 'clip.vtt', 'encodingFormat' => 'text/vtt'],
                ['@type' => 'MediaObject', 'contentUrl' => $host . 'clip.srt', 'encodingFormat' => 'text/plain'],
            ],
            'transcript' => ['Talk Hi & bye'],
        ]]], $graph);
    }

    /**
     * Every file that the fields of video, audio and their tracks allow is a file TYPO3 accepts, with a type of its own
     * for playlists and M4A
     *
     * @return void
     */
    public function testMediaFilesAreAccepted(): void
    {
        $configuration = $GLOBALS['TYPO3_CONF_VARS'] ?? null;
        self::assertIsArray($configuration);
        $system = $configuration['SYS'] ?? null;
        self::assertIsArray($system);
        $accepted = [];
        foreach (['mediafile_ext', 'textfile_ext', 'miscfile_ext'] as $list) {
            $extensions = $system[$list] ?? null;
            self::assertIsString($extensions);
            $accepted = [...$accepted, ...explode(',', $extensions)];
        }

        foreach (['mp4', 'webm', 'ogv', 'm3u8', 'mp3', 'm4a', 'ogg', 'oga', 'wav', 'vtt', 'srt', 'txt'] as $extension) {
            self::assertContains($extension, $accepted);
        }

        $types = $system['FileInfo'] ?? null;
        self::assertIsArray($types);
        self::assertSame(
            ['m3u8' => 'application/x-mpegurl', 'm4a' => 'audio/mp4'],
            array_intersect_key((array) ($types['fileExtensionToMimeType'] ?? []), ['m3u8' => 1, 'm4a' => 1]),
        );
    }

    /**
     * An audio without its own fallback text links to its last source, and its structured data name it an audio
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws InvalidArgumentException If the request is invalid
     * @throws JsonException If the graph is no JSON
     */
    public function testPlayerOfAnAudio(): void
    {
        $page = $this->document(
            '<twc:media.player type="audio" sources="{0: first, 1: last}" class="Audio" />',
            ['first' => $this->file('talk.mp4'), 'last' => $this->file('talk.png')],
        );

        self::assertCount(2, $page->querySelectorAll('audio.Audio[controls] source'));
        self::assertSame('/fileadmin/talk.png', $page->querySelector('audio p a')?->getAttribute('href'));
        self::assertNull($page->querySelector('track, [poster]'));
        self::assertStringContainsString('"@type":"AudioObject"', $this->get(StructuredDataGraph::class)->toJson());
    }

    /**
     * Pictures offer modern formats in several widths, with attribution from the metadata
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws InvalidArgumentException If the request is invalid
     */
    public function testPictureAndAttribution(): void
    {
        $image = $this->file('picture.png');
        $image->getMetaData()
            ->add(['alternative' => 'A test', 'creator' => 'Ada', 'tx_twbase_license' => 'BY'])
            ->save();
        $page = $this->document(<<<'HTML'
            <base:picture image="{image}" srcset="200w, 400w, 1600w" sizes="50vw" class="Photo"
                formats="avif, gif, webp" />
            <f:variable name="attribution" value="{base:file.attribution(file: image)}" />
            <p>{attribution.creator}, {attribution.licenseName}</p>
            HTML, ['image' => $image]);

        $sources = $page->querySelectorAll('picture source');
        self::assertCount(2, $sources);
        self::assertSame('image/avif', $sources->item(0)?->getAttribute('type'));
        self::assertStringContainsString('.avif 400w', (string) $sources->item(0)->getAttribute('srcset'));
        self::assertSame('image/webp', $sources->item(1)?->getAttribute('type'));

        $img = $page->querySelector('picture img');
        self::assertSame('A test', $img?->getAttribute('alt'));
        self::assertSame('lazy', $img->getAttribute('loading'));
        self::assertSame('Photo', $img->getAttribute('class'));
        self::assertSame('800', $img->getAttribute('width'));
        self::assertSame('600', $img->getAttribute('height'));
        self::assertStringContainsString('800w', (string) $img->getAttribute('srcset'));
        self::assertSame('50vw', $img->getAttribute('sizes'));
        self::assertStringContainsString('200w', (string) $img->getAttribute('srcset'));
        self::assertSame('Ada, CC BY 4.0', trim((string) $page->querySelector('p')?->textContent));
    }

    /**
     * A single address of an image comes in at most its width, never wider than its original, and a height narrows it
     * to the ratio around its middle
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws InvalidArgumentException If the request is invalid
     */
    public function testPictureUriInOneWidth(): void
    {
        $image = $this->file('still.png');
        $page = $this->document(<<<'HTML'
            <div id="narrow">{base:picture.uri(image: image, width: 400, height: 200)}</div>
            <div id="wide">{base:picture.uri(image: image, width: 2000)}</div>
            <div id="same">{base:picture.uri(image: image, width: 2400, height: 1801)}</div>
            HTML, ['image' => $image]);

        $size = function (string $id) use ($page): array {
            $uri = ltrim(trim((string) $page->querySelector('#' . $id)?->textContent), '/');
            $size = getimagesize($this->instancePath . '/' . $uri);
            self::assertIsArray($size);

            return [$size[0], $size[1]];
        };
        self::assertSame([400, 200], $size('narrow'));
        self::assertSame([800, 600], $size('wide'));
        // Narrowed to 2400:1801, the image would lose less than a pixel of its width, so it stays whole
        $text = static fn(string $id): string => trim((string) $page->querySelector('#' . $id)?->textContent);
        self::assertSame($text('wide'), $text('same'));
    }

    /**
     * The address of a whole image for machines is never that of the original, also for an image that TYPO3 has nothing
     * to do for; the crop of a reference does not count, and a graphic that nothing converts has no address
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws InvalidArgumentException If the request is invalid
     */
    public function testAddressOfAWholeImageIsNotTheOriginal(): void
    {
        $image = $this->file('place.png');
        $crop = json_encode(['default' => ['cropArea' => ['x' => 0, 'y' => 0, 'width' => 0.5, 'height' => 0.5]]]);
        $page = $this->document(<<<'HTML'
            <p>{base:picture.whole(image: image)}</p><p>{base:picture.whole(image: reference)}</p>
            HTML, ['image' => $image, 'reference' => $this->reference($image, ['crop' => $crop])]);

        $uri = (string) $page->querySelector('p')?->textContent;
        self::assertMatchesRegularExpression('#^http://localhost/.+/_processed_/.+\.webp$#', $uri);
        self::assertSame($uri, $page->querySelector('p + p')?->textContent);
        $size = getimagesize($this->instancePath . parse_url($uri, PHP_URL_PATH));
        self::assertSame([800, 600], \is_array($size) ? \array_slice($size, 0, 2) : null);
    }

    /**
     * A picture never moves by itself: a GIF comes as PNG with its first frame, also in its own width
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws InvalidArgumentException If the request is invalid
     */
    public function testPictureShowsTheFirstFrameOfAGif(): void
    {
        $image = $this->file('moving.gif');
        $page = $this->document('<base:picture image="{image}" srcset="400w, 1200w" alt="" />', ['image' => $image]);

        self::assertCount(2, $page->querySelectorAll('picture source'));
        $img = $page->querySelector('picture img');
        self::assertInstanceOf(Element::class, $img);
        self::assertStringEndsWith('.png', (string) $img->getAttribute('src'));
        self::assertStringNotContainsString('.gif', (string) $img->getAttribute('srcset'));
        self::assertSame('800', $img->getAttribute('width'));
        self::assertSame('600', $img->getAttribute('height'));
    }

    /**
     * A format that TYPO3 cannot write gets no source, instead of one with the original or another format
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws InvalidArgumentException If the request is invalid
     */
    public function testPictureLeavesOutFormatsThatFail(): void
    {
        // TYPO3 runs ImageMagick with Symfony Process, which passes $_ENV on to it
        $_ENV['TW_BASE_FAILING_FORMAT'] = 'avif';
        try {
            $page = $this->document('<base:picture image="{image}" srcset="200w, 400w" />', [
                'image' => $this->file('failing.png'),
            ]);
        } finally {
            unset($_ENV['TW_BASE_FAILING_FORMAT']);
        }

        $sources = $page->querySelectorAll('picture source');
        self::assertCount(1, $sources);
        self::assertSame('image/webp', $sources->item(0)?->getAttribute('type'));
    }

    /**
     * A file that is missing or deleted renders nothing, as with f:image, and has no address
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws InvalidArgumentException If the request is invalid
     */
    public function testMissingPictureRendersNothing(): void
    {
        $missing = $this->file('missing.png');
        $missing->setMissing(true);
        $deleted = $this->file('deleted.png');
        $deleted->setDeleted();
        $source = '<base:picture image="{image}" />{base:picture.uri(image: image, width: 400)}'
            . '{base:picture.whole(image: image)}';

        self::assertSame('', trim($this->render($source, ['image' => $missing])));
        self::assertSame('', trim($this->render($source, ['image' => $deleted])));
    }

    /**
     * Vector graphics render as they are
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws InvalidArgumentException If the request is invalid
     */
    public function testVectorGraphics(): void
    {
        $page = $this->document('<base:picture image="{image}" alt="" />', ['image' => $this->file('logo.svg')]);

        self::assertCount(0, $page->querySelectorAll('source'));
        $img = $page->querySelector('img');
        self::assertSame('', $img?->getAttribute('alt'));
        self::assertStringEndsWith('/logo.svg', (string) $img->getAttribute('src'));
    }

    /**
     * The largest width and height scale the size of an image down and never up, both with their ratio
     *
     * @param string       $name     File
     * @param string       $limits   Largest width and height
     * @param list<string> $expected Width and height
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws InvalidArgumentException If the request is invalid
     */
    #[TestWith(['photo.png', 'maxWidth="400" maxHeight="150"', ['200', '150']])]
    #[TestWith(['logo.svg', 'maxWidth="5" maxHeight="8"', ['5', '5']])]
    #[TestWith(['logo.svg', 'maxWidth="160" maxHeight="120"', ['10', '10']])]
    public function testPictureHasALargestSize(string $name, string $limits, array $expected): void
    {
        $template = '<base:picture image="{image}" alt="" ' . $limits . ' />';
        $img = $this->document($template, ['image' => $this->file($name)])->querySelector('img');

        self::assertSame($expected, [$img?->getAttribute('width'), $img?->getAttribute('height')]);
    }

    /**
     * Render a template
     *
     * @param string               $source    Template source
     * @param array<string, mixed> $variables Variables
     * @param SiteLanguage|null    $language  Language of the page, if it has one
     * @param string               $type      Type of the page
     *
     * @return string
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws InvalidArgumentException If the request is invalid
     */
    private function render(
        string $source,
        array $variables = [],
        ?SiteLanguage $language = null,
        string $type = '0',
    ): string {
        $request = $this->request($language)->withAttribute('routing', new PageArguments(1, $type, []));
        $context = $this->get(RenderingContextFactory::class)->create([], $request);
        $context->setAttribute(ServerRequestInterface::class, $request);
        $context->getTemplatePaths()->setTemplateSource($source);
        $view = new TemplateView($context);
        $view->assignMultiple($variables);
        $output = $view->render();
        self::assertIsString($output);

        return $output;
    }

    /**
     * Request of a page in the frontend, which is also the request of the test
     *
     * @param SiteLanguage|null $language Language of the page, if it has one
     *
     * @return ServerRequestInterface
     *
     * @throws InvalidArgumentException If the request is invalid
     */
    private function request(?SiteLanguage $language = null): ServerRequestInterface
    {
        $request = new ServerRequest('http://localhost/summit', 'GET', null, [], ['HTTP_HOST' => 'localhost'])
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_FE);
        $request = $request->withAttribute('normalizedParams', NormalizedParams::createFromRequest($request));
        if ($language instanceof SiteLanguage) {
            $request = $request->withAttribute('language', $language);
        }

        $GLOBALS['TYPO3_REQUEST'] = $request;

        return $request;
    }

    /**
     * Render a template into a document
     *
     * @param string               $source    Template source
     * @param array<string, mixed> $variables Variables
     *
     * @return HTMLDocument
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws InvalidArgumentException If the request is invalid
     */
    private function document(string $source, array $variables = []): HTMLDocument
    {
        return HTMLDocument::createFromString('<!doctype html>' . $this->render($source, $variables), LIBXML_NOERROR);
    }

    /**
     * Text of an element, with its whitespace collapsed as a browser shows it
     *
     * @param Element|null $element Element
     *
     * @return string
     */
    private function text(?Element $element): string
    {
        return trim((string) preg_replace('/\s+/', ' ', (string) $element?->textContent));
    }

    /**
     * Attribution of a file, rendered by its component
     *
     * @param File              $file       File
     * @param string            $attributes Further attributes of the component
     * @param SiteLanguage|null $language   Language of the page, English without
     *
     * @return HTMLDocument
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws InvalidArgumentException If the request is invalid
     */
    private function attribution(File $file, string $attributes = '', ?SiteLanguage $language = null): HTMLDocument
    {
        $language ??= new SiteLanguage(0, 'en_US.UTF-8', new Uri('/'), ['title' => 'English']);
        $output = $this->render(
            '<twc:file.attribution file="{file}" ' . $attributes . ' />',
            ['file' => $file],
            $language,
        );

        return HTMLDocument::createFromString('<!doctype html>' . $output, LIBXML_NOERROR);
    }

    /**
     * A reference to a file, with its own properties
     *
     * @param File                 $file       File
     * @param array<string, mixed> $properties Properties of the reference, such as its alternative text
     *
     * @return FileReference
     *
     * @throws InvalidArgumentException If the file is missing
     */
    private function reference(File $file, array $properties): FileReference
    {
        $defaults = ['uid' => 1, 'uid_local' => $file->getUid(), 'title' => null, 'description' => null];

        return new FileReference($properties + $defaults);
    }

    /**
     * A file in fileadmin
     *
     * @param string $name Name; PNG files are an image of 800 by 600 pixels, SVG files a square, MP4 files a clip and
     *                     text tracks empty
     *
     * @return File
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws InvalidArgumentException If the request is invalid
     */
    private function file(string $name): File
    {
        $this->request();
        $this->get(StorageRepository::class)->createLocalStorage('fileadmin', 'fileadmin/', 'relative', '', true);
        $path = $this->instancePath . '/fileadmin/' . $name;
        if (str_ends_with($name, '.svg')) {
            file_put_contents($path, '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"/>');
        } elseif (str_ends_with($name, '.mp4')) {
            copy(__DIR__ . '/Fixtures/Media/clip.mp4', $path);
        } elseif (preg_match('/\\.(vtt|srt)$/', $name) === 1) {
            file_put_contents($path, "WEBVTT\n");
        } else {
            $image = imagecreatetruecolor(800, 600);
            self::assertInstanceOf(GdImage::class, $image);
            imagepng($image, $path);
        }

        $file = $this->get(ResourceFactory::class)->getFileObjectFromCombinedIdentifier('1:/' . $name);
        self::assertInstanceOf(File::class, $file);

        return $file;
    }
}
