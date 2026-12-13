<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Sitemap;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * A sitemap of the records of a TCA API resource, next to the pages sitemap,
 * on every site that serves the resource. The records are read like the
 * resource reads them (storage pages, visibility, user groups), in the request
 * language as they are, like EXT:seo's records sitemap; each with the URL of a
 * property of the resource, typically one processed by RouteProcessor.
 */
#[AutoconfigureTag(RecordSitemap::TAG)]
interface RecordSitemap
{
    public const TAG = 'tca_api_headless.record_sitemap';

    /**
     * The name of the sitemap: letters, digits, "-" and "_", e.g. "events".
     */
    public function key(): string;

    /**
     * The TCA API resource whose records the sitemap lists.
     */
    public function resource(): string;

    /**
     * The property of a serialized record that holds its absolute URL; records
     * without one are left out.
     */
    public function urlProperty(): string;
}
