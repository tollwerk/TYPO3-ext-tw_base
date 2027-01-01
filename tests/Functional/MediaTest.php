<?php

/**
 * Files go to lean-media through the queue, and pages show the produced files
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://github.com/tollwerk/TYPO3-ext-tw_base
 */

declare(strict_types=1);

namespace Tollwerk\TwBase\Tests\Functional;

use Dom\HTMLDocument;
use GdImage;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Response;
use Override;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\RequestInterface;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Messenger\MessageBusInterface;
use Throwable;
use Tollwerk\TwBase\Media\Command\CleanMediaCommand;
use Tollwerk\TwBase\Media\Command\MediaStatusCommand;
use Tollwerk\TwBase\Media\Command\SubmitMediaCommand;
use Tollwerk\TwBase\Media\MediaConfiguration;
use Tollwerk\TwBase\Media\MediaRepository;
use Tollwerk\TwBase\Media\MediaService;
use Tollwerk\TwBase\Media\Message\ProcessMedium;
use Tollwerk\TwBase\Media\MessageHandler\ProcessMediumHandler;
use Tollwerk\TwBase\Media\Page\PageRegister;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Page\AssetCollector;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\ResourceStorage;
use TYPO3\CMS\Core\Resource\StorageRepository;
use TYPO3\CMS\Core\Routing\PageArguments;
use TYPO3\CMS\Core\TypoScript\AST\Node\RootNode;
use TYPO3\CMS\Core\TypoScript\FrontendTypoScript;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Fluid\Core\Rendering\RenderingContextFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use TYPO3Fluid\Fluid\View\TemplateView;

/**
 * Files go to lean-media through the queue, and pages show the produced files
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://github.com/tollwerk/TYPO3-ext-tw_base
 */
final class MediaTest extends FunctionalTestCase
{
    /**
     * Hash of the recipe of lean-media in the answers of the tests
     *
     * @var string
     */
    private const string RECIPE = '1111111111111111111111111111111111111111111111111111111111111111';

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
     * Requests sent to lean-media
     *
     * @var list<RequestInterface>
     */
    private array $sent = [];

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
     * An added file is queued once, with the widths for every file; a file marked as not to optimize is not
     *
     * @return void
     *
     * @throws Throwable If the instance of TYPO3 fails
     */
    #[Test]
    public function addedFilesAreQueued(): void
    {
        $file = $this->add('photo.png');
        $rows = $this->rows();
        self::assertCount(1, $rows);
        self::assertSame($file->getUid(), (int) $this->field('file', 0));
        self::assertSame('queued', $this->field('state', 0));
        self::assertStringContainsString('"widths":[320,640]', $this->field('spec', 0));
        self::assertSame(1, $this->messages());

        $media = $this->get(MediaService::class);
        self::assertFalse($media->submit($file, $media->defaultRequest()));
        $file->getMetaData()->add([MediaService::SKIP => 1])->save();
        self::assertFalse($media->accepts($file));
        self::assertFalse($media->accepts($this->add('notes.txt')));
        self::assertCount(1, $this->rows());

        // A record whose file is gone, though not marked as missing
        $gone = $this->add('gone.png', 'gone');
        unlink($gone->getForLocalProcessing(false));
        self::assertFalse($gone->isMissing());
        self::assertFalse($media->accepts($gone));
        self::assertFalse($media->submit($gone, $media->defaultRequest()));
    }

