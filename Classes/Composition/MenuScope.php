<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Composition;

use MaikSchneider\TcaApi\Configuration\ApiDefinition;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;

/**
 * What the menus of a page are read for, see ContentMenus.
 *
 * @internal
 */
final readonly class MenuScope
{
    /**
     * @param ApiDefinition $navigation pages are read like the navigation
     * @param ApiDefinition $content content elements of any type, read like the catalog
     * @param int $pageUid the page the menus are shown on
     * @param int|null $contentLanguageId the language of free mode the page's content is read in, null when content is overlaid
     */
    public function __construct(
        public ServerRequestInterface $request,
        public Site $site,
        public SiteLanguage $language,
        public ApiDefinition $navigation,
        public ApiDefinition $content,
        public int $pageUid,
        public ?int $contentLanguageId,
    ) {
    }
}
