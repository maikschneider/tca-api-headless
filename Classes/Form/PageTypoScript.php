<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Form;

use Psr\Http\Message\ServerRequestInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use TYPO3\CMS\Core\Cache\Frontend\PhpFrontend;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\TypoScript\FrontendTypoScript;
use TYPO3\CMS\Core\TypoScript\FrontendTypoScriptFactory;
use TYPO3\CMS\Core\TypoScript\IncludeTree\SysTemplateRepository;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\RootlineUtility;

/**
 * The frontend TypoScript of a page, as a page request computes it. API
 * requests are answered before the frontend computes it, but EXT:form of
 * TYPO3 13 reads its settings (plugin.tx_form) from there.
 *
 * @internal
 */
final readonly class PageTypoScript
{
    public function __construct(
        private FrontendTypoScriptFactory $frontendTypoScriptFactory,
        private SysTemplateRepository $sysTemplateRepository,
        #[Autowire(service: 'cache.typoscript')]
        private PhpFrontend $typoScriptCache,
    ) {
    }

    public function of(int $pageId, Site $site, ServerRequestInterface $request): FrontendTypoScript
    {
        // Deepest page first, as the frontend's rootline; templates are read up to a site that is a TypoScript root.
        $rootLine = GeneralUtility::makeInstance(RootlineUtility::class, $pageId)->get();
        $templateRootLine = [];
        foreach ($rootLine as $index => $page) {
            $templateRootLine[$index] = $page;
            if ($site->isTypoScriptRoot() && (int)$page['uid'] === $site->getRootPageId()) {
                break;
            }
        }
        $sysTemplateRows = $this->sysTemplateRepository->getSysTemplateRowsByRootline($templateRootLine, $request);

        // Like the frontend: the local rootline ends at the site root or the first template with "root".
        $templatesByPid = array_combine(array_column($sysTemplateRows, 'pid'), $sysTemplateRows);
        $localRootLine = [];
        foreach ($rootLine as $page) {
            array_unshift($localRootLine, $page);
            $uid = (int)$page['uid'];
            if (($uid === $site->getRootPageId() && $site->isTypoScriptRoot()) || (int)($templatesByPid[$uid]['root'] ?? 0) === 1) {
                break;
            }
        }
        $fullRootLine = $rootLine;
        ksort($fullRootLine);
        $conditionVariables = [
            'request' => $request,
            'pageId' => $pageId,
            'page' => reset($rootLine) ?: [],
            'fullRootLine' => $fullRootLine,
            'localRootLine' => $localRootLine,
            'site' => $site,
            'siteLanguage' => $request->getAttribute('language'),
        ];

        $typoScript = $this->frontendTypoScriptFactory->createSettingsAndSetupConditions($site, $sysTemplateRows, $conditionVariables, $this->typoScriptCache);

        return $this->frontendTypoScriptFactory->createSetupConfigOrFullSetup(true, $typoScript, $site, $sysTemplateRows, $conditionVariables, '0', $this->typoScriptCache, $request);
    }
}
