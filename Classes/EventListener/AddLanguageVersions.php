<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\EventListener;

use MaikSchneider\TcaApi\Event\AfterOperationEvent;
use MaikSchneider\TcaApiHeadless\Composition\LanguageVersions;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;

/**
 * Adds the versions of a headless_pages show response in the site languages
 * for a language switcher: [{languageId, locale, hreflang, title, url,
 * available, active}].
 *
 * @internal
 */
#[AsEventListener('tca-api-headless/add-language-versions')]
final readonly class AddLanguageVersions
{
    public function __construct(
        private LanguageVersions $languageVersions,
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
        $data['languages'] = [];
        foreach ($this->languageVersions->of((int)$data['uid'], $site, $request) as $version) {
            $versionLanguage = $version['language'];
            $data['languages'][] = [
                'languageId' => $versionLanguage->getLanguageId(),
                'locale' => $versionLanguage->getLocale()->getName(),
                'hreflang' => $versionLanguage->getHreflang(),
                'title' => $versionLanguage->getTitle(),
                'url' => $version['url'],
                'available' => $version['url'] !== null,
                'active' => $versionLanguage->getLanguageId() === $language->getLanguageId(),
            ];
        }
        $event->setData($data);
    }
}
