<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Content\Fixture;

use MaikSchneider\TcaApiHeadless\FlexForm\FlexFormMapping;

/**
 * Maps every FlexForm field of flexform_teaser except settings.internalNote.
 */
final class TeaserFlexForm implements FlexFormMapping
{
    public function contentType(): string
    {
        return 'flexform_teaser';
    }

    public function fields(): array
    {
        return [
            'title' => ['path' => 'settings.title', 'type' => 'string'],
            'limit' => ['path' => 'settings.limit', 'type' => 'integer'],
            'ratio' => ['path' => 'settings.ratio', 'type' => 'number'],
            'layout' => ['path' => 'settings.layout', 'type' => 'string', 'values' => ['cards', 'list']],
            'showDate' => ['path' => 'settings.showDate', 'type' => 'boolean'],
            'link' => ['path' => 'settings.link', 'type' => 'link'],
            'intro' => ['path' => 'settings.intro', 'type' => 'richText'],
            'image' => ['path' => 'settings.image', 'type' => 'files'],
        ];
    }
}
