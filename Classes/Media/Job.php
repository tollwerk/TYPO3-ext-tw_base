<?php

/**
 * A job of lean-media
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */

declare(strict_types=1);

namespace Tollwerk\TwBase\Media;

use Tollwerk\TwBase\Exception\UnexpectedValueException;

/**
 * A job of lean-media
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */
final readonly class Job
{
    /**
     * States of a job that will not change any more
     *
     * @var list<string>
     */
    public const array FINISHED = ['done', 'failed'];

    /**
     * Constructor
     *
     * @param string $id     Identifier
     * @param string $state  State: queued, running, done or failed
     * @param string $sha256 Hash of the content of the medium
     * @param string $recipe Hash of the recipe in lean-media
     * @param string $error  Error of a failed job
     */
    public function __construct(
        public string $id,
        public string $state,
        public string $sha256,
        public string $recipe,
        public string $error = '',
    ) {}

    /**
     * Job from the JSON of lean-media
     *
     * @param mixed $data Decoded JSON
     *
     * @return self
     *
     * @throws UnexpectedValueException If the data is no job
     */
    public static function fromArray(mixed $data): self
    {
        if (!\is_array($data)) {
            throw new UnexpectedValueException('lean-media answered with no job', 1797000011);
        }

        $text = static fn(string $key): string => \is_string($data[$key] ?? null) ? $data[$key] : '';
        if ($text('id') === '' || $text('state') === '') {
            throw new UnexpectedValueException('lean-media answered with an incomplete job', 1797000012);
        }

        // Both hashes become folders below the public path
        if (!MediaResult::isHash($text('sha256')) || !MediaResult::isHash($text('recipe'))) {
            throw new UnexpectedValueException('lean-media answered with a job without valid hashes', 1797000013);
        }

        return new self($text('id'), $text('state'), $text('sha256'), $text('recipe'), $text('error'));
    }

    /**
     * Whether the job will not change any more
     *
     * @return boolean
     */
    public function isFinished(): bool
    {
        return \in_array($this->state, self::FINISHED, true);
    }
}
