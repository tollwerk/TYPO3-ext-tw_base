<?php

/**
 * Finished results of lean-media are produced anew on demand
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

use GuzzleHttp\Psr7\Response;
use Override;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Console\Tester\CommandTester;
use Throwable;
use Tollwerk\TwBase\Media\Command\RenewMediaCommand;
use Tollwerk\TwBase\Media\MediaConfiguration;
use Tollwerk\TwBase\Media\MediaRepository;
use Tollwerk\TwBase\Media\MediaResult;
use Tollwerk\TwBase\Media\MediaService;
use Tollwerk\TwBase\Media\Message\ProcessMedium;
use Tollwerk\TwBase\Media\MessageHandler\ProcessMediumHandler;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Finished results of lean-media are produced anew on demand
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2027 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://github.com/tollwerk/TYPO3-ext-tw_base
 */
final class MediaRenewalTest extends FunctionalTestCase
{
    use MediaFixtures;

    /**
     * Extensions under test
     *
     * @var non-empty-string[]
     */
    #[Override]
    protected array $testExtensionsToLoad = ['tollwerk/tw-base'];

    /**
     * System extensions tw_base needs
     *
     * @var non-empty-string[]
     */
    #[Override]
    protected array $coreExtensionsToLoad = ['filemetadata'];

    /**
     * The connection to lean-media is on, with two widths for every added file; ImageMagick processes the images
     *
     * @var array<string, mixed>
     */
    #[Override]
    protected array $configurationToUseInTestInstance = [
        'EXTCONF' => ['tw_base' => ['leanMedia' => ['url' => 'http://lean-media.test', 'widths' => [320, 640]]]],
        'GFX' => ['processor' => 'ImageMagick', 'processor_path' => __DIR__ . '/Fixtures/ImageMagick/'],
    ];

    /**
     * Forget the request of the test, which tests that run after it in the same process would take as theirs
     *
     * @return void
     */
    #[Override]
    protected function tearDown(): void
    {
        unset($GLOBALS['TYPO3_REQUEST']);
        parent::tearDown();
    }

    /**
     * The command sends finished results to lean-media again: the pages keep the former files until the new ones are
     * in place, every row with the same content gets the new result, and the limit holds
     *
     * @return void
     *
     * @throws Throwable If the instance of TYPO3 fails
     */
    #[Test]
    public function commandRenewsFinishedResults(): void
    {
        [$file, $sha256, $folder] = $this->finished('photo.png');
        [$other] = $this->finished('copy.png');
        self::assertSame($sha256, hash_file('sha256', $this->path($other)));
        $command = new CommandTester($this->get(RenewMediaCommand::class));

        $command->execute(['before' => '2001-01-01', '--dry-run' => true]);
        self::assertStringContainsString('0 results queued, 0 in renewal, 0 left', $command->getDisplay());
        $command->execute(['before' => 'tomorrow', '--dry-run' => true]);
        self::assertStringContainsString('0 results queued, 0 in renewal, 1 left', $command->getDisplay());
        $messages = $this->messages();
        $command->execute(['before' => 'tomorrow', '--limit' => '1']);
        self::assertStringContainsString('1 results queued, 1 in renewal', $command->getDisplay());
        self::assertSame($messages + 1, $this->messages());
        self::assertSame('renewing', $this->field('state', 0));
        $command->execute(['before' => 'tomorrow', '--limit' => '1']);
        self::assertStringContainsString('0 results queued, 1 in renewal', $command->getDisplay());

        $new = self::infoDocument($sha256);
        $new['results'][0]['renditions'] = [[
            'crop' => 'default', 'width' => 320, 'height' => 240,
            'fallback' => ['file' => 'default-320.png', 'format' => 'png', 'bytes' => 800],
            'variants' => [['file' => 'default-320.avif', 'format' => 'avif', 'bytes' => 100]],
        ]];
        $this->answer([
            new Response(202, [], self::job('running', $sha256)),
            new Response(200, [], self::job('done', $sha256)),
            new Response(200, [], json_encode($new, JSON_THROW_ON_ERROR)),
            new Response(200, [], str_repeat('y', 800)),
            new Response(200, [], str_repeat('y', 100)),
            new Response(200, [], self::preview()),
            new Response(204),
        ]);
        $handler = $this->get(ProcessMediumHandler::class);
        $uid = (int) $this->field('uid', 0);
        $handler(new ProcessMedium($uid));
        self::assertSame('renewing', $this->field('state', 0));
        self::assertSame(200, filesize($folder . '/default-320.avif'));
        $media = $this->get(MediaService::class);
        self::assertTrue($media->result($file, $media->defaultRequest())?->isComplete());

        $handler(new ProcessMedium($uid));
        clearstatcache();
        self::assertSame('done', $this->field('state', 0), $this->field('error', 0));
        self::assertSame(100, filesize($folder . '/default-320.avif'));
        self::assertDirectoryDoesNotExist($folder . '/renewal');
        // An open page may still load a file the new result does not have
        self::assertFileExists($folder . '/default-640.avif');
        foreach ([$file, $other] as $shown) {
            $result = $media->result($shown, $media->defaultRequest());
            self::assertTrue($result?->isComplete());
            self::assertCount(1, $result->renditions('default', 800));
        }

        self::assertSame(RenewMediaCommand::INVALID, $command->execute(['before' => 'someday soon']));
        self::assertSame(RenewMediaCommand::INVALID, $command->execute(['before' => 'now', '--limit' => '0']));
    }

