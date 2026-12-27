<?php

/**
 * The crawler requests the media of every page, and the backend shows its state
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */

declare(strict_types=1);

namespace Tollwerk\TwBase\Tests\Functional;

use Closure;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Override;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Process\Process;
use Throwable;
use Tollwerk\TwBase\Controller\MediaController;
use Tollwerk\TwBase\Media\Command\CrawlMediaCommand;
use Tollwerk\TwBase\Media\Command\SubmitMediaCommand;
use Tollwerk\TwBase\Media\MediaConfiguration;
use Tollwerk\TwBase\Media\MediaOverview;
use Tollwerk\TwBase\Media\MediaRepository;
use Tollwerk\TwBase\Media\Page\PageCollector;
use Tollwerk\TwBase\Media\Page\PageProcesses;
use Tollwerk\TwBase\Media\Page\PageRegister;
use TYPO3\CMS\Backend\Routing\Route;
use TYPO3\CMS\Core\Cache\Backend\Typo3DatabaseBackend;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Locking\LockFactory;
use TYPO3\CMS\Core\Resource\StorageRepository;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Frontend\Http\Application;
use TYPO3\CMS\Frontend\Page\CacheHashCalculator;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequestContext;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * The crawler requests the media of every page, and the backend shows its state
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */
final class CrawlerTest extends FunctionalTestCase implements PageProcesses, RequestHandlerInterface
{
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
     * The connection to lean-media is on, and the pages have a cache, which the testing framework turns off
     *
     * @var array<string, mixed>
     */
    #[Override]
    protected array $configurationToUseInTestInstance = [
        'EXTCONF' => ['tw_base' => ['leanMedia' => ['url' => 'http://lean-media.test', 'widths' => []]]],
        'SYS' => ['caching' => ['cacheConfigurations' => ['pages' => ['backend' => Typo3DatabaseBackend::class]]]],
    ];

    /**
     * Addresses the crawler has rendered
     *
     * @var list<string>
     */
    private array $rendered = [];

    /**
     * What happens while the crawler renders a page
     *
     * @var (Closure(string): void)|null
     */
    private ?Closure $meanwhile = null;

    /**
     * A website with an image on the home page, which links to the legal notice and to a page that is missing
     *
     * @return void
     *
     * @throws Throwable If the instance of TYPO3 fails
     */
    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/Pages.csv');
        $this->importCSVDataSet(__DIR__ . '/Fixtures/BackendUsers.csv');
        $this->get(CacheManager::class)->flushCaches();
        $storages = $this->get(StorageRepository::class);
        $storages->createLocalStorage('fileadmin', 'fileadmin/', 'relative', '', true);
        $image = imagecreatetruecolor(80, 60);
        self::assertNotFalse($image);
        imagepng($image, $this->instancePath . '/fileadmin/photo.png');
        $file = $storages->findByUid(1)?->getFile('/photo.png');
        self::assertNotNull($file);
        $this->get(ConnectionPool::class)->getConnectionForTable(MediaRepository::TABLE)
            ->truncate(MediaRepository::TABLE);