    /**
     * A row goes from the queue to lean-media, waits while it works, fetches the files when it is done and releases
     * the result; then a page shows the files, the most economical format first, each source with every width. A
     * missing file sends the row back to the queue, and a deleted file takes its rows and files along.
     *
     * @return void
     *
     * @throws Throwable If the instance of TYPO3 fails
     */
    #[Test]
    public function finishedJobsAreShown(): void
    {
        $file = $this->add('photo.png');
        $uid = (int) $this->field('uid', 0);
        $sha256 = (string) hash_file('sha256', $this->path($file));
        $result = self::infoDocument($sha256);
        $this->answer([
            new Response(202, [], self::job('queued', $sha256)),
            new Response(200, [], self::job('running', $sha256)),
            new Response(200, [], self::job('done', $sha256)),
            new Response(200, [], json_encode($result, JSON_THROW_ON_ERROR)),
            ...array_map(
                static fn(int $bytes): Response => new Response(200, [], str_repeat('x', $bytes)),
                [900, 300, 200, 2000, 500, 600, 3000],
            ),
            new Response(200, [], self::preview()),
            new Response(204),
        ]);
        $handler = $this->get(ProcessMediumHandler::class);
        $handler(new ProcessMedium($uid));
        self::assertSame('queued', $this->field('state', 0));
        self::assertSame(2, $this->messages());
        $handler(new ProcessMedium($uid));
        self::assertSame('running', $this->field('state', 0));
        $handler(new ProcessMedium($uid));
        self::assertSame('done', $this->field('state', 0), $this->field('error', 0));
        self::assertSame('http://lean-media.test/jobs', (string) ($this->sent[0] ?? null)?->getUri());
        self::assertCount(13, $this->sent);
        self::assertSame('DELETE', $this->sent[12]->getMethod());
        $folder = Environment::getPublicPath() . '/media/' . substr($sha256, 0, 2) . '/' . $sha256 . '/' . self::RECIPE;
        self::assertFileExists($folder . '/default-640.avif');

        $template = '<base:picture image="{image}" srcset="320w, 640w" sizes="50vw" alt="" />';
        $page = $this->picture($template, $file);
        $sources = $page->querySelectorAll('picture source');
        self::assertCount(2, $sources);
        self::assertSame('image/avif', $sources->item(0)?->getAttribute('type'));
        // Addresses of the produced files take the same form as those of TYPO3, here relative to the base
        $path = 'media/' . substr($sha256, 0, 2) . '/' . $sha256 . '/' . self::RECIPE . '/';
        self::assertSame(
            $path . 'default-320.avif 320w, ' . $path . 'default-640.avif 640w',
            $sources->item(0)->getAttribute('srcset'),
        );
        self::assertSame('image/webp', $sources->item(1)?->getAttribute('type'));
        $img = $page->querySelector('picture img');
        self::assertStringEndsWith('/default-640.png', (string) $img?->getAttribute('src'));
        self::assertSame('640', $img?->getAttribute('width'));
        self::assertSame('480', $img->getAttribute('height'));
        self::assertSame('50vw', $img->getAttribute('sizes'));
        // The preview follows the picture, with its shapes and without an identifier
        $preview = $page->querySelector('span.Picture > svg.Picture__preview');
        self::assertSame('true', $preview?->getAttribute('aria-hidden'));
        self::assertSame(20, $page->querySelectorAll('.Picture__preview ellipse, .Picture__preview circle')->length);
        self::assertNull($page->querySelector('[id]'));
        self::assertSame('PICTURE', $preview->previousElementSibling?->tagName);
        self::assertArrayHasKey('tw-base:picture', $this->get(AssetCollector::class)->getStyleSheets());

        // A page without stylesheets shows the picture alone
        self::assertSame('PICTURE', $this->picture($template, $file, plain: true)->body?->firstElementChild?->tagName);

        unlink($folder . '/default-320.webp');
        $page = $this->picture($template, $file);
        self::assertStringStartsWith('fileadmin/', (string) $page->querySelector('img')?->getAttribute('src'));
        self::assertSame('queued', $this->field('state', 0));
        self::assertSame(4, $this->messages());

        $file->delete();
        self::assertSame([], $this->rows());
        self::assertDirectoryDoesNotExist(Environment::getPublicPath() . '/media/' . substr($sha256, 0, 2));
    }

