<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\EventListener;

use MaikSchneider\TcaApi\Event\AfterOperationEvent;
use MaikSchneider\TcaApiHeadless\Composition\PageDelivery;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Context\LanguageAspectFactory;
use TYPO3\CMS\Core\Domain\Repository\PageRepository;
use TYPO3\CMS\Core\Error\Http\PageNotFoundException;
use TYPO3\CMS\Core\Exception\Page\RootLineException;
use TYPO3\CMS\Core\Information\Typo3Version;
use TYPO3\CMS\Core\Routing\RouterInterface;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\RootlineUtility;

/**
 * Adds where a shortcut page leads to a headless_pages show response:
 * shortcut {uid, url}, resolved like the frontend resolves the page in the
 * request language before it redirects, or null when the requesting site
 * doesn't deliver the target. Other pages get no shortcut.
 */
#[AsEventListener('tca-api-headless/add-shortcut-target')]
final readonly class AddShortcutTarget
{
    public function __construct(
        private PageRepository $pageRepository,
        private PageDelivery $pageDelivery,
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
        if ($page === false || (int)$page['doktype'] !== PageRepository::DOKTYPE_SHORTCUT) {
            return;
        }
        $data['shortcut'] = $this->target($page, $event->getConfig()->recordTypes, $request, $site, $language);
        $event->setData($data);
    }

    /**
     * @param array<string, mixed> $page
     * @param list<string>|null $recordTypes the doktypes the page resource delivers
     * @return array{uid: int, url: string}|null
     */
    private function target(array $page, ?array $recordTypes, ServerRequestInterface $request, Site $site, SiteLanguage $language): ?array
    {
        try {
            // 13.4 resolves random subpages only on request, like its frontend does; 14.3 has no such mode
            // and takes a group check flag as second argument instead.
            $target = (new Typo3Version())->getMajorVersion() < 14
                ? $this->pageRepository->resolveShortcutPage($page, true)
                : $this->pageRepository->resolveShortcutPage($page);
        } catch (PageNotFoundException|RootLineException) {
            return null;
        } catch (\RuntimeException $exception) {
            // 13.4 reports shortcuts leading to each other with a plain runtime exception.
            if ($exception->getCode() !== 1294587212) {
                throw $exception;
            }
            return null;
        }
        $targetUid = (int)$target['uid'];
        if (($recordTypes !== null && !\in_array((string)$target['doktype'], $recordTypes, true))
            || !$this->pageRepository->isPageSuitableForLanguage($target, LanguageAspectFactory::createFromSiteLanguage($language))
            || !$this->pageDelivery->isDeliverable($targetUid, $request)
        ) {
            return null;
        }

        return [
            'uid' => $targetUid,
            // The router takes a page row in the request language as it is, without reading the page again.
            'url' => (string)$site->getRouter()->generateUri($target, ['_language' => $language], '', RouterInterface::ABSOLUTE_URL),
        ];
    }
}
