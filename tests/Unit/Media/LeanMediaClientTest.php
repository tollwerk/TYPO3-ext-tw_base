<?php

/**
 * The client speaks the HTTP interface of lean-media
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */

declare(strict_types=1);

namespace Tollwerk\TwBase\Tests\Unit\Media;

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use InvalidArgumentException;
use Override;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\RequestInterface;
use Random\RandomException;
use Tollwerk\TwBase\Exception\RuntimeException;
use Tollwerk\TwBase\Exception\UnexpectedValueException;
use Tollwerk\TwBase\Media\LeanMediaClient;
use Tollwerk\TwBase\Media\MediaConfiguration;
use Tollwerk\TwBase\Media\MediaRequest;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Http\Client\GuzzleClientFactory;
use TYPO3\CMS\Core\Http\RequestFactory;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * The client speaks the HTTP interface of lean-media
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */
final class LeanMediaClientTest extends UnitTestCase
{
    /**
     * Hashes of a job as JSON
     *
     * @var string
     */
    private const string HASHES = '"sha256":"aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa",'
        . '"recipe":"bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb"';

    /**
     * Configuration of TYPO3 before the test
     *
     * @var mixed
     */
    private mixed $configuration = null;

    /**
     * Requests sent
     *
     * @var list<RequestInterface>
     */
    private array $sent = [];

