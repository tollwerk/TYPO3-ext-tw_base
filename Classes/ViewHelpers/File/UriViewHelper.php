<?php

/**
 * Returns the absolute address of the original of a file
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */

declare(strict_types=1);

namespace Tollwerk\TwBase\ViewHelpers\File;

use Tollwerk\TwBase\ViewHelpers\FileArguments;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Resource\File;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;

/**
 * Returns the absolute address of the original of a file
 *
 * The address names the file itself, not a processed copy, such as for the id of an image in structured data or the
 * subject of RDFa: {base:file.uri(file: image)}. With absolute: 0, the address starts with "/", such as for the
 * sources of a video.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */
final class UriViewHelper extends AbstractViewHelper
{
    use FileArguments;

    /**
     * Register the arguments
     *
     * @return void
     */
    public function initializeArguments(): void
    {
        $this->registerFileArgument('file', 'File');
        $this->registerArgument('absolute', 'bool', 'Whether the address names its host', false, true);
    }

    /**
     * Return the address
     *
     * @return string Address, or an empty string if the file has no public address
     */
    public function render(): string
    {
        $file = $this->original($this->arguments['file'] ?? null);
        $url = $file instanceof File ? (string) $file->getPublicUrl() : '';
        if (($url === '') || (preg_match('%^[a-z][a-z0-9+.-]*://%i', $url) === 1)) {
            return $url;
        }

        $params = $this->request()?->getAttribute('normalizedParams');
        if (!$params instanceof NormalizedParams) {
            return $url;
        }

        $absolute = $this->boolArgument('absolute');
        if (str_starts_with($url, '/')) {
            return ($absolute ? $params->getRequestHost() : '') . $url;
        }

        return ($absolute ? $params->getSiteUrl() : $params->getSitePath()) . $url;
    }
}
