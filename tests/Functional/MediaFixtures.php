<?php

/**
 * Files, answers of lean-media and rows of results for the tests of the media
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2027 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://github.com/tollwerk/TYPO3-ext-tw_base
 */

declare(strict_types=1);

namespace Tollwerk\TwBase\Tests\Functional;

use GdImage;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\RequestInterface;
use Throwable;
use Tollwerk\TwBase\Media\MediaRepository;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\ResourceStorage;
use TYPO3\CMS\Core\Resource\StorageRepository;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Files, answers of lean-media and rows of results for the tests of the media
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2027 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://github.com/tollwerk/TYPO3-ext-tw_base
 */
trait MediaFixtures
{
    /**
     * Hash of the recipe of lean-media in the answers of the tests
     *
     * @var string
     */
    private const string RECIPE = '1111111111111111111111111111111111111111111111111111111111111111';

    /**
     * Requests sent to lean-media
     *
     * @var list<RequestInterface>
     */
    private array $sent = [];

    /**
     * Info document of lean-media with a result in three widths, two with variants
     *
     * @param string $sha256 Hash of the medium
     *
     * @return array{sha256: string, results: array{array<string, mixed>}}
     *
     * @throws Throwable If the instance of TYPO3 fails
     */
    private static function infoDocument(string $sha256): array
    {
        $encoding = static fn(string $file, string $format, int $bytes): array => [
            'file' => $file, 'format' => $format, 'bytes' => $bytes,
        ];
        return ['sha256' => $sha256, 'results' => [['recipe' => self::RECIPE, 'errors' => [], 'renditions' => [
            [
                'crop' => 'default', 'width' => 320, 'height' => 240,
                'fallback' => $encoding('default-320.png', 'png', 900),
                'variants' => [$encoding('default-320.webp', 'webp', 300), $encoding('default-320.avif', 'avif', 200)],
            ],
            [
                'crop' => 'default', 'width' => 640, 'height' => 480,
                'fallback' => $encoding('default-640.png', 'png', 2000),
                'variants' => [$encoding('default-640.avif', 'avif', 500), $encoding('default-640.webp', 'webp', 600)],
            ],
            [
                'crop' => 'default', 'width' => 800, 'height' => 600,
                'fallback' => $encoding('default-800.png', 'png', 3000),
                'variants' => [],
            ],
        ], 'preview' => ['file' => 'preview.svg', 'bytes' => \strlen(self::preview()), 'shapes' => 20]]]];
    }

    /**
     * A preview of lean-media
     *
     * @return string
     */
    private static function preview(): string
    {
        return (string) file_get_contents(__DIR__ . '/../Unit/Media/Fixtures/preview.svg');
    }

    /**
     * A job of lean-media as JSON
     *
     * @param string $state  State
     * @param string $sha256 Hash of the medium
     *
     * @return string
     *
     * @throws Throwable If the JSON cannot be encoded
     */
    private static function job(string $state, string $sha256): string
    {
        $job = ['id' => 'j-' . substr($sha256, 0, 8), 'state' => $state, 'sha256' => $sha256, 'recipe' => self::RECIPE];

        return json_encode($job, JSON_THROW_ON_ERROR);
    }

    /**
     * Add a file to fileadmin, as an editor would
     *
     * @param string $name    Name; PNG files are an image of 800 by 600 pixels
     * @param string $content Content of other files
     *
     * @return File
     *
     * @throws Throwable If the instance of TYPO3 fails
     */
    private function add(string $name, string $content = 'text'): File
    {
        $this->request();
        $storage = $this->storage();
        $local = Environment::getVarPath() . '/transient/' . $name;
        GeneralUtility::mkdir_deep(\dirname($local));
        if (str_ends_with($name, '.png')) {
            $image = imagecreatetruecolor(800, 600);
            self::assertInstanceOf(GdImage::class, $image);
            imagepng($image, $local);
        } else {
            file_put_contents($local, $content);
        }

        return $storage->addFile($local, $storage->getRootLevelFolder(), $name);
    }

