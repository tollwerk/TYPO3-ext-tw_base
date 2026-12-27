<?php

/**
 * Files of storages that are not public stay away from lean-media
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

use Override;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\Exception as MockException;
use Psr\Log\NullLogger;
use RuntimeException;
use Symfony\Component\Messenger\MessageBusInterface;
use Tollwerk\TwBase\Media\MediaConfiguration;
use Tollwerk\TwBase\Media\MediaRepository;
use Tollwerk\TwBase\Media\MediaService;
use Tollwerk\TwBase\Media\Page\PageRegister;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\ResourceStorage;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;
use UnexpectedValueException;

/**
 * Files of storages that are not public stay away from lean-media
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */
final class MediaServiceTest extends UnitTestCase
{
    /**
     * Configuration of TYPO3 before the test
     *
     * @var mixed
     */
    private mixed $configuration = null;

    /**
     * Keep the configuration of TYPO3 and switch the connection on
     *
     * @return void
     */
    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->configuration = $GLOBALS['TYPO3_CONF_VARS'] ?? null;
        $GLOBALS['TYPO3_CONF_VARS'] = array_replace_recursive(
            \is_array($this->configuration) ? $this->configuration : [],
            ['EXTCONF' => ['tw_base' => ['leanMedia' => ['url' => 'http://lean-media:8080']]]],
        );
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
     * The produced files are public, so a file of a storage that is not public gets none
     *
     * @return void
     *
     * @throws MockException Never
     * @throws RuntimeException Never, the storages are there
     */
    #[Test]
    public function filesOfStoragesThatAreNotPublicAreLeftOut(): void
    {
        $media = new MediaService(
            new MediaConfiguration(),
            new MediaRepository(self::createStub(ConnectionPool::class)),
            self::createStub(MessageBusInterface::class),
            self::createStub(CacheManager::class),
            new PageRegister(self::createStub(ConnectionPool::class), new MediaConfiguration(), new NullLogger()),
        );

        self::assertTrue($media->accepts($this->file(true)));
        self::assertFalse($media->accepts($this->file(false)));
    }

    /**
     * The quality target of the settings reaches every request; a value outside of 0 to 100 counts as none
     *
     * @return void
     *
     * @throws UnexpectedValueException Never, the widths are positive
     */
    #[Test]
    public function requestsCarryTheTargetOfTheSettings(): void
    {
        $service = static function (mixed $target): MediaService {
            $configuration = $GLOBALS['TYPO3_CONF_VARS'] ?? null;
            $GLOBALS['TYPO3_CONF_VARS'] = array_replace_recursive(
                \is_array($configuration) ? $configuration : [],
                ['EXTCONF' => ['tw_base' => ['leanMedia' => ['target' => $target]]]],
            );

            return new MediaService(
                new MediaConfiguration(),
                new MediaRepository(self::createStub(ConnectionPool::class)),
                self::createStub(MessageBusInterface::class),
                self::createStub(CacheManager::class),
                new PageRegister(self::createStub(ConnectionPool::class), new MediaConfiguration(), new NullLogger()),
            );
        };

        self::assertNull($service(null)->request('default', null, [320])->target);
        self::assertSame(70.0, $service(70)->request('default', null, [320])->target);
        self::assertNull($service(101)->request('default', null, [320])->target);
    }

    /**
     * An image in a local storage
     *
     * @param boolean $public Whether the storage is public
     *
     * @return File
     *
     * @throws MockException Never
     */
    private function file(bool $public): File
    {
        $storage = self::createStub(ResourceStorage::class);
        $storage->method('getDriverType')->willReturn('Local');
        $storage->method('isPublic')->willReturn($public);
        $file = self::createStub(File::class);
        $file->method('getExtension')->willReturn('jpg');
        $file->method('getSha1')->willReturn(str_repeat('a', 40));
        $file->method('isMissing')->willReturn(false);
        $file->method('getStorage')->willReturn($storage);
        $file->method('getProperty')->willReturn(null);
        $file->method('exists')->willReturn(true);

        return $file;
    }
}