    /**
     * A row whose job vanished, as after another row with the same content released it, takes over the result of
     * that row without asking lean-media
     *
     * @return void
     *
     * @throws Throwable If the instance of TYPO3 fails
     */
    #[Test]
    public function rowsTakeOverResultsOfTheSameContent(): void
    {
        $first = $this->add('photo.png');
        $this->add('copy.png');
        $sha256 = (string) hash_file('sha256', $this->path($first));
        $folder = Environment::getPublicPath() . '/media/' . substr($sha256, 0, 2) . '/' . $sha256 . '/' . self::RECIPE;
        GeneralUtility::mkdir_deep($folder);
        $vector = ['file' => 'optimized.svg', 'format' => 'svg', 'bytes' => 4];
        $done = ['state' => 'done', 'sha256' => $sha256, 'recipe' => self::RECIPE];
        $repository = $this->get(MediaRepository::class);
        $repository->update((int) $this->field('uid', 0), [...$done, 'result' => json_encode(['vector' => $vector])]);
        $second = (int) $this->field('uid', 1);
        $repository->update($second, ['job' => 'gone', 'sha256' => $sha256, 'recipe' => self::RECIPE]);

        $this->answer([new Response(404, [], '{"error":"no such job"}')]);
        $handler = $this->get(ProcessMediumHandler::class);
        $handler(new ProcessMedium($second));
        // The result of the first row is incomplete yet, so the job counts
        self::assertSame('', $this->field('job', 1));
        file_put_contents($folder . '/optimized.svg', '<sv>');
        $handler(new ProcessMedium($second));
        self::assertSame('done', $this->field('state', 1));
        self::assertCount(1, $this->sent);
    }

    /**
     * A breakpoint gets sources for its media query, the last without a type, each with the size of its files, and
     * asks lean-media for its widths of its own
     *
     * @return void
     *
     * @throws Throwable If the instance of TYPO3 fails
     */
    #[Test]
    public function breakpointsGetSourcesOfTheirOwn(): void
    {
        $file = $this->add('photo.png');
        $page = $this->picture(
            '<base:picture image="{image}" srcset="200w, 400w" sizes="50vw" alt=""'
            . ' breakpoints="{0: {media: \'(max-width: 40em)\', srcset: \'100w\', sizes: \'100vw\'}}" />',
            $file,
        );

        $narrow = $page->querySelectorAll('picture source[media="(max-width: 40em)"]');
        self::assertGreaterThan(0, $narrow->length);
        $last = $narrow->item($narrow->length - 1);
        self::assertFalse($last?->hasAttribute('type'));
        self::assertStringContainsString('100w', (string) $last->getAttribute('srcset'));
        self::assertSame('100vw', $last->getAttribute('sizes'));
        // The size of the largest fallback of the breakpoint, in the aspect ratio of its crop; the image has its own
        self::assertNull($page->querySelector('picture source:not([media])[width]'));
        foreach ($narrow as $source) {
            $width = (int) $source->getAttribute('width');
            self::assertGreaterThan(0, $width);
            self::assertSame($width * 600, (int) $source->getAttribute('height') * 800);
        }

        self::assertSame('50vw', $page->querySelector('picture img')?->getAttribute('sizes'));
        $specs = array_column($this->rows(), 'spec');
        self::assertCount(3, $specs);
        // Only the image asks for a preview
        $specs = implode(' ', array_map(static fn(mixed $spec): string => \is_string($spec) ? $spec : '', $specs));
        self::assertStringContainsString('"widths":[100],"preview":false', $specs);
        self::assertStringContainsString('"widths":[200,400],"preview":true', $specs);
    }

    /**
     * A vector graphic shows the graphic optimized by lean-media, in the size of its metadata
     *
     * @return void
     *
     * @throws Throwable If the instance of TYPO3 fails
     */
    #[Test]
    public function vectorGraphicsShowTheOptimizedGraphic(): void
    {
        $file = $this->add('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"/>');
        $sha256 = (string) hash_file('sha256', $this->path($file));
        $vector = ['file' => 'optimized.svg', 'format' => 'svg', 'bytes' => 6];
        $this->answer([
            new Response(202, [], self::job('done', $sha256)),
            new Response(200, [], self::info($sha256, ['vector' => $vector])),
            new Response(200, [], '<svg/>'),
            new Response(204),
        ]);
        $this->get(ProcessMediumHandler::class)(new ProcessMedium((int) $this->field('uid', 0)));

        $page = $this->picture('<base:picture image="{image}" alt="" />', $file);
        $img = $page->querySelector('img');
        self::assertStringEndsWith('/' . self::RECIPE . '/optimized.svg', (string) $img?->getAttribute('src'));
        self::assertSame(['10', '10'], [$img?->getAttribute('width'), $img?->getAttribute('height')]);
    }

