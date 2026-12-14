<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\DependencyInjection;

use MaikSchneider\TcaApiHeadless\PageTitle\PageTitleProviders;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\Compiler\ServiceLocatorTagPass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Hands the services tagged as page title provider, with the attributes of
 * their tags, to PageTitleProviders, which checks them when they are used.
 *
 * @internal
 */
final class PageTitleProviderPass implements CompilerPassInterface
{
    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition(PageTitleProviders::class)) {
            return;
        }

        $tags = [];
        $services = [];
        foreach ($container->findTaggedServiceIds(PageTitleProviders::TAG) as $service => $serviceTags) {
            foreach ($serviceTags as $attributes) {
                $tags[] = [
                    'service' => $service,
                    'identifier' => $attributes['identifier'] ?? null,
                    'before' => $attributes['before'] ?? null,
                    'after' => $attributes['after'] ?? null,
                ];
            }
            $services[$service] = new Reference($service);
        }

        $container->getDefinition(PageTitleProviders::class)
            ->setArgument('$providerLocator', ServiceLocatorTagPass::register($container, $services))
            ->setArgument('$tags', $tags);
    }
}