        $sites = $this->instancePath . '/typo3conf/sites/example';
        GeneralUtility::mkdir_deep($sites);
        file_put_contents($sites . '/config.yaml', <<<'YAML'
            rootPageId: 1
            base: 'https://example.org/'
            languages:
              - title: English
                languageId: 0
                base: /
                locale: en_US.UTF-8
            YAML);
        file_put_contents($sites . '/setup.typoscript', implode("\n", [
            'page = PAGE',
            'page.10 = FLUIDTEMPLATE',
            'page.10.template = TEXT',
            'page.10.template.value = <a href="/legal-notice#top">Legal notice</a><a href="/missing">Missing</a>'
                . '<base:picture image="{images.0}" srcset="40w" sizes="10vw" alt="" />',
            'page.10.dataProcessing.10 = files',
            'page.10.dataProcessing.10.files = ' . $file->getUid(),
            'page.10.dataProcessing.10.as = images',
        ]));
    }

    /**
     * Forget the request of the last page
     *
     * @return void
     */
    #[Override]
    protected function tearDown(): void
    {
        unset($GLOBALS['TYPO3_REQUEST'], $GLOBALS['LANG'], $GLOBALS['BE_USER']);
        parent::tearDown();
    }

    /**
     * Render a page in this process, in place of the console
     *
     * @param integer $uid Identifier of the page
     *
     * @return Process
     *
     * @throws Throwable If the instance of TYPO3 fails
     */
    #[Override]
    public function start(int $uid): Process
    {
        $url = $this->get(PageRegister::class)->page($uid)['url'] ?? '';
        $this->rendered[] = $url;
        if ($this->meanwhile instanceof Closure) {
            ($this->meanwhile)($url);
        }

        new PageCollector($this->get(PageRegister::class), $this)->collect($uid);
        $process = new Process(['true']);
        $process->start();

        return $process;
    }

    /**
     * The frontend of TYPO3, with the context the testing framework expects in a request
     *
     * @param ServerRequestInterface $request Request of the crawler
     *
     * @return ResponseInterface
     *
     * @throws Throwable If the instance of TYPO3 fails
     */
    #[Override]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return $this->get(Application::class)->handle(
            $request->withAttribute('typo3.testing.context', new InternalRequestContext()),
        );
    }

    /**
     * The crawler follows the links and requests the media, without files of TYPO3 and without the cache of the
     * pages; a second run and one after the caches were emptied find nothing to do
     *
     * @return void
     *
     * @throws Throwable If the instance of TYPO3 fails
     */
    #[Test]
    public function everyPageIsCheckedOnce(): void
    {
        $this->crawl();
        self::assertSame(
            [
                'https://example.org/',
                'https://example.org/legal-notice',
                'https://example.org/missing',
                'https://example.org/sitemap.xml',
            ],
            $this->sorted(),
        );
        self::assertSame(['checked' => 2, 'open' => 0, 'failed' => 0], $this->get(MediaOverview::class)->pages());
        self::assertSame(1, $this->get(MediaOverview::class)->media()['open']);
        self::assertSame(0, $this->rows('sys_file_processedfile'));
        self::assertSame(0, $this->rows('cache_pages'));

        $this->get(CacheManager::class)->flushCaches();
        $this->crawl();
        self::assertSame([], $this->rendered);
    }

    /**
     * A changed content opens its page and the sitemaps, and no other page
     *
     * @return void
     *
     * @throws Throwable If the instance of TYPO3 fails
     */
    #[Test]
    public function changesOpenTheirPages(): void
    {
        $this->crawl();
        $user = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($user);
        $handler = $this->get(DataHandler::class);
        $handler->start(['tt_content' => ['NEW1' => ['pid' => 2, 'header' => 'Imprint']]], []);
        $handler->process_datamap();
        self::assertSame([], $handler->errorLog);

        $this->crawl();
        self::assertContains('https://example.org/legal-notice', $this->rendered);
        self::assertNotContains('https://example.org/', $this->rendered);
    }

    /**
     * A change while the crawler renders a page keeps the page open for the next run
     *
     * @return void
     *
     * @throws Throwable If the instance of TYPO3 fails
     */
    #[Test]
    public function changesDuringTheCheckAreNotLost(): void
    {
        $this->crawl();
        $register = $this->get(PageRegister::class);
        $register->open(['pageId_2']);
        $this->meanwhile = static function (string $url) use ($register): void {
            if (!str_ends_with($url, '/legal-notice')) {
                return;
            }

            $register->open(['pageId_2']);
        };
        // The change comes before the page is read, so this check counts
        $this->crawl();
        self::assertSame(0, $register->counts()['open']);

        $this->meanwhile = null;
        $register->open(['pageId_2']);
        $uid = $register->due()[0] ?? 0;
        $page = $register->page($uid);
        self::assertNotNull($page);
        $register->open(['pageId_2']);
        $register->save($uid, $page['revision'], 'checked', ['pageId_2']);
        self::assertSame([$uid], $register->due());
    }

    /**
     * Another version of the website checks every page again
     *
     * @return void
     *
     * @throws Throwable If the instance of TYPO3 fails
     */
    #[Test]
    public function anotherVersionChecksEveryPage(): void
    {
        $this->crawl();
        $configuration = $GLOBALS['TYPO3_CONF_VARS'] ?? null;
        $GLOBALS['TYPO3_CONF_VARS'] = array_replace_recursive(
            \is_array($configuration) ? $configuration : [],
            ['EXTCONF' => ['tw_base' => ['leanMedia' => ['build' => 'next']]]],
        );
        $register = new PageRegister($this->get(ConnectionPool::class), new MediaConfiguration());

        self::assertCount(4, $register->due());
        self::assertSame(2, $register->counts()['open']);
    }

    /**
     * A page a visitor sees joins the register, without parameters TYPO3 does not know; a page with arguments does not
     *
     * @return void
     *
     * @throws Throwable If the instance of TYPO3 fails
     */
    #[Test]
    public function pagesOfVisitorsJoinTheRegister(): void
    {
        $this->executeFrontendSubRequest(new InternalRequest('https://example.org/legal-notice?utm_source=mail'));
        $hash = $this->get(CacheHashCalculator::class)->generateForParameters('&id=2&key=secret');
        $this->executeFrontendSubRequest(
            new InternalRequest('https://example.org/legal-notice?key=secret&cHash=' . $hash),
        );
        $register = $this->get(PageRegister::class);

        self::assertCount(1, $register->due());
        self::assertSame('https://example.org/legal-notice', $register->page($register->due()[0])['url'] ?? '');
    }

    /**
     * After the cause of a failure is gone, the command requests everything again, also what only a page asks for
     *
     * @return void
     *
     * @throws Throwable If the instance of TYPO3 fails
     */
    #[Test]
    public function failedMediaOfAPageAreRequestedAgain(): void
    {
        $this->crawl();
        $this->get(MediaRepository::class)->update($this->medium(), ['state' => 'failed']);
        self::assertSame(0, new CommandTester($this->get(SubmitMediaCommand::class))->execute(['--retry' => true]));
        $this->crawl();

        // The template shows the image on both pages; the missing page and the sitemap stay as they are
        self::assertSame(['https://example.org/', 'https://example.org/legal-notice'], $this->sorted());
        self::assertSame(['done' => 0, 'open' => 2, 'failed' => 0], $this->get(MediaOverview::class)->media());
    }

    /**
     * The module names what is going on: pages to check, media in progress, a service that does not answer
     *
     * @return void
     *
     * @throws Throwable If the instance of TYPO3 fails
     */
    #[Test]
    public function moduleShowsTheState(): void
    {
        self::assertStringContainsString('The pages are being checked', $this->module());

        $this->crawl();
        $page = $this->module();
        self::assertStringContainsString('lean-media is at work', $page);
        self::assertStringContainsString('there is no estimate', $page);

        $repository = $this->get(MediaRepository::class);
        $connection = $this->get(ConnectionPool::class)->getConnectionForTable(MediaRepository::TABLE);
        $done = ['file' => 1, 'request' => 'other', 'state' => 'done', 'tstamp' => time() - 600];
        $connection->insert(MediaRepository::TABLE, $done);
        self::assertStringContainsString('About 0 h 10 min left', $this->module());

        $repository->update($this->medium(), ['state' => 'done']);
        self::assertStringContainsString('Everything is ready', $this->module());

        $repository->update($this->medium(), ['state' => 'failed', 'error' => 'The file is <broken>']);
        $page = $this->module();
        self::assertStringContainsString('Done, with failures', $page);
        self::assertStringContainsString('The file is &lt;broken&gt;', $page);

        self::assertStringContainsString('lean-media does not work', $this->module(false));
    }

    /**
     * Run the crawler
     *
     * @return void
     *
     * @throws Throwable If the instance of TYPO3 fails
     */
    private function crawl(): void
    {
        $this->rendered = [];
        $command = new CommandTester(new CrawlMediaCommand(
            new MediaConfiguration(),
            $this->get(PageRegister::class),
            $this,
            $this->get(SiteFinder::class),
            $this->get(LockFactory::class),
            new NullLogger(),
        ));
        self::assertSame(0, $command->execute([]));
    }

    /**
     * The rendered addresses in their order of the alphabet
     *
     * @return list<string>
     */
    private function sorted(): array
    {
        $urls = $this->rendered;
        sort($urls);

        return $urls;
    }

    /**
     * Number of rows in a table
     *
     * @param string $table Table
     *
     * @return integer
     *
     * @throws Throwable If the database fails
     */
    private function rows(string $table): int
    {
        return $this->get(ConnectionPool::class)->getConnectionForTable($table)->count('*', $table, []);
    }

    /**
     * Identifier of the medium of the home page
     *
     * @return integer
     *
     * @throws Throwable If the database fails
     */
    private function medium(): int
    {
        $uid = $this->get(ConnectionPool::class)->getConnectionForTable(MediaRepository::TABLE)
            ->select(['uid'], MediaRepository::TABLE, [], [], ['uid' => 'ASC'])->fetchOne();

        return is_numeric($uid) ? (int) $uid : 0;
    }

    /**
     * The markup of the module
     *
     * @param boolean $answers Whether lean-media answers
     *
     * @return string
     *
     * @throws Throwable If the instance of TYPO3 fails
     */
    private function module(bool $answers = true): string
    {
        $configuration = $GLOBALS['TYPO3_CONF_VARS'] ?? null;
        $GLOBALS['TYPO3_CONF_VARS'] = array_replace_recursive(
            \is_array($configuration) ? $configuration : [],
            ['HTTP' => ['handler' => HandlerStack::create(new MockHandler([
                $answers
                    ? new Response(200, [], '{"ok":true}')
                    : new ConnectException('No connection', new Request('GET', 'http://lean-media.test/health')),
            ]))]],
        );
        $user = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($user);
        $request = new ServerRequest('https://example.org/typo3/module/media/optimization', 'GET')
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withAttribute('route', new Route('/module/media/optimization', ['packageName' => 'tollwerk/tw-base']));
        $request = $request->withAttribute('normalizedParams', NormalizedParams::createFromRequest($request));
        $GLOBALS['TYPO3_REQUEST'] = $request;

        return (string) $this->get(MediaController::class)->index($request)->getBody();
    }
}
