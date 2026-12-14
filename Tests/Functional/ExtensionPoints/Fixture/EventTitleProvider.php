<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\ExtensionPoints\Fixture;

use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\FrontendRestrictionContainer;
use TYPO3\CMS\Core\Domain\Repository\PageRepository;
use TYPO3\CMS\Core\PageTitle\AbstractPageTitleProvider;
use TYPO3\CMS\Core\Routing\PageArguments;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * The title of an event detail URL: the event of the route, read like the
 * frontend reads it (visible to the visitor, in the request language). Without
 * such an event the next provider decides.
 */
final class EventTitleProvider extends AbstractPageTitleProvider
{
    public function __construct(private readonly ConnectionPool $connectionPool)
    {
    }

    public function getTitle(): string
    {
        $routing = $this->request->getAttribute('routing');
        $event = $routing instanceof PageArguments ? ($routing->getRouteArguments()['tx_headlesscalendar_eventdetail']['event'] ?? null) : null;
        if (!is_numeric($event)) {
            return '';
        }

        // Visible to the visitor like in the frontend: hidden, start, end and user groups.
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('tx_headlesscalendar_event');
        $queryBuilder->setRestrictions(GeneralUtility::makeInstance(FrontendRestrictionContainer::class));
        $row = $queryBuilder->select('*')
            ->from('tx_headlesscalendar_event')
            ->where($queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter((int)$event, Connection::PARAM_INT)))
            ->executeQuery()
            ->fetchAssociative();
        if ($row === false) {
            return '';
        }

        return (string)(GeneralUtility::makeInstance(PageRepository::class)->getLanguageOverlay('tx_headlesscalendar_event', $row)['title'] ?? '');
    }
}
