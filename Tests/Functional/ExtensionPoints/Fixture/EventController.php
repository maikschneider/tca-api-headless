<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\ExtensionPoints\Fixture;

use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Extbase\Mvc\Controller\ActionController;

/**
 * The Extbase controller of the calendar plugins, which a headless site never
 * executes: its frontend reads the events from the calendar_events resource.
 */
final class EventController extends ActionController
{
    public function listAction(int $currentPage = 1): ResponseInterface
    {
        return $this->htmlResponse('Events, page ' . $currentPage);
    }

    public function showAction(int $event): ResponseInterface
    {
        return $this->htmlResponse('Event ' . $event);
    }
}
