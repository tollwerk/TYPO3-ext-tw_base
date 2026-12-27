<?php

/**
 * Returns the address of a whole image without its metadata
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */

declare(strict_types=1);

namespace Tollwerk\TwBase\ViewHelpers\Picture;

use Override;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;
use Tollwerk\TwBase\Picture\WholePicture;
use Tollwerk\TwBase\ViewHelpers\TypedArguments;
use TYPO3\CMS\Core\Resource\FileInterface;
use TYPO3\CMS\Extbase\Domain\Model\FileReference as ExtbaseFileReference;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;

/**
 * Returns the address of a whole image without its metadata
 *
 * For structured data: {base:picture.whole(image: image)}. The address is absolute and never that of the original; see
 * WholePicture.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */
final class WholeViewHelper extends AbstractViewHelper
{
    use TypedArguments;

    /**
     * Constructor
     *
     * @param WholePicture $whole Addresses of whole images
     */
    public function __construct(private readonly WholePicture $whole) {}

    /**
     * Register the arguments
     *
     * @return void
     */
    #[Override]
    public function initializeArguments(): void
    {
        $this->registerArgument('image', FileInterface::class . '|' . ExtbaseFileReference::class, 'Image', true);
    }

    /**
     * Return the address
     *
     * @return string Address, or an empty string if the image has none but that of the original
     *
     * @throws RuntimeException If the storage of the file cannot be found
     */
    #[Override]
    public function render(): string
    {
        $image = $this->arguments['image'] ?? null;
        $image = $image instanceof ExtbaseFileReference ? $image->getOriginalResource() : $image;
        $request = $this->request();

        return $image instanceof FileInterface && $request instanceof ServerRequestInterface
            ? $this->whole->uri($image, $request)
            : '';
    }
}