    /**
     * The size lean-media measured for a video goes with its result, and the still image takes it, cut around its
     * middle, also in the player after a source lean-media does not measure; before the measurement the video has no
     * size
     *
     * @return void
     *
     * @throws Throwable If the instance of TYPO3 fails
     */
    #[Test]
    public function stillImagesTakeTheSizeOfTheVideo(): void
    {
        $video = $this->add('clip.mp4', (string) file_get_contents(__DIR__ . '/Fixtures/Media/clip.mp4'));
        $source = '<div id="size">{size.width}x{size.height}</div>'
            . '<div id="still">{base:picture.uri(image: image, width: size.width, height: size.height)}</div>';
        $size = '<f:variable name="size" value="{base:file.size(file: video)}" />';
        $before = $this->picture($size . '<div id="size">{size.width}</div>', $video, ['video' => $video]);
        self::assertSame('', trim((string) $before->querySelector('#size')?->textContent));

        $sha256 = (string) hash_file('sha256', $this->path($video));
        $this->answer([
            new Response(202, [], self::job('done', $sha256)),
            new Response(200, [], json_encode([
                'sha256' => $sha256,
                'analysis' => [
                    'kind' => 'video',
                    'format' => 'mp4',
                    'width' => 400,
                    'height' => 200,
                    'duration' => 63.5,
                ],
                'results' => [['recipe' => self::RECIPE, 'errors' => []]],
            ], JSON_THROW_ON_ERROR)),
            new Response(204),
        ]);
        $this->get(ProcessMediumHandler::class)(new ProcessMedium((int) $this->field('uid', 0)));

        $image = $this->add('still.png');
        $page = $this->picture($size . $source, $image, ['video' => $video]);
        self::assertSame('400x200', trim((string) $page->querySelector('#size')?->textContent));
        $still = trim((string) $page->querySelector('#still')?->textContent);
        $still = getimagesize(Environment::getPublicPath() . '/' . ltrim($still, '/'));
        self::assertSame([400, 200], [$still[0] ?? null, $still[1] ?? null]);
        // The still image asks lean-media for its width without a preview, as no attribute shows one
        $previews = [];
        foreach ($this->rows() as $row) {
            $spec = json_decode(\is_string($row['spec'] ?? null) ? $row['spec'] : '', true);
            if (!\is_array($spec) || (($spec['widths'] ?? null) !== [400])) {
                continue;
            }

            $previews[] = $spec['preview'] ?? null;
        }

        self::assertSame([false], $previews);

        // The player takes the size from the first source lean-media measured, here after a playlist
        // TYPO3 refuses a playlist as an upload, so it comes in as a file already there
        file_put_contents(Environment::getPublicPath() . '/fileadmin/clip.m3u8', "#EXTM3U\n");
        $list = $this->storage()->getFile('clip.m3u8');
        $player = '<twc:media.player type="video" sources="{0: list, 1: video}" poster="{image}" />';
        $page = $this->picture($player, $image, ['video' => $video, 'list' => $list]);
        $poster = ltrim((string) $page->querySelector('video')?->getAttribute('poster'), '/');
        $poster = getimagesize(Environment::getPublicPath() . '/' . $poster);
        self::assertSame([400, 200], [$poster[0] ?? null, $poster[1] ?? null]);
        // So does the duration, which a script shows although the browser loads nothing of the video
        self::assertNotNull($page->querySelector('video[data-duration="63.5"][preload=metadata]'));
        // The page keeps the place of the video before its still image is there
        self::assertNotNull($page->querySelector('video[width="400"][height="200"]'));
        $player = str_replace(' />', ' preload="none" />', $player);
        $page = $this->picture($player, $image, ['video' => $video, 'list' => $list]);
        self::assertNotNull($page->querySelector('video[preload=none]'));
    }

