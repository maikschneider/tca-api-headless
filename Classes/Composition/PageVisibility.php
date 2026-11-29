<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Composition;

use TYPO3\CMS\Core\Context\Context;

/**
 * The frontend's visibility of a page row as RootlineUtility returns it,
 * which contains hidden and scheduled pages and ignores frontend user groups.
 */
final readonly class PageVisibility
{
    public function __construct(
        private Context $context,
        private FrontendGroups $frontendGroups,
    ) {
    }

    /**
     * @param array<string, mixed> $page
     */
    public function isVisible(array $page): bool
    {
        return $this->isGranted($page) && $this->isPublished($page);
    }

    /**
     * @param array<string, mixed> $page
     */
    public function isGranted(array $page): bool
    {
        return $this->frontendGroups->grant($page['fe_group'] ?? '');
    }

    /**
     * @param array<string, mixed> $page
     */
    public function isPublished(array $page): bool
    {
        $now = (int)$this->context->getPropertyFromAspect('date', 'timestamp');
        $starttime = (int)($page['starttime'] ?? 0);
        $endtime = (int)($page['endtime'] ?? 0);

        return !($page['hidden'] ?? false) && $starttime <= $now && ($endtime === 0 || $endtime > $now);
    }
}
