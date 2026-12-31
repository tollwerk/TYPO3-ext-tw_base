<?php

/**
 * SVG icons of the website
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */

declare(strict_types=1);

namespace Tollwerk\TwBase\Icon;

use DOMAttr;
use DOMDocument;
use DOMElement;
use DOMException;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * SVG icons of the website, from the folders in $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['tw_base']['iconFolders']
 *
 * The folders have numbers like the paths of templates: an icon in the folder with the higher number replaces one with
 * the same name.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */
#[Autoconfigure(public: true)]
final class IconLibrary
{
    /**
     * Paths of the icons by name, once the folders are read
     *
     * @var array<string, string>|null
     */
    private ?array $files = null;

    /**
     * One icon
     *
     * @param string $name Name, such as "Plus", also in lower case or as the file name "Plus.svg"
     *
     * @return Icon|null Icon, or NULL if there is none with this name
     *
     * @throws DOMException If the icon cannot be written as markup
     */
    public function icon(string $name): ?Icon
    {
        $name = ucfirst(pathinfo($name, PATHINFO_FILENAME));
        $file = $this->files()[$name] ?? null;
        $document = new DOMDocument();
        if ((null === $file) || !$document->load($file) || !$document->documentElement instanceof DOMElement) {
            return null;
        }

        $attributes = [];
        /**
         * Attribute of the element "svg"
         *
         * @var DOMAttr $attribute
         */
        foreach ($document->documentElement->attributes as $attribute) {
            $attributes[$attribute->name] = $attribute->value;
        }

        $viewBox = preg_split('/[\s,]+/', trim($attributes['viewBox'] ?? ''));
        if (\is_array($viewBox) && (4 === \count($viewBox))) {
            $attributes['width'] = $viewBox[2];
            $attributes['height'] = $viewBox[3];
        }

        $content = '';
        foreach ($document->documentElement->childNodes as $child) {
            $content .= $document->saveXML($child);
        }

        return new Icon($name, $attributes, $content);
    }

    /**
     * Offer all icons in a select field of the backend, as its "itemsProcFunc"
     *
     * The values are the names of the files.
     *
     * @param array{items: array<integer, mixed>} $parameters Parameters of the field
     *
     * @return void
     */
    public function addItems(array &$parameters): void
    {
        foreach ($this->files() as $name => $file) {
            $parameters['items'][] = [
                'label' => trim((string) preg_replace('/[A-Z]/', ' $0', $name)),
                'value' => basename($file),
            ];
        }
    }

    /**
     * Files of all icons
     *
     * @return array<string, string> Paths by name, in alphabetical order
     */
    private function files(): array
    {
        if (null !== $this->files) {
            return $this->files;
        }

        $configuration = $GLOBALS['TYPO3_CONF_VARS'] ?? null;
        $extensions = \is_array($configuration) ? $configuration['EXTCONF'] ?? null : null;
        $settings = \is_array($extensions) ? $extensions['tw_base'] ?? null : null;
        $folders = \is_array($settings) ? $settings['iconFolders'] ?? null : null;
        $folders = \is_array($folders) ? array_filter($folders, is_string(...)) : [];
        ksort($folders);

        $files = [];
        foreach ($folders as $folder) {
            $paths = glob(GeneralUtility::getFileAbsFileName($folder) . '/*.svg');
            foreach (\is_array($paths) ? $paths : [] as $file) {
                $files[pathinfo($file, PATHINFO_FILENAME)] = $file;
            }
        }

        ksort($files);
        $this->files = $files;

        return $files;
    }
}
