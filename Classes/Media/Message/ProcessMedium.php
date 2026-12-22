<?php

/**
 * Message to bring a row of results forward
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */

declare(strict_types=1);

namespace Tollwerk\TwBase\Media\Message;

/**
 * Message to bring a row of results forward
 *
 * It travels through the transport "doctrine", so a worker handles it outside the request of a page; see
 * Tollwerk\TwBase\Media\MessageHandler\ProcessMediumHandler.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */
final readonly class ProcessMedium
{
    /**
     * Constructor
     *
     * @param integer $uid Identifier of the row in tx_twbase_media
     */
    public function __construct(public int $uid) {}
}