    /**
     * A job lean-media gives up fails the row, and so does a row that does not finish in time
     *
     * @return void
     *
     * @throws Throwable If the instance of TYPO3 fails
     */
    #[Test]
    public function jobsThatDoNotFinishFail(): void
    {
        $this->add('photo.png');
        $this->add('other.png', 'other');
        $first = (int) $this->field('uid', 0);
        $second = (int) $this->field('uid', 1);
        $failed = json_encode(['id' => 'j', 'state' => 'failed', 'sha256' => str_repeat('a', 64),
            'recipe' => self::RECIPE, 'error' => 'decoder gave up'], JSON_THROW_ON_ERROR);
        $this->answer([new Response(202, [], $failed), new Response(503, [], 'busy')]);
        $handler = $this->get(ProcessMediumHandler::class);
        $handler(new ProcessMedium($first));
        self::assertSame('failed', $this->field('state', 0));
        self::assertStringContainsString('decoder gave up', $this->field('error', 0));

        $this->get(MediaRepository::class)->update($second, ['attempts' => ProcessMediumHandler::MAX_ATTEMPTS - 1]);
        $handler(new ProcessMedium($second));
        self::assertSame('failed', $this->field('state', 1));
        self::assertSame('lean-media did not finish in time', $this->field('error', 1));

        $command = new CommandTester($this->get(SubmitMediaCommand::class));
        self::assertSame(0, $command->execute(['--retry' => true]));
        self::assertStringContainsString('2 failed rows removed', $command->getDisplay());
        self::assertStringContainsString('2 files queued', $command->getDisplay());
    }

    /**
     * Without a result a page shows the output of TYPO3, and the request of the page goes into the queue
     *
     * @return void
     *
     * @throws Throwable If the instance of TYPO3 fails
     */
    #[Test]
    public function missingResultsAreQueued(): void
    {
        $file = $this->add('photo.png');
        $page = $this->picture('<base:picture image="{image}" srcset="200w, 400w" alt="" />', $file);

        self::assertStringStartsWith('fileadmin/', (string) $page->querySelector('img')?->getAttribute('src'));
        $rows = $this->rows();
        self::assertCount(2, $rows);
        self::assertStringContainsString('"widths":[200,400]', $this->field('spec', 1));
    }

    /**
     * Without the connection, a page shows a finished result that came with the content of another instance, and
     * neither a missing nor an incomplete one is queued
     *
     * @return void
     *
     * @throws Throwable If the instance of TYPO3 fails
     */
    #[Test]
    public function finishedResultsAreShownWithoutTheConnection(): void
    {
        $file = $this->add('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"/>');
        $sha256 = (string) hash_file('sha256', $this->path($file));
        $vector = ['file' => 'optimized.svg', 'format' => 'svg', 'bytes' => 6];
        $repository = $this->get(MediaRepository::class);
        $repository->update((int) $this->field('uid', 0), [
            'state' => 'done',
            'sha256' => $sha256,
            'recipe' => self::RECIPE,
            'result' => json_encode(['vector' => $vector], JSON_THROW_ON_ERROR),
        ]);
        $folder = Environment::getPublicPath() . '/media/' . substr($sha256, 0, 2) . '/' . $sha256 . '/' . self::RECIPE;
        GeneralUtility::mkdir_deep($folder);
        file_put_contents($folder . '/optimized.svg', '<svg/>');

        $GLOBALS['TYPO3_CONF_VARS'] = array_replace_recursive(
            (array) ($GLOBALS['TYPO3_CONF_VARS'] ?? []),
            ['EXTCONF' => ['tw_base' => ['leanMedia' => ['url' => '']]]],
        );
        $media = new MediaService(
            new MediaConfiguration(),
            $repository,
            $this->get(MessageBusInterface::class),
            $this->get(CacheManager::class),
            $this->get(PageRegister::class),
        );
        $request = $media->defaultRequest();
        self::assertStringEndsWith('/optimized.svg', (string) $media->result($file, $request)?->url('optimized.svg'));
        self::assertNull($media->result($file, $media->request('default', null, [200])));
        self::assertFalse($media->submit($file, $media->request('default', null, [200])));
        self::assertCount(1, $this->rows());

        unlink($folder . '/optimized.svg');
        self::assertNull($media->result($file, $request));
        self::assertSame('done', $this->field('state', 0));
        self::assertSame(1, $this->messages());
    }

