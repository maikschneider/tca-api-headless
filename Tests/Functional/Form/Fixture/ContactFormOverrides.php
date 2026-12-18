<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Form\Fixture;

use TYPO3\CMS\Form\Mvc\Persistence\Event\AfterFormDefinitionLoadedEvent;

/**
 * An override of the contact form's message label like the forms
 * documentation shows it, active only while a test enables it.
 */
final class ContactFormOverrides
{
    public static bool $enabled = false;

    public function __invoke(AfterFormDefinitionLoadedEvent $event): void
    {
        if (!self::$enabled || $event->getPersistenceIdentifier() !== 'EXT:forms_fixture/Resources/Private/Forms/contact.form.yaml') {
            return;
        }
        $definition = $event->getFormDefinition();
        $definition['renderables'][0]['renderables'][3]['renderables'][0]['label'] = 'Your message';
        $event->setFormDefinition($definition);
    }
}
