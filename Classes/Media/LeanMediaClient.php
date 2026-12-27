<?php

/**
 * Client of lean-media over HTTP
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

use JsonException;
use Override;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Message\ResponseInterface;
use Tollwerk\TwBase\Exception\RuntimeException;
use Tollwerk\TwBase\Exception\UnexpectedValueException;
use TYPO3\CMS\Core\Http\RequestFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Client of lean-media over HTTP
 *
 * The requests go through the HTTP client of TYPO3, so the handlers of the instance apply to them, such as a list of
 * the hosts a website may reach. An answer with a status of 4xx is a refusal that will not change; any other failure
 * may pass.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */
final readonly class LeanMediaClient implements LeanMedia
{
    /**
     * Seconds to wait for an answer that is no file
     *
     * @var integer
     */
    private const int TIMEOUT = 30;

    /**
     * Seconds to wait for a connection
     *
     * @var integer
     */
    private const int CONNECT_TIMEOUT = 10;

    /**
     * Seconds a file may arrive without a byte before the transfer stops
     *
     * @var integer
     */
    private const int IDLE_TIMEOUT = 60;

    /**
     * Constructor
     *
     * @param RequestFactory     $requests      Sends requests
     * @param MediaConfiguration $configuration Settings
     */
    public function __construct(private RequestFactory $requests, private MediaConfiguration $configuration) {}

    /**
     * Queue a job for a file
     *
     * @param string               $path   Absolute path of the file, as lean-media sees it
     * @param array<string, mixed> $recipe Recipe, see MediaRequest::recipe()
     *
     * @return Job
     *
     * @throws RuntimeException If lean-media does not answer
     * @throws UnexpectedValueException If lean-media refuses the job or answers with no job
     */
    #[Override]
    public function submit(string $path, array $recipe): Job
    {
        return Job::fromArray($this->json('POST', '/jobs', ['json' => ['path' => $path, 'recipe' => $recipe]], 202));
    }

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
    #[Override]
    public function job(string $id): Job
    {
        return Job::fromArray($this->json('GET', '/jobs/' . rawurlencode($id)));
    }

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
    #[Override]
    public function result(string $sha256, string $recipe): array
    {
        $document = $this->json('GET', '/media/' . rawurlencode($sha256));
        $results = \is_array($document) ? ($document['results'] ?? null) : null;
        foreach (\is_array($results) ? $results : [] as $result) {
            if (\is_array($result) && (($result['recipe'] ?? null) === $recipe)) {
                return [
                    ...array_filter($result, \is_string(...), ARRAY_FILTER_USE_KEY),
                    ...self::measurements(\is_array($document) ? ($document['analysis'] ?? null) : null),
                ];
            }
        }

        throw new UnexpectedValueException('lean-media has no result ' . $recipe . ' for ' . $sha256, 1797000021);
    }

    /**
     * Write a produced file into a local file
     *
     * The file arrives under a name of its own beside the target, so two workers never write into the same file, and
     * gets its name when it is complete. A transfer has no time limit, a video can be large, but stops after a minute
     * without data.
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
    #[Override]
    public function download(string $sha256, string $recipe, string $file, string $target, int $bytes): void
    {
        $path = '/media/' . rawurlencode($sha256) . '/files/' . rawurlencode($recipe) . '/' . rawurlencode($file);
        $partial = tempnam(\dirname($target), basename($target) . '.');
        if ($partial === false) {
            throw new RuntimeException('The file ' . $target . ' cannot be written', 1797000023);
        }

        try {
            $response = $this->send('GET', $path, [
                'sink' => $partial,
                'timeout' => 0,
                'read_timeout' => self::IDLE_TIMEOUT,
                'curl' => [CURLOPT_LOW_SPEED_LIMIT => 1, CURLOPT_LOW_SPEED_TIME => self::IDLE_TIMEOUT],
            ]);
            if ($response->getStatusCode() !== 200) {
                $this->refuse('GET', $path, $response->getStatusCode(), '');
            }

            clearstatcache(true, $partial);
            if (($bytes >= 0) && (filesize($partial) !== $bytes)) {
                throw new RuntimeException('The file ' . $file . ' arrived incomplete', 1797000029);
            }

            if (!rename($partial, $target)) {
                throw new RuntimeException('The file ' . $target . ' cannot be written', 1797000030);
            }
        } finally {
            if (is_file($partial)) {
                unlink($partial);
            }
        }

        GeneralUtility::fixPermissions($target);
    }

    /**
     * Tell lean-media that the website keeps the files of a result, so that it removes them
     *
     * A result that is gone already, such as one another row released, is fine.
     *
     * @param string $sha256 Hash of the medium
     * @param string $recipe Hash of the recipe in lean-media
     *
     * @return void
     *
     * @throws RuntimeException If lean-media does not answer
     * @throws UnexpectedValueException If lean-media refuses the request
     */
    #[Override]
    public function release(string $sha256, string $recipe): void
    {
        $path = '/media/' . rawurlencode($sha256) . '/results/' . rawurlencode($recipe);
        $response = $this->send('DELETE', $path, []);
        if (\in_array($response->getStatusCode(), [204, 404], true)) {
            return;
        }

        $this->refuse('DELETE', $path, $response->getStatusCode(), (string) $response->getBody());
    }

    /**
     * Tools that fail their self-test
     *
     * @return string Their names, or an empty string if every tool passes
     *
     * @throws RuntimeException If lean-media does not answer
     * @throws UnexpectedValueException If lean-media answers with no state of health
     */
    #[Override]
    public function failingTools(): string
    {
        $health = $this->json('GET', '/health', [], null);
        if (!\is_array($health)) {
            throw new UnexpectedValueException('lean-media answered with no state of health', 1797000024);
        }

        $failing = array_filter((array) ($health['failing'] ?? []), \is_string(...));

        return (($health['ok'] ?? false) === true) ? '' : (($failing === []) ? 'unknown' : implode(', ', $failing));
    }

    /**
     * Size and duration of the medium, which go with the result for the still image and the player of a video
     *
     * @param mixed $analysis Analysis of the info document
     *
     * @return array<string, mixed>
     */
    private static function measurements(mixed $analysis): array
    {
        $analysis = \is_array($analysis) ? $analysis : [];

        return array_filter([
            'size' => array_intersect_key($analysis, ['width' => 0, 'height' => 0]),
            'duration' => $analysis['duration'] ?? null,
        ], static fn(mixed $measurement): bool => !\in_array($measurement, [[], null], true));
    }

    /**
     * Send a request and decode the JSON of the answer
     *
     * @param string               $method  Method
     * @param string               $path    Path below the address of lean-media
     * @param array<string, mixed> $options Options of the HTTP client
     * @param integer|null         $status  Expected status, or NULL for any
     *
     * @return mixed Decoded JSON
     *
     * @throws RuntimeException If lean-media does not answer, fails or answers with no JSON
     * @throws UnexpectedValueException If lean-media refuses the request
     */
    private function json(string $method, string $path, array $options = [], ?int $status = 200): mixed
    {
        $response = $this->send($method, $path, $options);
        $body = (string) $response->getBody();
        if (($status !== null) && ($response->getStatusCode() !== $status)) {
            $this->refuse($method, $path, $response->getStatusCode(), $body);
        }

        try {
            return json_decode($body, true, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException('lean-media answered with no JSON', 1797000026, $exception);
        }
    }

    /**
     * Throw the exception for an unexpected status
     *
     * @param string  $method Method
     * @param string  $path   Path below the address of lean-media
     * @param integer $status Status
     * @param string  $body   Body of the answer
     *
     * @return never
     *
     * @throws RuntimeException If lean-media fails
     * @throws UnexpectedValueException If lean-media refuses the request
     */
    private function refuse(string $method, string $path, int $status, string $body): never
    {
        $message = \sprintf('lean-media answered %s %s with %d: %s', $method, $path, $status, substr($body, 0, 500));
        if (($status >= 400) && ($status < 500)) {
            throw new UnexpectedValueException($message, 1797000025);
        }

        throw new RuntimeException($message, 1797000022);
    }

    /**
     * Send a request
     *
     * @param string               $method  Method
     * @param string               $path    Path below the address of lean-media
     * @param array<string, mixed> $options Options of the HTTP client
     *
     * @return ResponseInterface
     *
     * @throws RuntimeException If the connection is off or lean-media does not answer
     */
    private function send(string $method, string $path, array $options): ResponseInterface
    {
        if (!$this->configuration->isEnabled()) {
            throw new RuntimeException('lean-media has no address', 1797000027);
        }

        $defaults = ['http_errors' => false, 'timeout' => self::TIMEOUT, 'connect_timeout' => self::CONNECT_TIMEOUT];
        try {
            return $this->requests->request($this->configuration->url . $path, $method, [...$defaults, ...$options]);
        } catch (ClientExceptionInterface $exception) {
            $message = 'lean-media does not answer: ' . $exception->getMessage();

            throw new RuntimeException($message, 1797000028, $exception);
        }
    }
}
