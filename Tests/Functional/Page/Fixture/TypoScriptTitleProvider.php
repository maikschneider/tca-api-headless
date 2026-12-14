<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Page\Fixture;

use TYPO3\CMS\Core\PageTitle\AbstractPageTitleProvider;
use TYPO3\CMS\Core\TypoScript\FrontendTypoScript;

/**
 * Reads TypoScript like a provider that relies on the frontend renderer.
 */
final class TypoScriptTitleProvider extends AbstractPageTitleProvider
{
    public function getTitle(): string
    {
        /** @var FrontendTypoScript $typoScript */
        $typoScript = $this->request->getAttribute('frontend.typoscript');

        return (string)($typoScript->getConfigArray()['pageTitle'] ?? '');
    }
}