    /**
     * An animated GIF gives its videos, the smallest first, once lean-media has written them, and asks for them until
     * then; a file that is a video comes as it is, and anything else gives nothing. The picture of the GIF is no GIF
     *
     * @return void
     *
     * @throws Throwable If the instance of TYPO3 fails
     */
    #[Test]
    public function animationsAreVideos(): void
    {
        // One transparent pixel
        $pixel = 'R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';
        $gif = $this->add('moving.gif', base64_decode($pixel, true));
        $clip = $this->add('clip.mp4', (string) file_get_contents(__DIR__ . '/Fixtures/Media/clip.mp4'));
        $template = '<f:for each="{base:file.animation(files: files, width: 1200)}" as="source">'
            . '<source src="{source.uri}" type="{source.type}"></f:for>';
        $files = ['files' => [$gif, $this->add('text.txt')]];
        self::assertCount(0, $this->picture($template, $gif, $files)->querySelectorAll('source'));
        self::assertCount(3, $this->rows());
        self::assertStringEndsWith('"preview":false,"video":1200}', $this->field('spec', 2));

        $sha256 = (string) hash_file('sha256', $this->path($gif));
        $still = ['file' => 'default-1.gif', 'format' => 'gif', 'bytes' => 9];
        $videos = [
            ['file' => 'video-2.webm', 'format' => 'vp9', 'bytes' => 3],
            ['file' => 'video-2.mp4', 'format' => 'av1', 'bytes' => 4],
        ];
        $this->get(MediaRepository::class)->update((int) $this->field('uid', 2), [
            'state' => 'done',
            'sha256' => $sha256,
            'recipe' => self::RECIPE,
            'result' => json_encode([
                'renditions' => [['crop' => 'default', 'width' => 1, 'height' => 1, 'fallback' => $still]],
                'video' => ['width' => 2, 'height' => 2, 'variants' => $videos],
            ], JSON_THROW_ON_ERROR),
        ]);
        $folder = 'media/' . substr($sha256, 0, 2) . '/' . $sha256 . '/' . self::RECIPE . '/';
        GeneralUtility::mkdir_deep(Environment::getPublicPath() . '/' . $folder);
        // The copy of the GIF is no part of the result
        foreach ($videos as ['file' => $name, 'bytes' => $bytes]) {
            file_put_contents(Environment::getPublicPath() . '/' . $folder . $name, str_repeat('x', $bytes));
        }

        $sources = $this->picture($template, $gif, ['files' => [$clip, $gif]])->querySelectorAll('source');
        self::assertCount(3, $sources);
        self::assertStringEndsWith($folder . 'video-2.webm', (string) $sources->item(0)?->getAttribute('src'));
        self::assertSame('video/webm; codecs=vp9', $sources->item(0)?->getAttribute('type'));
        self::assertSame('video/mp4; codecs=av01.0.08M.10', $sources->item(1)?->getAttribute('type'));
        $source = $sources->item(2);
        self::assertStringEndsWith('fileadmin' . $clip->getIdentifier(), (string) $source?->getAttribute('src'));
        self::assertSame('video/mp4', $source?->getAttribute('type'));
        GeneralUtility::rmdir(Environment::getPublicPath() . '/media/' . substr($sha256, 0, 2), true);
    }

    /**
     * Machines get the widest of the widths for every file at a complete address, not a wider one the result also has
     *
     * @return void
     *
     * @throws Throwable If the instance of TYPO3 fails
     */
    #[Test]
    public function machinesGetTheWholeImage(): void
    {
        $file = $this->add('photo.png');
        $sha256 = (string) hash_file('sha256', $this->path($file));
        $result = self::infoDocument($sha256)['results'][0];
        $this->get(MediaRepository::class)->update((int) $this->field('uid', 0), [
            'state' => 'done',
            'sha256' => $sha256,
            'recipe' => self::RECIPE,
            'result' => json_encode($result, JSON_THROW_ON_ERROR),
        ]);
        $path = 'media/' . substr($sha256, 0, 2) . '/' . $sha256 . '/' . self::RECIPE . '/';
        GeneralUtility::mkdir_deep(Environment::getPublicPath() . '/' . $path);
        $sizes = [
            '320.png' => 900, '320.webp' => 300, '320.avif' => 200, '640.png' => 2000, '640.webp' => 600,
            '640.avif' => 500, '800.png' => 3000,
        ];
        foreach ($sizes as $name => $bytes) {
            file_put_contents(Environment::getPublicPath() . '/' . $path . 'default-' . $name, str_repeat('x', $bytes));
        }

        file_put_contents(Environment::getPublicPath() . '/' . $path . 'preview.svg', self::preview());
        $page = $this->picture('<p>{base:picture.whole(image: image)}</p>', $file);
        // The folder outlives the test, and another one fetches the same files
        GeneralUtility::rmdir(Environment::getPublicPath() . '/media/' . substr($sha256, 0, 2), true);
        self::assertSame('http://localhost/' . $path . 'default-640.png', $page->querySelector('p')?->textContent);
    }

