<?php

/**
 * The client speaks the HTTP interface of lean-media
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://github.com/tollwerk/TYPO3-ext-tw_base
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
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\RequestInterface;
use Random\RandomException;
use Tollwerk\TwBase\Exception\RuntimeException;
use Tollwerk\TwBase\Exception\UnexpectedValueException;
use Tollwerk\TwBase\Media\LeanMedia;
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
 * @link      https://github.com/tollwerk/TYPO3-ext-tw_base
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
            new Response(404, [], '{"error":"not found"}'),
            new Response(413, [], '{"error":"too large"}'),
            new Response(401, [], '{"error":"a valid token is required"}'),
            new Response(403, [], '<html>forbidden</html>'),
            new Response(429, [], '{"error":"queue full"}'),
            new Response(503, [], 'busy'),
            new ConnectException('refused', new Request('GET', '/')),
            new Response(200, [], 'no json'),
            new Response(200, [], '{"state":"done"}'),
            // The hashes become folders below the public path
            new Response(200, [], '{"id":"j1","state":"done","sha256":"../../x","recipe":"r"}'),
        ]);
        $refused = [];
        for ($answer = 0; $answer < 10; ++$answer) {
            try {
                $client->job('j1');
                self::fail('The job was read');
            } catch (RuntimeException) {
                $refused[] = false;
            } catch (UnexpectedValueException) {
                $refused[] = true;
            }
        }

        self::assertSame([true, true, false, false, false, false, false, false, true, true], $refused);
    }

    /**
     * With a token, lean-media gets the hash, and the file only if it asks for it
     *
     * @return void
     *
     * @throws RuntimeException Never
     * @throws UnexpectedValueException Never
     * @throws InvalidArgumentException Never
     */
    #[Test]
    public function sendsTheFileOnlyIfItIsMissing(): void
    {
        $job = '{"id":"j1","state":"queued",' . self::HASHES . '}';
        $client = $this->client([
            new Response(202, [], $job),
            new Response(404, [], '{"error":"upload it first"}'),
            new Response(201),
            new Response(202, [], $job),
        ], 'secret');
        self::assertSame('j1', $client->submit(__FILE__, [])->id);
        self::assertCount(1, $this->sent);
        self::assertSame('j1', $client->submit(__FILE__, ['widths' => [320]])->id);
        self::assertCount(4, $this->sent);

        $sha256 = (string) hash_file('sha256', __FILE__);
        $asked = (string) $this->sent(1)->getBody();
        self::assertStringContainsString($sha256, $asked);
        self::assertStringNotContainsString('path', $asked);
        self::assertSame($asked, (string) $this->sent(3)->getBody());
        $upload = $this->sent(2);
        self::assertSame('PUT', $upload->getMethod());
        self::assertSame('http://lean-media:8080/media/' . $sha256 . '/original', (string) $upload->getUri());
        self::assertSame((string) filesize(__FILE__), $upload->getHeaderLine('Content-Length'));
        foreach ($this->sent as $request) {
            self::assertSame('Bearer secret', $request->getHeaderLine('Authorization'));
        }
    }

    /**
     * An upload that breaks off, arrives changed or finds no room may pass later; a file that is too large will not
     *
     * @param Response|ConnectException $answer Answer to the upload
     * @param boolean                   $final  Whether the refusal is final
     *
     * @return void
     *
     * @throws InvalidArgumentException Never
     */
    #[Test]
    #[DataProvider('uploads')]
    public function failedUploadsMayPass(Response|ConnectException $answer, bool $final): void
    {
        $client = $this->client([new Response(404), $answer, new Response(404)], 'secret');
        try {
            $client->submit(__FILE__, []);
            self::fail('The job was submitted');
        } catch (RuntimeException $exception) {
            self::assertFalse($final);
            self::assertStringNotContainsString('secret', $exception->getMessage());
        } catch (UnexpectedValueException) {
            self::assertTrue($final);
        }
    }

    /**
     * Answers to an upload
     *
     * @return array<string, array{Response|ConnectException, boolean}>
     */
    public static function uploads(): array
    {
        return [
            'connection lost' => [new ConnectException('reset', new Request('PUT', '/')), false],
            'incomplete' => [new Response(408), false],
            'another content' => [new Response(422), false],
            'no room' => [new Response(429), false],
            'proxy without upstream' => [new Response(502), false],
            'gone before the job' => [new Response(201), false],
            'too large' => [new Response(413), true],
        ];
    }

    /**
     * A file that cannot be read is no matter of the connection
     *
     * @return void
     *
     * @throws InvalidArgumentException Never
     * @throws RuntimeException Never
     * @throws UnexpectedValueException As expected
     */
    #[Test]
    public function needsAReadableFile(): void
    {
        $client = $this->client([], 'secret');
        $this->expectException(UnexpectedValueException::class);
        $client->submit(__DIR__ . '/missing.jpg', []);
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
        self::assertCount(2, $this->sent);
        self::assertSame('', $this->sent(0)->getHeaderLine('Authorization'));
    }

    /**
     * The state of health needs no token, so the client tries its token with another request
     *
     * @return void
     *
     * @throws RuntimeException As expected
     * @throws UnexpectedValueException Never
     * @throws InvalidArgumentException Never
     */
    #[Test]
    public function reportsARefusedToken(): void
    {
        $client = $this->client([
            new Response(200, [], '{"ok":true}'),
            new Response(200, [], '[]'),
            new Response(200, [], '{"ok":true}'),
            new Response(401, [], '{"error":"a valid token is required"}'),
        ], 'secret');
        self::assertSame('', $client->failingTools());

        $this->expectException(RuntimeException::class);
        $this->expectExceptionCode(LeanMedia::TURNED_AWAY);
        $client->failingTools();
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
     * @param string                          $token   Token
     *
     * @return LeanMediaClient
     *
     * @throws InvalidArgumentException Never
     */
    private function client(array $answers, string $token = ''): LeanMediaClient
    {
        $stack = HandlerStack::create(new MockHandler($answers));
        $stack->push(fn(callable $handler): callable => function (RequestInterface $request, array $options) use (
            $handler,
        ): PromiseInterface {
            $this->sent[] = $request;

            return $handler($request, $options);
        });
        $this->configure(
            ['handler' => $stack],
            ['url' => 'http://lean-media:8080/', 'token' => $token, 'widths' => ['320', 0, 'x']],
        );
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
