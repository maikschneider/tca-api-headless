<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\EventListener;

use MaikSchneider\TcaApi\Event\AfterOperationEvent;
use MaikSchneider\TcaApiHeadless\Composition\Breadcrumbs;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;

/**
 * Adds the breadcrumb trail to a headless_pages show response,
 * [{uid, title, nav_title, url, doktype}].
 *
 * @internal
 */
#[AsEventListener('tca-api-headless/add-breadcrumbs')]
final readonly class AddBreadcrumbs
{
    public function __construct(
        private Breadcrumbs $breadcrumbs,
    ) {
    }

    public function __invoke(AfterOperationEvent $event): void
    {
        $request = $event->getRequest();
        $site = $request->getAttribute('site');
        $language = $request->getAttribute('language');
        if ($event->getOperation() !== 'show' || $event->getConfig()->resourceName !== 'headless_pages' || !$site instanceof Site || !$language instanceof SiteLanguage) {
            return;
        }

        $data = $event->getData();
        $data['breadcrumbs'] = $this->breadcrumbs->trail((int)$data['uid'], $site, $language, $request);
        $event->setData($data);
    }
}
