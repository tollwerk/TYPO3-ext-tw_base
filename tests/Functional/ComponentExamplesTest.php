<?php

/**
 * Each example of a component of tw_base renders with a sound structure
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
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Container\ContainerExceptionInterface;
use Tollwerk\TwKaleidoskop\Example\ExampleRenderer;
use Tollwerk\TwKaleidoskop\Example\Examples;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use UnexpectedValueException;

/**
 * Each example of a component of tw_base renders with a sound structure
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */
final class ComponentExamplesTest extends FunctionalTestCase
{
    /**
     * Extensions under test
     *
     * @var array<non-empty-string>
     */
    #[Override]
    protected array $testExtensionsToLoad = ['tollwerk/tw-base', 'tollwerk/tw-kaleidoskop'];

    /**
     * Extensions of the core that tw_base needs
     *
     * @var array<non-empty-string>
     */
    #[Override]
    protected array $coreExtensionsToLoad = ['filemetadata'];

    /**
     * Set up the files that examples name
     *
     * @return void
     */
    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/Files.csv');
    }

    /**
     * Every example of every mail component
     *
     * @return iterable<string, array{string, string}>
     *
     * @throws UnexpectedValueException If a file with examples is invalid
     */
    public static function mailExamples(): iterable
    {
        return self::examples(true);
    }

    /**
     * Every example of every other component
     *
     * @return iterable<string, array{string, string}>
     *
     * @throws UnexpectedValueException If a file with examples is invalid
     */
    public static function pageExamples(): iterable
    {
        return self::examples(false);
    }

    /**
     * Each mail example is a document with a language, a title, one heading and one footer at the end; links have
     * text, ids are unique
     *
     * @param string $component Component
     * @param string $example   Example
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws UnexpectedValueException If an example or mail is missing
     */
    #[Test]
    #[DataProvider('mailExamples')]
    public function exampleRenders(string $component, string $example): void
    {
        $html = $this->get(ExampleRenderer::class)->render($component, $example);
        $document = HTMLDocument::createFromString($html, LIBXML_NOERROR);

        self::assertNotSame('', $document->documentElement?->getAttribute('lang') ?? '');
        self::assertNotSame('', trim($document->title));
        self::assertCount(1, $document->querySelectorAll('h1'));
        self::assertCount(0, $document->querySelectorAll('table'));
        // A footer replaces the one of the frame, after the content
        self::assertCount(1, $document->querySelectorAll('.MailFooter'));
        self::assertNull($document->querySelector('.MailFooter ~ :not(.MailFooter)'));
        foreach ($document->querySelectorAll('a') as $link) {
            self::assertInstanceOf(Element::class, $link);
            self::assertNotSame('', trim($link->textContent ?? ''));
            self::assertNotSame('', $link->getAttribute('href') ?? '');
        }

        $ids = array_map(
            static fn(Element $element): string => (string) $element->getAttribute('id'),
            iterator_to_array($document->querySelectorAll('[id]')),
        );
        self::assertSame(array_unique($ids), $ids);
    }

    /**
     * Each other example renders something; links have text, ids are unique
     *
     * @param string $component Component
     * @param string $example   Example
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws UnexpectedValueException If an example is missing
     */
    #[Test]
    #[DataProvider('pageExamples')]
    public function pageExampleRenders(string $component, string $example): void
    {
        $html = $this->get(ExampleRenderer::class)->render($component, $example);
        $document = HTMLDocument::createFromString('<!doctype html>' . $html, LIBXML_NOERROR);

        self::assertNotSame('', trim((string) $document->body?->textContent));
        foreach ($document->querySelectorAll('a') as $link) {
            self::assertInstanceOf(Element::class, $link);
            self::assertNotSame('', trim($link->textContent ?? ''));
            self::assertNotSame('', $link->getAttribute('href') ?? '');
        }

        $ids = array_map(
            static fn(Element $element): string => (string) $element->getAttribute('id'),
            iterator_to_array($document->querySelectorAll('[id]')),
        );
        self::assertSame(array_unique($ids), $ids);
    }

    /**
     * Every example of the components for mails, or of the others
     *
     * @param boolean $mail Whether to return the examples of the components for mails
     *
     * @return iterable<string, array{string, string}>
     *
     * @throws UnexpectedValueException If a file with examples is invalid
     */
    private static function examples(bool $mail): iterable
    {
        $folder = \dirname(__DIR__, 2) . '/Resources/Private/Components';
        foreach (Examples::find($folder) as $component => $file) {
            if (str_starts_with($component, 'twc:mail.') !== $mail) {
                continue;
            }

            foreach (array_keys(Examples::fromFile($file)->examples) as $example) {
                yield $component . '#' . $example => [$component, $example];
            }
        }
    }
}
