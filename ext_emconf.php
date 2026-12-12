<?php

$EM_CONF[$_EXTKEY] = [
    'title' => 'TCA API Headless',
    'description' => 'Headless page delivery on top of TCA API: composed pages, typed content elements, navigation, SEO meta and forms as JSON, described by OpenAPI. In active development: breaking changes are possible until 1.0.0.',
    'category' => 'fe',
    'author' => 'Maik Schneider',
    'author_email' => 'schneider.maik@me.com',
    'state' => 'beta',
    'version' => '0.4.0',
    'constraints' => [
        'depends' => [
            'typo3' => '13.4.0-14.99.99',
            'backend' => '13.4.0-14.99.99',
            'frontend' => '13.4.0-14.99.99',
            'seo' => '13.4.0-14.99.99',
            'tca_api' => '2.4.0-2.99.99',
        ],
        'conflicts' => [],
        'suggests' => [
            'container' => '4.1.0-4.99.99',
            'felogin' => '13.4.10-14.99.99',
            'form' => '13.4.0-14.99.99',
            'indexed_search' => '13.4.0-14.99.99',
            'redirects' => '13.4.0-14.99.99',
        ],
    ],
];