    /**
     * A refusal of lean-media fails the row at once, a service that does not answer is asked again later
     *
     * @return void
     *
     * @throws Throwable If the instance of TYPO3 fails
     */
    #[Test]
    public function refusalsFailAtOnce(): void
    {
        $this->add('photo.png');
        $uid = (int) $this->field('uid', 0);
        $this->answer([new Response(503, [], 'busy'), new Response(403, [], '{"error":"forbidden"}')]);
        $handler = $this->get(ProcessMediumHandler::class);
        $handler(new ProcessMedium($uid));
        self::assertSame('queued', $this->field('state', 0));
        self::assertSame(1, (int) $this->field('attempts', 0));
        $handler(new ProcessMedium($uid));
        self::assertSame('failed', $this->field('state', 0));
        self::assertStringContainsString('403', $this->field('error', 0));

        $this->answer([new Response(200, [], '{"ok":true}')]);
        $status = new CommandTester($this->get(MediaStatusCommand::class));
        self::assertSame(1, $status->execute([]));
        self::assertStringContainsString('failed: 1', $status->getDisplay());
    }

    /**
     * A video whose index lay at the end gets the file with the index in front, unless its content changed in the
     * meantime; the new content replaces the row of the former one
     *
     * @return void
     *
     * @throws Throwable If the instance of TYPO3 fails
     */
    #[Test]
    public function videosGetTheIndexInFront(): void
    {
        $clip = (string) file_get_contents(__DIR__ . '/Fixtures/Media/clip.mp4');
        $file = $this->add('clip.mp4', $clip);
        $sha256 = (string) hash_file('sha256', $this->path($file));
        $faststart = ['file' => 'faststart.mp4', 'format' => 'mp4', 'bytes' => \strlen($clip) + 1];
        $answers = [
            new Response(202, [], self::job('done', $sha256)),
            new Response(200, [], self::info($sha256, ['faststart' => $faststart])),
            new Response(200, [], $clip . "\0"),
            new Response(204),
        ];
        $this->answer($answers);
        $this->get(ProcessMediumHandler::class)(new ProcessMedium((int) $this->field('uid', 0)));

        self::assertSame($clip . "\0", file_get_contents($this->path($file)));
        $rows = $this->rows();
        self::assertCount(1, $rows);
        self::assertSame($file->getSha1(), $this->field('sha1', 0));

        // Changed behind the back of TYPO3: the file stays as it is
        $other = $this->add('other.mp4', $clip);
        file_put_contents($this->path($other), $clip . 'changed');
        $this->sent = [];
        $this->answer([$answers[0], $answers[1], new Response(204)]);
        $this->get(ProcessMediumHandler::class)(new ProcessMedium((int) $this->field('uid', 1)));
        self::assertSame($clip . 'changed', file_get_contents($this->path($other)));
        self::assertCount(3, $this->sent);
    }

    /**
     * The command queues the files that have no request yet
     *
     * @return void
     *
     * @throws Throwable If the instance of TYPO3 fails
     */
    #[Test]
    public function commandQueuesExistingFiles(): void
    {
        $this->add('photo.png');
        $table = MediaRepository::TABLE;
        $this->get(ConnectionPool::class)->getConnectionForTable($table)->truncate($table);
        $command = new CommandTester($this->get(SubmitMediaCommand::class));

        self::assertSame(0, $command->execute([]));
        self::assertStringContainsString('1 files queued', $command->getDisplay());
        self::assertSame(0, $command->execute([]));
        self::assertStringContainsString('0 files queued', $command->getDisplay());
    }