    /**
     * The storage fileadmin
     *
     * @return ResourceStorage
     *
     * @throws Throwable If the instance of TYPO3 fails
     */
    private function storage(): ResourceStorage
    {
        $storages = $this->get(StorageRepository::class);
        $storage = $storages->findByUid(1);
        if (!$storage instanceof ResourceStorage) {
            $storages->createLocalStorage('fileadmin', 'fileadmin/', 'relative', '', true);
            $storage = $storages->findByUid(1);
        }

        self::assertInstanceOf(ResourceStorage::class, $storage);

        return $storage;
    }

    /**
     * Absolute path of a file
     *
     * @param File $file File
     *
     * @return string
     *
     * @throws Throwable If the instance of TYPO3 fails
     */
    private function path(File $file): string
    {
        return $file->getForLocalProcessing(false);
    }

    /**
     * Answer the requests to lean-media with these answers, in their order
     *
     * @param list<Response> $answers Answers
     *
     * @return void
     *
     * @throws Throwable If the instance of TYPO3 fails
     */
    private function answer(array $answers): void
    {
        $stack = HandlerStack::create(new MockHandler($answers));
        $stack->push(fn(callable $handler): callable => function (RequestInterface $request, array $options) use (
            $handler,
        ): PromiseInterface {
            $this->sent[] = $request;

            return $handler($request, $options);
        });
        $configuration = $GLOBALS['TYPO3_CONF_VARS'] ?? null;
        $GLOBALS['TYPO3_CONF_VARS'] = array_replace_recursive(
            \is_array($configuration) ? $configuration : [],
            ['HTTP' => ['handler' => $stack]],
        );
    }

    /**
     * Give the website a token for lean-media
     *
     * @param string $token Token
     *
     * @return void
     */
    private function token(string $token): void
    {
        $configuration = $GLOBALS['TYPO3_CONF_VARS'] ?? null;
        $GLOBALS['TYPO3_CONF_VARS'] = array_replace_recursive(
            \is_array($configuration) ? $configuration : [],
            ['EXTCONF' => ['tw_base' => ['leanMedia' => ['token' => $token]]]],
        );
    }

    /**
     * A field of a row of results, as text
     *
     * @param string  $key Field
     * @param integer $row Number of the row, from 0
     *
     * @return string
     *
     * @throws Throwable If the database fails
     */
    private function field(string $key, int $row = 0): string
    {
        $rows = $this->rows();
        self::assertArrayHasKey($row, $rows);
        // A text column without a value is NULL
        $value = $rows[$row][$key] ?? '';
        self::assertIsScalar($value, $key);

        return (string) $value;
    }

    /**
     * Rows of results
     *
     * @return list<array<string, mixed>>
     *
     * @throws Throwable If the instance of TYPO3 fails
     */
    private function rows(): array
    {
        return $this->get(ConnectionPool::class)->getConnectionForTable(MediaRepository::TABLE)
            ->select(['*'], MediaRepository::TABLE, [], [], ['uid' => 'ASC'])->fetchAllAssociative();
    }

    /**
     * Messages in the queue
     *
     * @return integer
     *
     * @throws Throwable If the instance of TYPO3 fails
     */
    private function messages(): int
    {
        return $this->get(ConnectionPool::class)->getConnectionForTable('sys_messenger_messages')
            ->count('*', 'sys_messenger_messages', []);
    }

    /**
     * Request of a page in the frontend, which is also the request of the test
     *
     * @return ServerRequest
     *
     * @throws Throwable If the instance of TYPO3 fails
     */
    private function request(): ServerRequest
    {
        $request = new ServerRequest('http://localhost/', 'GET', null, [], ['HTTP_HOST' => 'localhost'])
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_FE);
        $request = $request->withAttribute('normalizedParams', NormalizedParams::createFromRequest($request));
        $GLOBALS['TYPO3_REQUEST'] = $request;

        return $request;
    }
}
