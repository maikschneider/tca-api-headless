<?php

declare(strict_types=1);

use MaikSchneider\TcaApi\Serializer\FileProcessing\FileProcessor;
use MaikSchneider\TcaApiHeadless\Processing\BodytextProcessor;
use MaikSchneider\TcaApiHeadless\Processing\FlexFormProcessor;
use MaikSchneider\TcaApiHeadless\Processing\ImageDimensionProcessor;
use MaikSchneider\TcaApiHeadless\Processing\LinkProcessor;
use MaikSchneider\TcaApiHeadless\Processing\ResponsiveImageProcessor;

// Content is only read as part of a composed page, so it has no endpoint of its own.
return [
    'general' => [
        'table' => 'tt_content',
        'resourceName' => 'headless_content',
        'resourceType' => 'HeadlessContent',
        'operations' => [],
        'recordTypes' => [
            'include' => [
                'text', 'textmedia', 'textpic', 'image', 'header', 'bullets', 'table', 'uploads', 'html', 'shortcut',
                'menu_abstract', 'menu_categorized_content', 'menu_categorized_pages', 'menu_pages', 'menu_recently_updated', 'menu_related_pages',
                'menu_section', 'menu_section_pages', 'menu_sitemap', 'menu_sitemap_pages', 'menu_subpages',
            ],
            'typeColumns' => true,
        ],
        'enabledSetting' => 'tca_api_headless.enabled',
        'preview' => true,
    ],
    'columns' => [
        'CType' => ['groups' => ['list', 'show']],
        'header' => ['groups' => ['list', 'show']],
        'subheader' => ['groups' => ['list', 'show']],
        'header_layout' => ['groups' => ['list', 'show']],
        'header_position' => ['groups' => ['list', 'show']],
        'header_link' => ['groups' => ['list', 'show'], 'processor' => LinkProcessor::class],
        'layout' => ['groups' => ['list', 'show']],
        'frame_class' => ['groups' => ['list', 'show']],
        'space_before_class' => ['groups' => ['list', 'show']],
        'space_after_class' => ['groups' => ['list', 'show']],
        'bodytext' => ['groups' => ['list', 'show'], 'processor' => BodytextProcessor::class],
        'bullets_type' => ['groups' => ['list', 'show']],
        'table_caption' => ['groups' => ['list', 'show']],
        'table_class' => ['groups' => ['list', 'show']],
        'table_header_position' => ['groups' => ['list', 'show']],
        'image' => ['groups' => ['list', 'show'], 'processor' => ResponsiveImageProcessor::class],
        'assets' => ['groups' => ['list', 'show'], 'processor' => ResponsiveImageProcessor::class],
        'imageorient' => ['groups' => ['list', 'show']],
        'imagecols' => ['groups' => ['list', 'show']],
        'imagewidth' => ['groups' => ['list', 'show'], 'type' => 'integer', 'processor' => ImageDimensionProcessor::class],
        'imageheight' => ['groups' => ['list', 'show'], 'type' => 'integer', 'processor' => ImageDimensionProcessor::class],
        'imageborder' => ['groups' => ['list', 'show']],
        'image_zoom' => ['groups' => ['list', 'show']],
        'media' => ['groups' => ['list', 'show'], 'processor' => FileProcessor::class],
        'filelink_size' => ['groups' => ['list', 'show']],
        'uploads_description' => ['groups' => ['list', 'show']],
        'uploads_type' => ['groups' => ['list', 'show']],
        'target' => ['groups' => ['list', 'show']],
        'categories' => ['groups' => ['list', 'show'], 'embed' => ['depth' => 3]],
        // Only the values a FlexFormMapping of the content type names.
        'pi_flexform' => ['groups' => ['list', 'show'], 'processor' => FlexFormProcessor::class],
    ],
    'cache' => [
        'enabled' => true,
        'enabledSetting' => 'tca_api_headless.cache.enabled',
    ],
];