    /**
     * The command reports results with a former target and folders without a row, and removes them on demand alone
     *
     * @return void
     *
     * @throws Throwable If the instance of TYPO3 fails
     */
    #[Test]
    public function commandRemovesOutdatedResults(): void
    {
        $this->add('photo.png');
        $connection = $this->get(ConnectionPool::class)->getConnectionForTable(MediaRepository::TABLE);
        $media = Environment::getPublicPath() . '/' . MediaConfiguration::FOLDER;
        // Folders of other tests in the same instance
        GeneralUtility::rmdir($media, true);
        $folders = [];
        foreach ([
            'current' => '{"crops":[],"widths":[320],"preview":true}',
            'former' => '{"crops":[],"widths":[320],"preview":true,"target":70.0}',
            'video' => '{"crops":[],"widths":[],"preview":false,"video":800}',
            'stray' => null,
        ] as $name => $spec) {
            $sha256 = hash('sha256', $name);
            $folders[$name] = \sprintf('%s/%s/%s/%s', $media, substr($sha256, 0, 2), $sha256, self::RECIPE);
            GeneralUtility::mkdir_deep($folders[$name]);
            file_put_contents($folders[$name] . '/default-320.avif', 'image');
            if ($spec === null) {
                continue;
            }

            $connection->insert(MediaRepository::TABLE, [
                'file' => 99,
                'sha1' => sha1($name),
                'request' => $name,
                'spec' => $spec,
                'state' => 'done',
                'sha256' => $sha256,
                'recipe' => self::RECIPE,
            ]);
        }

        GeneralUtility::mkdir_deep($media . '/other/folder/here');
        $command = new CommandTester($this->get(CleanMediaCommand::class));

        // A new folder may belong to rows that are still to come
        $command->execute([]);
        self::assertStringContainsString('1 results with a former quality target', $command->getDisplay());
        self::assertStringContainsString('0 folders without a result', $command->getDisplay());

        $command->execute(['--days' => '0']);
        self::assertStringContainsString('1 folders without a result', $command->getDisplay());
        self::assertDirectoryExists($folders['former']);
        self::assertDirectoryExists($folders['stray']);

        $command->execute(['--days' => '0', '--delete' => true]);
        self::assertDirectoryExists($folders['current']);
        self::assertDirectoryExists($folders['video']);
        self::assertDirectoryDoesNotExist(\dirname($folders['former'], 2));
        self::assertDirectoryDoesNotExist(\dirname($folders['stray'], 2));
        self::assertDirectoryExists($media . '/other/folder/here');
        self::assertCount(3, $this->rows());

        self::assertSame(CleanMediaCommand::INVALID, $command->execute(['--days' => 'many']));
    }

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
     * An info document of lean-media with one result as JSON
     *
     * @param string               $sha256 Hash of the medium
     * @param array<string, mixed> $result Result without its recipe
     *
     * @return string
     *
     * @throws Throwable If the JSON cannot be encoded
     */
    private static function info(string $sha256, array $result): string
    {
        $document = ['sha256' => $sha256, 'results' => [['recipe' => self::RECIPE, 'errors' => [], ...$result]]];

        return json_encode($document, JSON_THROW_ON_ERROR);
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
     * Render a picture into a document
     *
     * @param string               $source    Template source
     * @param File                 $image     Image
     * @param array<string, mixed> $variables Further variables
     * @param boolean              $plain     Whether the page has no stylesheets
     *
     * @return HTMLDocument
     *
     * @throws Throwable If the instance of TYPO3 fails
     */
    private function picture(
        string $source,
        File $image,
        array $variables = [],
        bool $plain = false,
    ): HTMLDocument {
        $request = $this->request()->withAttribute('routing', new PageArguments(1, '0', []));
        if ($plain) {
            $typoScript = new FrontendTypoScript(new RootNode(), [], [], []);
            $typoScript->setConfigArray(['tx_twbase.' => ['resources' => '0']]);
            $request = $request->withAttribute('frontend.typoscript', $typoScript);
        }

        $context = $this->get(RenderingContextFactory::class)->create([], $request);
        $context->getTemplatePaths()->setTemplateSource($source);
        $view = new TemplateView($context);
        $view->assignMultiple(['image' => $image, ...$variables]);
        $output = $view->render();
        self::assertIsString($output);

        return HTMLDocument::createFromString('<!doctype html>' . $output, LIBXML_NOERROR);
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
