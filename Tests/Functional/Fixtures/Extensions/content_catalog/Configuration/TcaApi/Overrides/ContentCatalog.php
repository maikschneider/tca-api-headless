<?php

declare(strict_types=1);

use MaikSchneider\TcaApiHeadless\Tests\Functional\Content\Fixture\TagListProcessor;

// A project's own content types in the catalog: a site delivers them once its
// tca_api_headless.contentTypes lists them.
$GLOBALS['TCA_API']['headless_content']['general']['recordTypes']['include'][] = 'catalog_teaser';
$GLOBALS['TCA_API']['headless_content']['general']['recordTypes']['include'][] = 'catalog_accordion';

$GLOBALS['TCA_API']['headless_content']['columns'] += [
    'tx_contentcatalog_tags' => ['groups' => ['list', 'show'], 'processor' => TagListProcessor::class],
    'tx_contentcatalog_categories' => ['groups' => ['list', 'show'], 'embed' => ['columns' => ['title']]],
    'tx_contentcatalog_items' => ['groups' => ['list', 'show'], 'embed' => ['columns' => ['title', 'bodytext']]],
];
