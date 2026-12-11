<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Plugin;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Describes a plugin content type whose output a frontend builds from data
 * resources: the plugin is never executed. Its placement is a content element
 * like any other; the path lookup sends the route arguments of the plugin's
 * namespace that the plugin allows, so a detail page knows its record.
 *
 * Each argument has a type:
 *
 * - string, integer: the value, optionally limited to a list of values
 * - record: the uid of a record of a TCA API resource with a show endpoint,
 *   sent as a reference {@type, @id, uid} to fetch it there
 */
#[AutoconfigureTag(DomainPlugin::TAG)]
interface DomainPlugin
{
    public const TAG = 'tca_api_headless.domain_plugin';

    /**
     * The content type (CType) of the plugin, e.g. "news_pi1".
     */
    public function contentType(): string;

    /**
     * The namespace of the plugin's arguments, e.g. "tx_news_pi1".
     */
    public function argumentNamespace(): string;

    /**
     * Route arguments by name, each with "type" and optionally "values"
     * (string, integer) or "resource" (record).
     *
     * @return array<array-key, array<string, mixed>>
     */
    public function arguments(): array;
}
