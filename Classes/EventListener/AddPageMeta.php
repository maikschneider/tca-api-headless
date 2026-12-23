<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\EventListener;

use MaikSchneider\TcaApi\Event\AfterOperationEvent;
use MaikSchneider\TcaApiHeadless\Composition\Breadcrumbs;
use MaikSchneider\TcaApiHeadless\Composition\LanguageVersions;
use MaikSchneider\TcaApiHeadless\PageTitle\PageTitle;
use MaikSchneider\TcaApiHeadless\Routing\FrontendBase;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;

/**
 * Adds the resolved title, robots, canonical URL, a schema.org WebPage with
 * its website and breadcrumbs, the hreflang alternates and the Twitter card
 * to a headless_pages show response.
 *
 * @internal
 */
#[AsEventListener('tca-api-headless/add-page-meta')]
final readonly class AddPageMeta
{
    public function __construct(
        private LanguageVersions $languageVersions,
        private FrontendBase $frontendBase,
        private PageTitle $pageTitle,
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
        $noIndex = (bool)($data['no_index'] ?? false);
        $url = $this->frontendBase->pageUrl((int)$data['uid'], $site, $language, $request);
        // As in EXT:seo, a page that must not be indexed gets no canonical URL.
        $canonical = $noIndex ? null : $this->httpUrl($data['canonical_link']['href'] ?? null) ?? $url;

        $title = $this->pageTitle->of((int)$data['uid'], $request);

        $schema = [
            '@context' => 'https://schema.org',
            '@type' => 'WebPage',
            'url' => $canonical ?? $url,
            'name' => $title['page'],
            'inLanguage' => $language->getHreflang(),
        ];
        if (($data['description'] ?? '') !== '') {
            $schema['description'] = (string)$data['description'];
        }
        $schema['isPartOf'] = $this->webSite($site, $language, $request);
        $schema['breadcrumb'] = $this->breadcrumbList($this->breadcrumbs->trail((int)$data['uid'], $site, $language, $request));

        $data['meta'] = [
            'title' => $title,
            'robots' => ($noIndex ? 'noindex' : 'index') . ',' . (($data['no_follow'] ?? false) ? 'nofollow' : 'follow'),
            'canonical' => $canonical,
            'schema' => $schema,
            // As in EXT:seo, a page that must not be indexed gets no hreflang alternates.
            'alternates' => $noIndex ? [] : $this->languageVersions->alternates((int)$data['uid'], $site, $request),
            'twitter' => $this->twitterCard($data),
        ];
        $event->setData($data);
    }

    /**
     * The Twitter card tags EXT:seo renders: the twitter_* fields that are
     * set and, without twitter_card, a summary card once the page renders
     * any Open Graph or Twitter tag.
     *
     * @param array<string, mixed> $data
     * @return array{card: ?string, title: ?string, description: ?string, images: list<array{url: string, alt: ?string}>}
     */
    private function twitterCard(array $data): array
    {
        $images = [];
        foreach ($data['twitter_image'] ?? [] as $image) {
            if (is_string($image['publicUrl'] ?? null)) {
                $images[] = ['url' => $image['publicUrl'], 'alt' => ($image['metadata']['alternative'] ?? null) ?: null];
            }
        }
        $title = (string)($data['twitter_title'] ?? '') ?: null;
        $description = (string)($data['twitter_description'] ?? '') ?: null;
        $tagged = $title !== null || $description !== null || $images !== []
            || ($data['og_title'] ?? '') || ($data['og_description'] ?? '') || ($data['og_image'] ?? []) !== [];

        return [
            'card' => (string)($data['twitter_card'] ?? '') ?: ($tagged ? 'summary' : null),
            'title' => $title,
            'description' => $description,
            'images' => $images,
        ];
    }

    /**
     * @return array{'@type': 'WebSite', url: string, name?: string, inLanguage: string}
     */
    private function webSite(Site $site, SiteLanguage $language, ServerRequestInterface $request): array
    {
        $webSite = ['@type' => 'WebSite', 'url' => $this->frontendBase->languageBase($site, $language, $request)];
        $name = PageTitle::websiteTitle($site, $language);
        if ($name !== '') {
            $webSite['name'] = $name;
        }
        $webSite['inLanguage'] = $language->getHreflang();

        return $webSite;
    }

    /**
     * The breadcrumbs as a schema.org BreadcrumbList.
     *
     * @param list<array{title: string, nav_title: string, url: string}> $trail
     * @return array{'@type': 'BreadcrumbList', itemListElement: list<array{'@type': 'ListItem', position: int, name: string, item: string}>}
     */
    private function breadcrumbList(array $trail): array
    {
        $items = [];
        foreach ($trail as $index => $page) {
            $items[] = [
                '@type' => 'ListItem',
                'position' => $index + 1,
                'name' => $page['nav_title'] !== '' ? $page['nav_title'] : $page['title'],
                'item' => $page['url'],
            ];
        }

        return ['@type' => 'BreadcrumbList', 'itemListElement' => $items];
    }

    /**
     * The resolved canonical_link if it is a web URL; a mail, phone or record
     * link, or a page unavailable in the request language, is none.
     */
    private function httpUrl(mixed $link): ?string
    {
        return is_string($link) && preg_match('#^https?://#i', $link) === 1 ? $link : null;
    }
}
