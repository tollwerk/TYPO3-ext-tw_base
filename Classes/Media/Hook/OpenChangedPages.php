<?php

/**
 * Lets the crawler check the pages an editor has changed
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */

declare(strict_types=1);

namespace Tollwerk\TwBase\Media\Hook;

use Doctrine\DBAL\Exception as DatabaseException;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Tollwerk\TwBase\Media\MediaConfiguration;
use Tollwerk\TwBase\Media\Page\PageRegister;

/**
 * Lets the crawler check the pages an editor has changed
 *
 * TYPO3 empties the cache of these pages by the tags of a changed record; the same tags open them in the register.
 * Emptying a whole cache carries no tags and leaves every page as it is.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */
#[Autoconfigure(public: true)]
final readonly class OpenChangedPages
{
    /**
     * Constructor
     *
     * @param MediaConfiguration $configuration Settings
     * @param PageRegister       $register      Pages
     */
    public function __construct(private MediaConfiguration $configuration, private PageRegister $register) {}

    /**
     * Open the pages with the tags of a changed record
     *
     * TYPO3 calls it for a record, with the tags as keys, and for a command, with the tags as values.
     *
     * @param array<string, mixed> $parameters Parameters of the hook "clearCachePostProc"
     *
     * @return void
     *
     * @throws DatabaseException If the database fails
     */
    public function open(array $parameters): void
    {
        $tags = $parameters['tags'] ?? null;
        if (!\is_array($tags) || ($tags === []) || !$this->configuration->isEnabled()) {
            return;
        }

        $names = isset($parameters['table']) ? array_keys($tags) : $tags;
        $this->register->open([
            ...array_values(array_filter($names, \is_string(...))),
            PageRegister::SITEMAP,
        ]);
    }
}
