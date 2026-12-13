<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Form\Upload;

use TYPO3\CMS\Extbase\Property\PropertyMappingConfiguration;
use TYPO3\CMS\Extbase\Property\PropertyMappingConfigurationInterface;
use TYPO3\CMS\Form\Mvc\Property\TypeConverter\PseudoFileReference;
use TYPO3\CMS\Form\Mvc\Property\TypeConverter\UploadedFileReferenceConverter;

/**
 * EXT:form's converter of uploaded files with everything it checks before it
 * stores a file, storing it in the interaction's folder of the quarantine
 * instead of the upload folder of the element. The files move there when the
 * form is submitted.
 *
 * @internal
 */
class QuarantineUploadConverter extends UploadedFileReferenceConverter
{
    private ?Uploads $uploads = null;

    public function setUploads(Uploads $uploads): void
    {
        $this->uploads = $uploads;
    }

    public function getUploads(): ?Uploads
    {
        return $this->uploads;
    }

    /**
     * @param array<string, mixed> $uploadInfo
     */
    protected function importUploadedResource(array $uploadInfo, PropertyMappingConfigurationInterface $configuration): PseudoFileReference
    {
        if ($this->uploads?->quarantine === null || !$configuration instanceof PropertyMappingConfiguration) {
            throw new \LogicException('An upload of a form of the API is stored in its quarantine only.', 1796050701);
        }
        $quarantined = clone $configuration;
        // The option keys are integers on TYPO3 13, strings on 14.
        $quarantined->setTypeConverterOption(UploadedFileReferenceConverter::class, (string)self::CONFIGURATION_UPLOAD_FOLDER, $this->uploads->quarantine);
        $quarantined->setTypeConverterOption(UploadedFileReferenceConverter::class, (string)self::CONFIGURATION_UPLOAD_SEED, $this->uploads->seed);

        return parent::importUploadedResource($uploadInfo, $quarantined);
    }
}
