<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\EventListener;

use MaikSchneider\TcaApi\Event\AfterOperationEvent;
use MaikSchneider\TcaApiHeadless\Routing\PageTargets;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\RootlineUtility;

/**
 * Adds where a link page or shortcut leads to a headless_pages show response:
 * target {uid, url} or null, see PageTargets. Other pages get no target.
 *
 * @internal
 */
#[AsEventListener('tca-api-headless/add-page-target')]
final readonly class AddPageTarget
{
    public function __construct(
        private PageTargets $pageTargets,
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
        // The rootline the page handler has read starts with the page in the request language.
        $rootline = GeneralUtility::makeInstance(RootlineUtility::class, (int)$data['uid'])->get();
        $page = reset($rootline);
        if ($page === false || !PageTargets::leadsElsewhere($page)) {
            return;
        }
        $data['target'] = $this->pageTargets->resolve([$page], $event->getConfig()->recordTypes, $request, $site, $language)[(int)$page['uid']] ?? null;
        $event->setData($data);
    }
}
