<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\EventListener;

use MaikSchneider\TcaApi\Event\AfterOperationEvent;
use MaikSchneider\TcaApiHeadless\Cache\CacheDependencies;
use TYPO3\CMS\Core\Attribute\AsEventListener;

/**
 * Lets the cached list and show responses of the resources on headless sites
 * (the pages and own resources of other extensions) depend on the records they
 * embed, like composed content does.
 *
 * @internal
 */
#[AsEventListener('tca-api-headless/depend-on-embeds')]
final readonly class DependOnEmbeds
{
    public function __construct(
        private CacheDependencies $cacheDependencies,
    ) {
    }

    public function __invoke(AfterOperationEvent $event): void
    {
        $config = $event->getConfig();
        if (\in_array($event->getOperation(), ['list', 'show'], true) && $config->enabledSetting === 'tca_api_headless.enabled') {
            $this->cacheDependencies->dependOnEmbeds($config);
        }
    }
}
