<?php

/**
 * ViewHelper for markup that only a script puts into the page
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */

declare(strict_types=1);

namespace Tollwerk\TwBase\ViewHelpers\Script;

use Override;
use Tollwerk\TwBase\Component\Bundles;
use Tollwerk\TwBase\Exception\UnexpectedValueException;
use Tollwerk\TwBase\ViewHelpers\TypedArguments;
use TYPO3\CMS\Core\Routing\PageArguments;
use TYPO3\CMS\Core\SystemResource\Exception\SystemResourceException;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractTagBasedViewHelper;

/**
 * ViewHelper for markup that makes no sense without JavaScript, such as the controls of a carousel
 *
 * The markup is in a data block, which neither browsers without JavaScript nor text browsers show. The shared runtime
 * of the components replaces the block with it.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */
final class WriteViewHelper extends AbstractTagBasedViewHelper
{
    use TypedArguments;

    /**
     * Name of the tag
     *
     * @var string
     */
    #[Override]
    protected $tagName = 'script';

    /**
     * The content is markup; templates escape plain text
     *
     * @var boolean
     */
    #[Override]
    protected $escapeOutput = false;

    /**
     * Constructor
     *
     * @param Bundles $bundles Bundles of the website
     */
    public function __construct(private readonly Bundles $bundles)
    {
        parent::__construct();
    }

    /**
     * Register the arguments
     *
     * @return void
     */
    public function initializeArguments(): void
    {
        parent::initializeArguments();
        $this->registerArgument(
            'condition',
            'string',
            'Property the browser must have, such as "navigator.share"',
            false,
            '',
        );
        $this->registerArgument('excludeTypes', 'string', 'Page types without the markup, comma-separated', false, '');
    }

    /**
     * Render the data block
     *
     * @return string
     *
     * @throws SystemResourceException If the path of a file is invalid; whether the file exists is not checked
     * @throws UnexpectedValueException If the list of bundles is invalid
     */
    public function render(): string
    {
        $page = $this->request()?->getAttribute('routing');
        $type = $page instanceof PageArguments ? (int) $page->getPageType() : 0;
        $excluded = GeneralUtility::intExplode(',', $this->stringArgument('excludeTypes') ?? '', true);
        if (\in_array($type, $excluded, true)) {
            return '';
        }

        $markup = trim($this->renderedChildren());
        if ('' === $markup) {
            return '';
        }

        $this->bundles->loadModule(Bundles::RUNTIME, $this->request());
        $this->tag->addAttribute('type', 'text/html');
        $this->tag->addAttribute('data-write', trim($this->stringArgument('condition') ?? ''));
        $this->tag->setContent($markup);

        return $this->tag->render();
    }
}
