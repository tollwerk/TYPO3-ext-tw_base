<?php

/**
 * Languages to choose from in the backend
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */

declare(strict_types=1);

namespace Tollwerk\TwBase\Localization;

use Locale;
use Override;
use ResourceBundle;
use TYPO3\CMS\Core\DataHandling\ItemsProcessorContext;
use TYPO3\CMS\Core\DataHandling\ItemsProcessorInterface;
use TYPO3\CMS\Core\Schema\Struct\SelectItem;
use TYPO3\CMS\Core\Schema\Struct\SelectItemCollection;

/**
 * Languages to choose from in the backend
 *
 * The languages of ISO 639-1 with their own and their English name, for attributes such as "lang". TYPO3 itself only
 * knows the languages it is translated to, and Latin is not among them.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */
final class LanguageItems implements ItemsProcessorInterface
{
    /**
     * Codes of the languages
     *
     * @var string
     */
    private const string CODES = 'aa ab ae af ak am an ar as av ay az ba be bg bi bm bn bo br bs ca ce ch co cr cs cu'
        . ' cv cy da de dv dz ee el en eo es et eu fa ff fi fj fo fr fy ga gd gl gn gu gv ha he hi ho hr ht hu hy hz'
        . ' ia id ie ig ii ik io is it iu ja jv ka kg ki kj kk kl km kn ko kr ks ku kv kw ky la lb lg li ln lo lt lu'
        . ' lv mg mh mi mk ml mn mr ms mt my na nb nd ne ng nl nn no nr nv ny oc oj om or os pa pi pl ps pt qu rm rn'
        . ' ro ru rw sa sc sd se sg si sk sl sm sn so sq sr ss st su sv sw ta te tg th ti tk tl tn to tr ts tt tw ty'
        . ' ug uk ur uz ve vi vo wa wo xh yi yo za zh zu';

    /**
     * Add the languages in the order of their English names
     *
     * @param SelectItemCollection  $items   Items so far
     * @param ItemsProcessorContext $context Field and record
     *
     * @return SelectItemCollection
     */
    #[Override]
    public function processItems(SelectItemCollection $items, ItemsProcessorContext $context): SelectItemCollection
    {
        $names = [];
        foreach (explode(' ', self::CODES) as $code) {
            $names[$code] = (string) Locale::getDisplayLanguage($code, 'en');
        }

        asort($names);
        foreach ($names as $code => $name) {
            $own = $this->ownName($code);
            $items->add(new SelectItem('select', ($own === null) ? $name : $own . ' (' . $name . ')', $code));
        }

        return $items;
    }

    /**
     * Name of a language in itself
     *
     * Locale::getDisplayLanguage() would fall back to the language of the server.
     *
     * @param string $code Code of the language
     *
     * @return string|null Name, or NULL if it is unknown
     */
    private function ownName(string $code): ?string
    {
        $names = ResourceBundle::create($code, 'ICUDATA-lang', false)?->get('Languages', false);
        $name = ($names instanceof ResourceBundle) ? $names->get($code, false) : null;

        return \is_string($name) ? $name : null;
    }
}