    /**
     * A renewal that fails leaves the former files in place, whether the job or a single tool failed or the file has
     * another content by now
     *
     * @param string $failure What fails
     *
     * @return void
     *
     * @throws Throwable If the instance of TYPO3 fails
     */
    #[Test]
    #[TestWith(['job'])]
    #[TestWith(['tool'])]
    #[TestWith(['content'])]
    public function failedRenewalsKeepTheFormerFiles(string $failure): void
    {
        [$file, $sha256, $folder] = $this->finished('photo.png');
        new CommandTester($this->get(RenewMediaCommand::class))->execute(['before' => 'tomorrow']);
        $new = self::infoDocument($sha256);
        $new['results'][0]['errors'] = [['tool' => 'avifenc', 'code' => 1, 'message' => 'out of memory']];
        $this->answer(match ($failure) {
            'job' => [new Response(202, [], self::job('failed', $sha256))],
            'content' => [new Response(202, [], self::job('queued', hash('sha256', 'other')))],
            default => [
                new Response(202, [], self::job('done', $sha256)),
                new Response(200, [], json_encode($new, JSON_THROW_ON_ERROR)),
            ],
        });
        $this->get(ProcessMediumHandler::class)(new ProcessMedium((int) $this->field('uid', 0)));
        self::assertSame('done', $this->field('state', 0));
        self::assertNotSame('', $this->field('error', 0));
        self::assertSame(200, filesize($folder . '/default-320.avif'));
        $media = $this->get(MediaService::class);
        self::assertTrue($media->result($file, $media->defaultRequest())?->isComplete());
    }

    /**
     * A file with a finished result and its produced files
     *
     * @param string $name Name of the file
     *
     * @return array{File, string, string} File, hash of its content and folder of the produced files
     *
     * @throws Throwable If the instance of TYPO3 fails
     */
    private function finished(string $name): array
    {
        $file = $this->add($name);
        $sha256 = (string) hash_file('sha256', $this->path($file));
        $result = self::infoDocument($sha256)['results'][0];
        $folder = \sprintf(
            '%s/%s/%s/%s/%s',
            Environment::getPublicPath(),
            MediaConfiguration::FOLDER,
            substr($sha256, 0, 2),
            $sha256,
            self::RECIPE,
        );
        GeneralUtility::mkdir_deep($folder);
        foreach (MediaResult::files($result) as $produced => $bytes) {
            file_put_contents($folder . '/' . $produced, str_repeat('x', $bytes));
        }

        $this->get(MediaRepository::class)->update((int) $this->field('uid', \count($this->rows()) - 1), [
            'state' => 'done',
            'sha256' => $sha256,
            'recipe' => self::RECIPE,
            'result' => json_encode($result, JSON_THROW_ON_ERROR),
        ]);

        return [$file, $sha256, $folder];
    }
}
