<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\PageTitle;

use Psr\Container\ContainerInterface;
use TYPO3\CMS\Core\PageTitle\PageTitleProviderInterface;
use TYPO3\CMS\Core\Service\DependencyOrderingService;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * The page title providers of the API, in the order of their tags. TYPO3 orders
 * its providers only by TypoScript (config.pageTitleProviders), which the API
 * never parses: a provider counts once its service is tagged with
 * self::TAG and an "identifier", ordered by "before" and "after"
 * (comma-separated identifiers) like the TypoScript configuration.
 *
 * @internal
 */
final class PageTitleProviders
{
    public const TAG = 'tca_api_headless.page_title_provider';

    /** @var array<string, PageTitleProviderInterface>|null */
    private ?array $ordered = null;

    /**
     * @param ContainerInterface $providerLocator the tagged services, see PageTitleProviderPass
     * @param list<array{service: string, identifier: mixed, before: mixed, after: mixed}> $tags
     */
    public function __construct(
        private readonly ContainerInterface $providerLocator,
        private readonly DependencyOrderingService $dependencyOrderingService,
        private readonly array $tags = [],
    ) {
    }

    /**
     * @return array<string, PageTitleProviderInterface> by identifier, first one first
     * @throws \InvalidArgumentException when a provider is misconfigured
     */
    public function ordered(): array
    {
        return $this->ordered ??= $this->order();
    }

    /**
     * @return array<string, PageTitleProviderInterface>
     */
    private function order(): array
    {
        $configuration = [];
        foreach ($this->tags as $tag) {
            $fail = static fn (string $problem): \InvalidArgumentException => new \InvalidArgumentException(
                \sprintf('Page title provider service "%s": %s', $tag['service'], $problem),
                1797100001,
            );
            $identifier = $tag['identifier'];
            if (!\is_string($identifier) || $identifier === '') {
                throw $fail(\sprintf('its tag "%s" needs an "identifier".', self::TAG));
            }
            if (isset($configuration[$identifier])) {
                throw $fail(\sprintf('the identifier "%s" belongs to service "%s" already.', $identifier, $configuration[$identifier]['service']));
            }
            foreach (['before', 'after'] as $key) {
                if ($tag[$key] !== null && !\is_string($tag[$key])) {
                    throw $fail(\sprintf('"%s" must be a comma-separated list of identifiers.', $key));
                }
            }
            $provider = $this->providerLocator->get($tag['service']);
            if (!$provider instanceof PageTitleProviderInterface) {
                throw $fail(\sprintf('it doesn\'t implement %s.', PageTitleProviderInterface::class));
            }
            $configuration[$identifier] = [
                'service' => $tag['service'],
                'provider' => $provider,
                'before' => GeneralUtility::trimExplode(',', (string)$tag['before'], true),
                'after' => GeneralUtility::trimExplode(',', (string)$tag['after'], true),
            ];
        }

        $ordered = [];
        foreach ($this->dependencyOrderingService->orderByDependencies($configuration) as $identifier => $entry) {
            $ordered[(string)$identifier] = $entry['provider'];
        }

        return $ordered;
    }
}
