<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Form\Upload;

use Psr\EventDispatcher\StoppableEventInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Resource\FileInterface;

/**
 * Dispatched for every uploaded file of a form before it leaves the
 * quarantine folder, when the form is submitted and before any finisher
 * runs. A listener, such as a virus scanner, may reject the file: the form
 * answers the page of its field with an error, and the file stays in the
 * quarantine until the interaction expires.
 */
final class BeforeUploadLeavesQuarantineEvent implements StoppableEventInterface
{
    private ?string $rejection = null;

    /**
     * @param string $formIdentifier the identifier of the form definition
     * @param string $fieldIdentifier the identifier of the upload field
     */
    public function __construct(
        private readonly FileInterface $file,
        private readonly string $formIdentifier,
        private readonly string $fieldIdentifier,
        private readonly ServerRequestInterface $request,
    ) {
    }

    public function getFile(): FileInterface
    {
        return $this->file;
    }

    public function getFormIdentifier(): string
    {
        return $this->formIdentifier;
    }

    public function getFieldIdentifier(): string
    {
        return $this->fieldIdentifier;
    }

    public function getRequest(): ServerRequestInterface
    {
        return $this->request;
    }

    /**
     * Rejects the file. The message is the error of its field; empty for the
     * default message of the request language.
     */
    public function reject(string $message = ''): void
    {
        $this->rejection = $message;
    }

    public function isRejected(): bool
    {
        return $this->rejection !== null;
    }

    public function getRejection(): ?string
    {
        return $this->rejection;
    }

    public function isPropagationStopped(): bool
    {
        return $this->isRejected();
    }
}
