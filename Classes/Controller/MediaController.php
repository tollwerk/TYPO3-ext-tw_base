<?php

/**
 * Backend module with the state of lean-media and of the crawler
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://github.com/tollwerk/TYPO3-ext-tw_base
 */

declare(strict_types=1);

namespace Tollwerk\TwBase\Controller;

use Doctrine\DBAL\Exception as DatabaseException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Tollwerk\TwBase\Media\MediaOverview;
use TYPO3\CMS\Backend\Attribute\AsController;
use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;

/**
 * Backend module with the state of lean-media and of the crawler
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://github.com/tollwerk/TYPO3-ext-tw_base
 */
#[AsController]
final readonly class MediaController
{
    /**
     * Most failed media and most failed pages in the lists
     *
     * @var integer
     */
    private const int FAILED = 50;

    /**
     * Number of media in the list of those done last
     *
     * @var integer
     */
    private const int DONE = 5;

    /**
     * Constructor
     *
     * @param ModuleTemplateFactory $templates Module templates
     * @param MediaOverview         $overview  State of lean-media and of the crawler
     */
    public function __construct(private ModuleTemplateFactory $templates, private MediaOverview $overview) {}

    /**
     * Show the state
     *
     * @param ServerRequestInterface $request Request
     *
     * @return ResponseInterface
     *
     * @throws DatabaseException If the database fails
     */
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $view = $this->templates->create($request);
        $view->assign('enabled', $this->overview->isEnabled());
        if ($this->overview->isEnabled()) {
            $media = $this->overview->media();
            $pages = $this->overview->pages();
            $problem = $this->overview->problem();
            $minutes = $this->overview->remainingMinutes();
            $status = match (true) {
                $problem !== '' => 'problem',
                $media['open'] > 0 => 'working',
                ($pages['open'] > 0) || ($pages['checked'] === 0) => 'checking',
                ($media['failed'] > 0) || ($pages['failed'] > 0) => 'failed',
                default => 'ready',
            };
            $view->assignMultiple([
                'problem' => $problem,
                'obstacle' => ($problem === '') ? $this->overview->obstacle() : '',
                'status' => $status,
                'severity' => match ($status) {
                    'problem' => ContextualFeedbackSeverity::ERROR,
                    'failed' => ContextualFeedbackSeverity::WARNING,
                    'ready' => ContextualFeedbackSeverity::OK,
                    default => ContextualFeedbackSeverity::INFO,
                },
                'media' => $media,
                'mediaTotal' => array_sum($media),
                'pages' => $pages,
                'pagesTotal' => array_sum($pages),
                'remaining' => ($minutes === null) ? null : [intdiv($minutes, 60), $minutes % 60],
                'latest' => $this->overview->latest('done', self::DONE),
                'failed' => $this->overview->latest('failed', self::FAILED),
                'failedPages' => $this->overview->failedPages(self::FAILED),
            ]);
        }

        return $view->renderResponse('Media/Index');
    }
}
