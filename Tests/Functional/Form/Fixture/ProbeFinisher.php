<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Form\Fixture;

use MaikSchneider\TcaApiHeadless\Form\ExtFormInteractionAdapter;
use MaikSchneider\TcaApiHeadless\Form\InteractionStore;
use TYPO3\CMS\Form\Domain\Finishers\AbstractFinisher;

/**
 * Finisher "Probe" of the test forms: cancels the chain, fails unexpectedly,
 * lets the reaper end the run it is part of, or holds it at a barrier, as
 * its option "mode" says.
 */
final class ProbeFinisher extends AbstractFinisher
{
    private ExtFormInteractionAdapter $adapter;

    public function injectAdapter(ExtFormInteractionAdapter $adapter): void
    {
        $this->adapter = $adapter;
    }

    protected function executeInternal(): ?string
    {
        switch ($this->parseOption('mode')) {
            case 'cancel':
                $this->finisherContext->cancel();
                break;
            case 'cancelResultException':
                $this->finisherContext->cancel();
                $this->finisherContext->getFinisherVariableProvider()->add($this->shortFinisherIdentifier, 'failResult', true);
                break;
            case 'runtimeException':
                // Like a mail transport error that names the address it failed for.
                throw new \RuntimeException('The probe finisher failed for ' . ($this->finisherContext->getFormValues()['name'] ?? '') . '.', 1796050401);
            case 'resultException':
                // Its adapter fails to read its result.
                $this->finisherContext->getFinisherVariableProvider()->add($this->shortFinisherIdentifier, 'failResult', true);
                break;
            case 'reapSelf':
                // A lost lease: the reaper ends this run meanwhile.
                $this->adapter->reap(time() + InteractionStore::DEADLINE + 1);
                break;
            case 'barrier':
                Barrier::pass($this->finisherContext->getFormValues()['run'] ?? null, $this->parseOption('point'));
                break;
        }

        return null;
    }
}
