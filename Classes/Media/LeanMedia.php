<?php

/**
 * The service lean-media, as tw_base uses it
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://github.com/tollwerk/TYPO3-ext-tw_base
 */

declare(strict_types=1);

namespace Tollwerk\TwBase\Media;

use Tollwerk\TwBase\Exception\RuntimeException;
use Tollwerk\TwBase\Exception\UnexpectedValueException;

/**
 * The service lean-media, as tw_base uses it
 *
 * See the specification of lean-media for the endpoints.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://github.com/tollwerk/TYPO3-ext-tw_base
 */
interface LeanMedia
{
    /**
     * Code of the exception if lean-media turns the website away for now: a wrong token, no access or too much waiting
     *
     * The cause lies in the settings, the network or the queue and says nothing about a file.
     *
     * @var integer
     */
    public const int TURNED_AWAY = 1797000031;

    /**
     * Queue a job for a file
     *
     * @param string               $path   Absolute path of the file; without a token, lean-media reads it there
     * @param array<string, mixed> $recipe Recipe, see MediaRequest::recipe()
     *
     * @return Job
     *
     * @throws RuntimeException If lean-media does not answer
     * @throws UnexpectedValueException If lean-media refuses the job or answers with no job
     */
    public function submit(string $path, array $recipe): Job;

    /**
     * State of a job
     *
     * @param string $id Identifier
     *
     * @return Job
     *
     * @throws RuntimeException If lean-media does not answer
     * @throws UnexpectedValueException If lean-media knows no such job or answers with no job
     */
    public function job(string $id): Job;

    /**
     * Result of a recipe for a medium, as in the info document
     *
     * @param string $sha256 Hash of the medium
     * @param string $recipe Hash of the recipe in lean-media
     *
     * @return array<string, mixed>
     *
     * @throws RuntimeException If lean-media does not answer
     * @throws UnexpectedValueException If lean-media has no such result
     */
    public function result(string $sha256, string $recipe): array;

    /**
     * Write a produced file into a local file
     *
     * @param string  $sha256 Hash of the medium
     * @param string  $recipe Hash of the recipe in lean-media
     * @param string  $file   Name of the produced file
     * @param string  $target Absolute path of the local file
     * @param integer $bytes  Size lean-media gave for the file, -1 if it gave none
     *
     * @return void
     *
     * @throws RuntimeException If lean-media does not answer, the file arrives incomplete or cannot be written
     * @throws UnexpectedValueException If lean-media has no such file
     */
    public function download(string $sha256, string $recipe, string $file, string $target, int $bytes): void;

    /**
     * Tell lean-media that the website keeps the files of a result, so that it removes them
     *
     * @param string $sha256 Hash of the medium
     * @param string $recipe Hash of the recipe in lean-media
     *
     * @return void
     *
     * @throws RuntimeException If lean-media does not answer
     * @throws UnexpectedValueException If lean-media refuses the request
     */
    public function release(string $sha256, string $recipe): void;

    /**
     * Tools that fail their self-test
     *
     * @return string Their names, or an empty string if every tool passes
     *
     * @throws RuntimeException If lean-media does not answer
     * @throws UnexpectedValueException If lean-media answers with no state of health
     */
    public function failingTools(): string;
}
