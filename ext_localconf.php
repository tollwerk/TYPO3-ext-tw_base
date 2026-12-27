<?php

/**
 * Configuration of tw_base at the start of TYPO3
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */

declare(strict_types=1);

use Tollwerk\TwBase\Media\Hook\OpenChangedPages;
use Tollwerk\TwBase\Media\Message\ProcessMedium;

if (!defined('TYPO3')) {
    die();
}

$configuration = $GLOBALS['TYPO3_CONF_VARS'] ?? null;
if (is_array($configuration)) {
    $mail = is_array($configuration['MAIL'] ?? null) ? $configuration['MAIL'] : [];
    $system = is_array($configuration['SYS'] ?? null) ? $configuration['SYS'] : [];
    // A list of file extensions with those the media need, each once
    $extended = static fn(string $list, string ...$extensions): string => implode(',', array_unique(array_filter(
        [...explode(',', is_string($system[$list] ?? null) ? $system[$list] : ''), ...$extensions],
        static fn(string $extension): bool => $extension !== '',
    )));

    $GLOBALS['TYPO3_CONF_VARS'] = array_replace_recursive($configuration, [
        // The steps of lean-media run in a worker, "typo3 messenger:consume doctrine", never in the request of a page
        'SYS' => [
            'messenger' => ['routing' => [ProcessMedium::class => 'doctrine']],
            // The fields of video, audio and their tracks take these files, which TYPO3 does not know by default;
            // playlists and M4A get the types of the former website, as the element names them in its sources
            'mediafile_ext' => $extended('mediafile_ext', 'm3u8', 'oga', 'ogv'),
            'textfile_ext' => $extended('textfile_ext', 'vtt'),
            'FileInfo' => ['fileExtensionToMimeType' => ['m3u8' => 'application/x-mpegurl', 'm4a' => 'audio/mp4']],
        ],
        // The crawler of the media checks the pages again that show a changed record
        'SC_OPTIONS' => ['t3lib/class.t3lib_tcemain.php' => ['clearCachePostProc' => [
            'tw_base' => OpenChangedPages::class . '->open',
        ]]],
        // The layout "TwBase" for mails, see Tollwerk\TwBase\Mail\Mailer. The key is a number, as TYPO3 sorts the
        // paths by their numbers and appends those of a site with the next one; the core has 0 and 10
        'MAIL' => is_array($mail['layoutRootPaths'] ?? null)
            ? ['layoutRootPaths' => [20 => 'EXT:tw_base/Resources/Private/Layouts/Email/']]
            : [],
    ]);
}
