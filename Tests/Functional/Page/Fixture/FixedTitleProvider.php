<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Page\Fixture;

use TYPO3\CMS\Core\PageTitle\AbstractPageTitleProvider;

final class FixedTitleProvider extends AbstractPageTitleProvider
{
    public function __construct(string $title)
    {
        $this->title = $title;
    }
}
