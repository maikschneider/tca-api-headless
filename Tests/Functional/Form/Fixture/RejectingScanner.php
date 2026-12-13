<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Form\Fixture;

use MaikSchneider\TcaApiHeadless\Form\Upload\BeforeUploadLeavesQuarantineEvent;

/**
 * A virus scanner of the forms fixture: rejects files with the EICAR test
 * signature, with its own message, and files named "rejected-*" with the
 * default message.
 */
final class RejectingScanner
{
    public const SIGNATURE = 'EICAR-STANDARD-ANTIVIRUS-TEST-FILE';

    public function __invoke(BeforeUploadLeavesQuarantineEvent $event): void
    {
        if (str_contains($event->getFile()->getContents(), self::SIGNATURE)) {
            $event->reject('Malware found in ' . $event->getFieldIdentifier() . '.');
        } elseif (str_starts_with($event->getFile()->getName(), 'rejected-')) {
            $event->reject();
        }
    }
}
