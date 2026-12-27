<?php

/**
 * Icons in templates and in select fields of the backend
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

use DOMException;
use InvalidArgumentException;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Container\ContainerExceptionInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use RuntimeException;
use Tollwerk\TwBase\Exception\UnexpectedValueException;
use Tollwerk\TwBase\Html\PageShrinker;
use Tollwerk\TwBase\Icon\IconLibrary;
use Tollwerk\TwBase\Icon\IconSprite;
use TYPO3\CMS\Core\Cache\Exception\InvalidDataException;
use TYPO3\CMS\Core\Exception as CoreException;
use TYPO3\CMS\Core\Http\MiddlewareStackResolver;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Http\StreamFactory;
use TYPO3\CMS\Fluid\Core\Rendering\RenderingContextFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use TYPO3Fluid\Fluid\View\TemplateView;

/**
 * Icons in templates and in select fields of the backend
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */
final class IconTest extends FunctionalTestCase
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
     * Two folders with icons; both have a "Plus"
     *
     * @var array<string, mixed>
     */
    #[Override]
    protected array $configurationToUseInTestInstance = [
        'EXTCONF' => ['tw_base' => ['iconFolders' => [
            100 => 'EXT:tw_base/tests/Functional/Fixtures/Icons/Site',
            10 => 'EXT:tw_base/tests/Functional/Fixtures/Icons/Base',
        ]]],
    ];

    /**
     * An icon has the size of its viewBox and is hidden from assistive technology
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     */
    public function testAnIconComesWithItsMarkup(): void
    {
        self::assertSame(
            '<svg class="Icon Icon--inline Icon--theme-default Icon--link" viewBox="0 0 24 24" width="24" height="24"'
            . ' aria-hidden="true" focusable="false">'
            . '<use xlink:href="#icon-WindowExternal"/></svg>',
            $this->render('<base:icon icon="WindowExternal" class="Icon--link" />'),
        );
    }

    /**
     * The folder with the higher number wins, and content may name an icon in lower case or by its file
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws DOMException If an icon cannot be written as markup
     */
    public function testAnIconOfTheSiteReplacesTheOneOfAnExtension(): void
    {
        $icon = $this->render('<base:icon icon="Plus" />');

        self::assertStringContainsString('viewBox="-8 4 16 20.5" fill="none" width="16" height="20.5"', $icon);
        self::assertSame('<circle r="3"/><path d="M3 3h3"/>', $this->get(IconLibrary::class)->icon('Plus')?->content);
        self::assertSame($icon, $this->render('<base:icon icon="plus" />'));
        self::assertSame($icon, $this->render('<base:icon icon="Plus.svg" />'));
    }

    /**
     * An unknown icon leaves a comment, also if its name leads out of the folder
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     */
    public function testAnUnknownIconLeavesAComment(): void
    {
        self::assertSame('<!-- Unknown SVG icon "Unknown" -->', $this->render('<base:icon icon="Unknown" />'));
        self::assertSame(
            '<!-- Unknown SVG icon "../../../../../Resources/Public/Icons/Extension" -->',
            $this->render('<base:icon icon="../../../../../Resources/Public/Icons/Extension" />'),
        );
    }

    /**
     * HTML and the same HTML with its icons
     *
     * @return iterable<string, array{string, string}>
     */
    public static function pages(): iterable
    {
        $plus = '<circle r="3"/><path d="M3 3h3"/>';
        $sprite = '<svg style="position:absolute!important;overflow:hidden!important;clip:rect(0 0 0 0)!important;'
            . 'height:1px!important;width:1px!important;margin:-1px!important;padding:0!important;'
            . 'border:0!important" aria-hidden="true"><g id="icon-Plus">';

        yield 'several times' => [
            "<body\n data-a=\">\">"
            . '<svg><use xlink:href="#icon-Plus"/></svg><svg><use xlink:href="#icon-Plus"></use></svg></body>',
            "<body\n data-a=\">\">" . $sprite . $plus . '</g></svg>'
            . '<svg><use xlink:href="#icon-Plus"/></svg><svg><use xlink:href="#icon-Plus"></use></svg></body>',
        ];
        yield 'once' => [
            '<body><svg><use xlink:href="#icon-Plus"/></svg><svg><use xlink:href="#other"/></svg></body>',
            '<body><svg>' . $plus . '</svg><svg><use xlink:href="#other"/></svg></body>',
        ];
        yield 'shrunk page' => [
            '<body><svg><use xlink:href=#icon-Plus /></svg><svg><use xlink:href=#icon-Plus /></svg><svg>'
            . '<use xlink:href=#icon-WindowExternal /></svg>',
            '<body>' . $sprite . $plus . '</g></svg><svg><use xlink:href=#icon-Plus /></svg>'
            . '<svg><use xlink:href=#icon-Plus /></svg><svg><path d="M2 2h2"/></svg>',
        ];
        yield 'part of a page' => [
            '<svg><use xlink:href="#icon-Plus"/></svg><svg><use xlink:href="#icon-Plus"/></svg>',
            '<svg>' . $plus . '</svg><svg>' . $plus . '</svg>',
        ];
        $tick = '<path class="Icon__path" fill="none" d="M4 10 l5 4 8-8.5"/>';
        yield 'several times with a class' => [
            '<body><svg><use xlink:href="#icon-Checkmark"/></svg><svg><use xlink:href="#icon-Checkmark"/></svg></body>',
            '<body><svg>' . $tick . '</svg><svg>' . $tick . '</svg></body>',
        ];
        yield 'none' => ['<body><p>$1 \0</p></body>', '<body><p>$1 \0</p></body>'];
    }

    /**
     * An icon that a page has several times is in the sprite, one that it has only once or with a class in its place
     *
     * @param string $html     HTML
     * @param string $expected HTML with its icons
     *
     * @return void
     *
     * @throws DOMException If an icon cannot be written as markup
     * @throws InvalidArgumentException If the response is invalid
     * @throws UnexpectedValueException If the TypoScript names an unknown option
     */
    #[DataProvider('pages')]
    public function testThePageGetsItsIcons(string $html, string $expected): void
    {
        self::assertSame($expected, $this->response($html, 'text/html; charset=utf-8'));
        self::assertSame($html, $this->response($html, 'application/json'));
    }

    /**
     * The middleware runs around the complete page, with its uncached parts
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws CoreException If the middlewares cannot be put in order
     * @throws InvalidDataException If their cache cannot be written
     */
    public function testTheMiddlewareIsRegistered(): void
    {
        $middlewares = $this->get(MiddlewareStackResolver::class)->resolve('frontend');
        $order = array_keys(iterator_to_array($middlewares));

        self::assertContains('tollwerk/tw-base/icon-sprite', $order);
    }

    /**
     * A select field offers every icon once, after its own items
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     */
    public function testASelectFieldOffersAllIcons(): void
    {
        $parameters = ['items' => [['label' => '---', 'value' => '']]];
        $this->get(IconLibrary::class)->addItems($parameters);

        self::assertSame([
            ['label' => '---', 'value' => ''],
            ['label' => 'Checkmark', 'value' => 'Checkmark.svg'],
            ['label' => 'Plus', 'value' => 'Plus.svg'],
            ['label' => 'Window External', 'value' => 'WindowExternal.svg'],
        ], $parameters['items']);
    }

    /**
     * Body of a response after the middleware, which has to have the length its header names
     *
     * @param string $body Body of the response of the page
     * @param string $type Content type
     *
     * @return string
     *
     * @throws DOMException If an icon cannot be written as markup
     * @throws InvalidArgumentException If the response is invalid
     * @throws UnexpectedValueException If the TypoScript names an unknown option
     */
    private function response(string $body, string $type): string
    {
        $handler = new readonly class ($body, $type) implements RequestHandlerInterface {
            /**
             * Constructor
             *
             * @param string $body Body
             * @param string $type Content type
             */
            public function __construct(private string $body, private string $type) {}

            /**
             * Respond
             *
             * @param ServerRequestInterface $request Request
             *
             * @return ResponseInterface
             *
             * @throws InvalidArgumentException If the content type is invalid
             * @throws RuntimeException If the body cannot be written
             */
            #[Override]
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                $length = (string) \strlen($this->body);
                $response = new Response(null, 200, ['Content-Type' => $this->type, 'Content-Length' => $length]);
                $response->getBody()->write($this->body);

                return $response;
            }
        };
        $middleware = new IconSprite(new IconLibrary(), new StreamFactory(), new PageShrinker(new StreamFactory()));

        $response = $middleware->process(new ServerRequest(), $handler);
        $content = (string) $response->getBody();
        self::assertSame((string) \strlen($content), $response->getHeaderLine('Content-Length'));

        return $content;
    }

    /**
     * Render a template
     *
     * @param string $template Template
     *
     * @return string
     *
     * @throws ContainerExceptionInterface If a service is missing
     */
    private function render(string $template): string
    {
        $context = $this->get(RenderingContextFactory::class)->create();
        $context->getViewHelperResolver()->addNamespace('base', 'Tollwerk\TwBase\ViewHelpers');
        $context->getTemplatePaths()->setTemplateSource($template);
        $html = new TemplateView($context)->render();

        return \is_string($html) ? $html : '';
    }
}
