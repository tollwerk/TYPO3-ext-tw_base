<?php

/**
 * Load the bundles of a website in place of its single stylesheets and modules
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */

declare(strict_types=1);

namespace Tollwerk\TwBase\Component;

use Psr\Http\Message\ServerRequestInterface;
use Tollwerk\TwBase\Exception\UnexpectedValueException;
use TYPO3\CMS\Core\Page\AssetCollector;
use TYPO3\CMS\Core\SystemResource\Exception\SystemResourceException;
use TYPO3\CMS\Core\SystemResource\Publishing\SystemResourcePublisherInterface;
use TYPO3\CMS\Core\SystemResource\Publishing\UriGenerationOptions;
use TYPO3\CMS\Core\SystemResource\SystemResourceFactory;
use TYPO3\CMS\Core\TypoScript\FrontendTypoScript;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Load the bundles of a website in place of its single stylesheets and modules
 *
 * The TypoScript names the list with config.tx_twbase.bundles; the build of the website wrote it, see BundleManifest.
 * Without it, or without the file, as in a local environment without a build, every file loads on its own.
 *
 * The bundles stand in the asset collector like other files, so the page cache keeps them. Modules go there as scripts
 * with the type "module": for its own modules, the collector knows neither a rank nor a place in the head. The address
 * of a bundle has no version, as the bundles import each other without one, and another address would run the same
 * module twice.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */
final class Bundles
{
    /**
     * Module of the runtime that components import enhance() from
     *
     * @var string
     */
    public const string RUNTIME = '@tollwerk/tw-base/JavaScript/enhance.js';

    /**
     * Prefix of the identifiers in the asset collector
     *
     * @var string
     */
    private const string PREFIX = 'tw-base:bundle:';

    /**
     * Lists read so far, by their path
     *
     * @var array<string, BundleManifest|null>
     */
    private array $manifests = [];

    /**
     * Constructor
     *
     * @param AssetCollector                   $assetCollector Asset collector of the page
     * @param SystemResourceFactory            $resources      Files of the packages
     * @param SystemResourcePublisherInterface $publisher      Addresses of the files
     */
    public function __construct(
        private readonly AssetCollector $assetCollector,
        private readonly SystemResourceFactory $resources,
        private readonly SystemResourcePublisherInterface $publisher,
    ) {}

    /**
     * Load a module once per page: its bundle, or the module itself with the runtime, which it may import
     *
     * @param string                      $module  Specifier, such as "@tollwerk/tw-base/JavaScript/enhance.js"
     * @param ServerRequestInterface|null $request Request of the page
     *
     * @return void
     *
     * @throws SystemResourceException If the path of a file is invalid; whether the file exists is not checked
     * @throws UnexpectedValueException If the list of bundles is invalid
     */
    public function loadModule(string $module, ?ServerRequestInterface $request): void
    {
        $manifest = $this->manifest($request);
        $name = $manifest?->bundle($module);
        if (!$manifest instanceof BundleManifest || null === $name) {
            $this->assetCollector->addJavaScriptModule(self::RUNTIME);
            $this->assetCollector->addJavaScriptModule($module);

            return;
        }

        $attributes = ['type' => 'module', 'async' => 'async'];
        $file = $manifest->file($name);
        if (null !== $file) {
            $this->assetCollector->addJavaScript(
                self::PREFIX . $name,
                'URI:' . $this->address($file, $request),
                $attributes + ['fetchpriority' => $manifest->fetchPriority($name)],
                ['priority' => true],
            );

            return;
        }

        $addresses = [];
        foreach ($manifest->imports($name) as $import) {
            $addresses[$import] = $this->address($import, $request);
        }

        $this->assetCollector->addInlineJavaScript(
            self::PREFIX . $name,
            strtr($manifest->code($name), $addresses),
            $attributes,
            ['priority' => true],
        );
    }

    /**
     * Put the stylesheets of the bundles into the place of those the page has: the one for the whole website first,
     * then those for some components alone
     *
     * A stylesheet with attributes, such as "media", stays, as the bundle would lose them.
     *
     * @param ServerRequestInterface|null $request Request of the page
     *
     * @return void
     *
     * @throws SystemResourceException If the path of a file is invalid; whether the file exists is not checked
     * @throws UnexpectedValueException If the list of bundles is invalid
     */
    public function replaceStyleSheets(?ServerRequestInterface $request): void
    {
        $present = [];
        foreach ($this->assetCollector->getStyleSheets() as $identifier => $styleSheet) {
            if (!\is_array($styleSheet) || [] !== ($styleSheet['attributes'] ?? [])) {
                continue;
            }

            $present[(string) $identifier] = $styleSheet['source'] ?? null;
        }

        foreach ($this->manifest($request)->styleSheets ?? [] as $file => $sources) {
            $replaced = array_keys(array_filter(
                $present,
                static fn(mixed $source): bool => \in_array($source, $sources, true),
            ));
            if ([] === $replaced) {
                // A page without these components needs none of their styles
                continue;
            }

            foreach ($replaced as $identifier) {
                $this->assetCollector->removeStyleSheet((string) $identifier);
            }

            $this->assetCollector->addStyleSheet(
                self::PREFIX . 'styles:' . $file,
                'URI:' . $this->address($file, $request),
                [],
                ['priority' => true],
            );
        }
    }

    /**
     * Address of a file, or of its copy whose name has a checksum
     *
     * @param string                      $source  Path with "EXT:"
     * @param ServerRequestInterface|null $request Request of the page
     *
     * @return string
     *
     * @throws SystemResourceException If the path of a file is invalid; whether the file exists is not checked
     * @throws UnexpectedValueException If the list of bundles is invalid
     */
    public function uri(string $source, ?ServerRequestInterface $request): string
    {
        $copy = $this->manifest($request)?->copy($source);

        return $this->address($copy ?? $source, $request, null === $copy);
    }

    /**
     * Address of a file
     *
     * @param string                      $file    Path with "EXT:"
     * @param ServerRequestInterface|null $request Request of the page
     * @param boolean                     $version Whether the address has the version of the file
     *
     * @return string
     *
     * @throws SystemResourceException If the path of a file is invalid; whether the file exists is not checked
     */
    private function address(string $file, ?ServerRequestInterface $request, bool $version = false): string
    {
        return (string) $this->publisher->generateUri(
            $this->resources->createPublicResource($file),
            $request,
            new UriGenerationOptions(cacheBusting: $version),
        );
    }

    /**
     * List of the bundles of a page
     *
     * @param ServerRequestInterface|null $request Request of the page
     *
     * @return BundleManifest|null Null if the website has none
     *
     * @throws UnexpectedValueException If the list is invalid
     */
    private function manifest(?ServerRequestInterface $request): ?BundleManifest
    {
        $typoScript = $request?->getAttribute('frontend.typoscript');
        $options = $typoScript instanceof FrontendTypoScript ? $typoScript->getConfigArray()['tx_twbase.'] ?? [] : [];
        $path = \is_array($options) ? $options['bundles'] ?? '' : '';
        if (!\is_string($path) || '' === $path) {
            return null;
        }

        if (!\array_key_exists($path, $this->manifests)) {
            $file = GeneralUtility::getFileAbsFileName($path);
            $this->manifests[$path] = '' !== $file && is_file($file) ? BundleManifest::fromFile($file) : null;
        }

        return $this->manifests[$path];
    }
}
