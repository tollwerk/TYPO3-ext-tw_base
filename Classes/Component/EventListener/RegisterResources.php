<?php

/**
 * Register the resources of each component the page renders
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */

declare(strict_types=1);

namespace Tollwerk\TwBase\Component\EventListener;

use LogicException;
use Psr\Http\Message\ServerRequestInterface;
use Tollwerk\TwBase\Component\Bundles;
use Tollwerk\TwBase\Component\ComponentLocator;
use Tollwerk\TwBase\Exception\UnexpectedValueException;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Page\AssetCollector;
use TYPO3\CMS\Core\SystemResource\Exception\SystemResourceException;
use TYPO3\CMS\Core\TypoScript\FrontendTypoScript;
use TYPO3\CMS\Fluid\Event\RenderComponentEvent;

/**
 * Register the resources of each component the page renders, once per page
 *
 * The asset collector keeps them in the page cache, so a cached page has them as well. The stylesheet of the page of
 * a site, such as "twc:a11yclub.page", comes before all others, since every component of the site builds on it, even
 * if the page renders its content first.
 *
 * A component with an ES module also gets the runtime of tw_base, which its module imports enhance() from. TYPO3
 * puts a prefix in the import map of the frontend only for packages whose modules a page loads and for their
 * dependencies, and a package does not need to name tw_base as one. A website with bundles gets those instead, see
 * Bundles.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */
final readonly class RegisterResources
{
    /**
     * Constructor
     *
     * @param ComponentLocator $locator        Locator of components
     * @param AssetCollector   $assetCollector Asset collector of the page
     * @param Bundles          $bundles        Bundles of the website
     */
    public function __construct(
        private ComponentLocator $locator,
        private AssetCollector $assetCollector,
        private Bundles $bundles,
    ) {}

    /**
     * Register the resources of the component
     *
     * @param RenderComponentEvent $event Event
     *
     * @return void
     *
     * @throws LogicException If the component has an ES module its package maps in no import
     * @throws SystemResourceException If the path of a file is invalid; whether the file exists is not checked
     * @throws UnexpectedValueException If the list of bundles is invalid
     */
    #[AsEventListener('tollwerk/tw-base/register-component-resources')]
    public function __invoke(RenderComponentEvent $event): void
    {
        if (!$this->wanted($event->getRequest())) {
            return;
        }

        $component = $this->locator->locate($event->getComponentCollection(), $event->getViewHelperName());
        if (!$component instanceof \Tollwerk\TwBase\Component\Component) {
            return;
        }

        $resources = $this->locator->resources($component);
        if (null !== $resources->critical) {
            $this->assetCollector->addInlineStyleSheet(
                $resources->identifier,
                $resources->critical,
                [],
                ['priority' => true],
            );
        }

        if (null !== $resources->styleSheet) {
            $this->assetCollector->addStyleSheet(
                $resources->identifier,
                $resources->styleSheet,
                [],
                $component->isPage() ? ['priority' => true] : [],
            );
        }

        if (null === $resources->module) {
            return;
        }

        $this->bundles->loadModule($resources->module, $event->getRequest());
    }

    /**
     * Whether a page gets the resources of its components, as config.tx_twbase.resources of its TypoScript says
     *
     * @param ServerRequestInterface|null $request Request
     *
     * @return boolean
     */
    private function wanted(?ServerRequestInterface $request): bool
    {
        $typoScript = $request?->getAttribute('frontend.typoscript');
        $options = $typoScript instanceof FrontendTypoScript ? $typoScript->getConfigArray()['tx_twbase.'] ?? [] : [];

        return !\is_array($options) || '0' !== ($options['resources'] ?? '');
    }
}