    /**
     * Keep the configuration of TYPO3
     *
     * @return void
     */
    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->configuration = $GLOBALS['TYPO3_CONF_VARS'] ?? null;
    }

    /**
     * Restore the configuration of TYPO3
     *
     * @return void
     */
    #[Override]
    protected function tearDown(): void
    {
        $GLOBALS['TYPO3_CONF_VARS'] = $this->configuration;
        parent::tearDown();
    }

    /**
     * A job is submitted with the path and the recipe, and its state is read
     *
     * @return void
     *
     * @throws RuntimeException Never
     * @throws UnexpectedValueException Never
     * @throws InvalidArgumentException Never
     */
    #[Test]
    public function submitsAndReadsJobs(): void
    {
        $client = $this->client([
            new Response(202, [], '{"id":"j1","state":"queued",' . self::HASHES . '}'),
            new Response(200, [], '{"id":"j1","state":"done",' . self::HASHES . '}'),
        ]);
        $recipe = new MediaRequest(MediaRequest::WHOLE, null, [320], true)->recipe();
        $job = $client->submit('/var/www/html/public/fileadmin/a.jpg', $recipe);
        self::assertSame('queued', $job->state);
        self::assertFalse($job->isFinished());
        self::assertTrue($client->job('j1')->isFinished());

        $submitted = $this->sent(0);
        self::assertSame('POST', $submitted->getMethod());
        self::assertSame('http://lean-media:8080/jobs', (string) $submitted->getUri());
        $body = (string) $submitted->getBody();
        self::assertStringContainsString('"path":"\/var\/www\/html\/public\/fileadmin\/a.jpg"', $body);
        self::assertSame('http://lean-media:8080/jobs/j1', (string) $this->sent(1)->getUri());
    }

    /**
     * A refusal is final, an error of the service or the connection may pass
     *
     * @return void
     * @throws InvalidArgumentException Never
     */
    #[Test]
    public function refusalsDifferFromFailures(): void
    {
        $client = $this->client([
            new Response(403, [], '{"error":"forbidden"}'),
            new Response(503, [], 'busy'),
            new ConnectException('refused', new Request('GET', '/')),
            new Response(200, [], 'no json'),
            new Response(200, [], '{"state":"done"}'),
            // The hashes become folders below the public path
            new Response(200, [], '{"id":"j1","state":"done","sha256":"../../x","recipe":"r"}'),
        ]);
        $refused = [];
        for ($answer = 0; $answer < 6; ++$answer) {
            try {
                $client->job('j1');
                self::fail('The job was read');
            } catch (RuntimeException) {
                $refused[] = false;
            } catch (UnexpectedValueException) {
                $refused[] = true;
            }
        }

        self::assertSame([true, false, false, false, true, true], $refused);
    }

    /**
     * The result of a recipe comes from the info document, and a file arrives under its name
     *
     * @return void
     *
     * @throws RuntimeException Never
     * @throws UnexpectedValueException Never
     * @throws RandomException Never
     * @throws InvalidArgumentException Never
     */
    #[Test]
    public function readsResultsAndFiles(): void
    {
        $client = $this->client([
            new Response(200, [], '{"sha256":"s","results":[{"recipe":"x"},{"recipe":"r","renditions":[]}]}'),
            new Response(
                200,
                [],
                '{"sha256":"s","analysis":{"width":4,"height":2,"duration":1.5},"results":[{"recipe":"r"}]}',
            ),
            new Response(200, [], 'AVIF'),
            new Response(404, [], 'not found'),
        ]);
        self::assertSame(['recipe' => 'r', 'renditions' => []], $client->result('s', 'r'));
        // The size and duration of the medium go with its result
        self::assertSame(
            ['recipe' => 'r', 'size' => ['width' => 4, 'height' => 2], 'duration' => 1.5],
            $client->result('s', 'r'),
        );

        $target = Environment::getVarPath() . '/tw-base-' . bin2hex(random_bytes(4)) . '.avif';
        $this->testFilesToDelete[] = $target;
        $client->download('s', 'r', 'default 320.avif', $target, 4);
        self::assertSame('AVIF', file_get_contents($target));
        $address = (string) $this->sent(2)->getUri();
        self::assertSame('http://lean-media:8080/media/s/files/r/default%20320.avif', $address);

        $this->expectException(UnexpectedValueException::class);
        $client->download('s', 'r', 'gone.avif', $target . '2', -1);
    }

    /**
     * A file that arrives shorter than lean-media said is dropped, and nothing stays beside the target
     *
     * @return void
     *
     * @throws RandomException Never
     * @throws InvalidArgumentException Never
     * @throws UnexpectedValueException Never
     */
    #[Test]
    public function incompleteFilesAreDropped(): void
    {
        $client = $this->client([new Response(200, [], 'AV')]);
        $directory = Environment::getVarPath() . '/tw-base-' . bin2hex(random_bytes(4));
        self::assertTrue(mkdir($directory));
        $this->testFilesToDelete[] = $directory;
        try {
            $client->download('s', 'r', 'default-320.avif', $directory . '/default-320.avif', 4);
            self::fail('The incomplete file was kept');
        } catch (RuntimeException $exception) {
            self::assertSame(1797000029, $exception->getCode());
        }

        self::assertSame(['.', '..'], scandir($directory));
    }

    /**
     * Releasing a result removes it in lean-media; a result that is gone already is fine
     *
     * @return void
     *
     * @throws InvalidArgumentException Never
     * @throws RuntimeException Expected
     * @throws UnexpectedValueException Never
     */
    #[Test]
    public function releasesResults(): void
    {
        $client = $this->client([new Response(204), new Response(404), new Response(500)]);
        $client->release('s', 'r');
        $client->release('s', 'r');
        self::assertSame('DELETE', $this->sent(0)->getMethod());
        self::assertSame('http://lean-media:8080/media/s/results/r', (string) $this->sent(0)->getUri());

        $this->expectException(RuntimeException::class);
        $client->release('s', 'r');
    }

    /**
     * The state of health names the failing tools
     *
     * @return void
     *
     * @throws RuntimeException Never
     * @throws UnexpectedValueException Never
     * @throws InvalidArgumentException Never
     */
    #[Test]
    public function reportsFailingTools(): void
    {
        $client = $this->client([
            new Response(200, [], '{"ok":true}'),
            new Response(503, [], '{"ok":false,"failing":["ffprobe","svgo"]}'),
        ]);

        self::assertSame('', $client->failingTools());
        self::assertSame('ffprobe, svgo', $client->failingTools());
    }

    /**
     * Without an address the client sends nothing
     *
     * @return void
     *
     * @throws RuntimeException As expected
     * @throws UnexpectedValueException Never
     */
    #[Test]
    public function needsAnAddress(): void
    {
        $this->configure([], ['url' => '']);
        $configuration = new MediaConfiguration();
        self::assertFalse($configuration->isEnabled());
        self::assertSame(MediaConfiguration::DEFAULT_WIDTHS, $configuration->widths);

        $this->expectException(RuntimeException::class);
        new LeanMediaClient(new RequestFactory(new GuzzleClientFactory()), $configuration)->job('j1');
    }

    /**
     * A client whose requests get the given answers
     *
     * @param list<Response|ConnectException> $answers Answers
     *
     * @return LeanMediaClient
     *
     * @throws InvalidArgumentException Never
     */
    private function client(array $answers): LeanMediaClient
    {
        $stack = HandlerStack::create(new MockHandler($answers));
        $stack->push(fn(callable $handler): callable => function (RequestInterface $request, array $options) use (
            $handler,
        ): PromiseInterface {
            $this->sent[] = $request;

            return $handler($request, $options);
        });
        $this->configure(['handler' => $stack], ['url' => 'http://lean-media:8080/', 'widths' => ['320', 0, 'x']]);
        $configuration = new MediaConfiguration();
        self::assertSame([320], $configuration->widths);

        return new LeanMediaClient(new RequestFactory(new GuzzleClientFactory()), $configuration);
    }

    /**
     * Configure the HTTP client and lean-media
     *
     * @param array<string, mixed> $http      Settings of the HTTP client
     * @param array<string, mixed> $leanMedia Settings of lean-media
     *
     * @return void
     */
    private function configure(array $http, array $leanMedia): void
    {
        $configuration = \is_array($this->configuration) ? $this->configuration : [];
        // Settings of lean-media left behind by a functional test in the same process do not count
        $configuration['EXTCONF'] = ['tw_base' => []];
        $GLOBALS['TYPO3_CONF_VARS'] = array_replace_recursive($configuration, [
            'HTTP' => $http,
            'EXTCONF' => ['tw_base' => ['leanMedia' => $leanMedia]],
        ]);
    }

    /**
     * A request sent
     *
     * @param integer $number Number of the request, from 0
     *
     * @return RequestInterface
     */
    private function sent(int $number): RequestInterface
    {
        $request = $this->sent[$number] ?? null;
        self::assertInstanceOf(RequestInterface::class, $request);

        return $request;
    }
}
