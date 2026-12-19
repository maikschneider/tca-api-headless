<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Form\Fixture;

use TYPO3\CMS\Form\Mvc\Persistence\Event\AfterFormDefinitionLoadedEvent;

/**
 * An override of the overrides probe's email label, active wherever the
 * forms fixture is installed, for the reference consumers.
 */
final class OverridesFormDefinition
{
    public function __invoke(AfterFormDefinitionLoadedEvent $event): void
    {
        if ($event->getPersistenceIdentifier() !== 'EXT:forms_fixture/Resources/Private/Forms/probe-overrides.form.yaml') {
            return;
        }
        $definition = $event->getFormDefinition();
        $definition['renderables'][0]['renderables'][1]['label'] = 'Email address';
        $event->setFormDefinition($definition);
    }
}
