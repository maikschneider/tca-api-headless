<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Form\Upload;

use MaikSchneider\TcaApiHeadless\Form\FieldShape;
use MaikSchneider\TcaApiHeadless\Form\FormSupport;
use MaikSchneider\TcaApiHeadless\Form\FormValues;
use MaikSchneider\TcaApiHeadless\Form\InvalidFormValues;
use MaikSchneider\TcaApiHeadless\Form\UnsupportedFormConfiguration;
use Psr\EventDispatcher\EventDispatcherInterface;
use TYPO3\CMS\Core\Crypto\HashService;
use TYPO3\CMS\Core\Information\Typo3Version;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Resource\Exception\FolderDoesNotExistException;
use TYPO3\CMS\Core\Resource\Exception\InsufficientFolderAccessPermissionsException;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\FileReference as CoreFileReference;
use TYPO3\CMS\Core\Resource\Folder;
use TYPO3\CMS\Core\Resource\ResourceFactory;
use TYPO3\CMS\Core\Resource\ResourceStorage;
use TYPO3\CMS\Core\Resource\StorageRepository;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\Utility\ArrayUtility;
use TYPO3\CMS\Core\Utility\PathUtility;
use TYPO3\CMS\Extbase\Domain\Model\FileReference;
use TYPO3\CMS\Extbase\Persistence\ObjectStorage;
use TYPO3\CMS\Form\Domain\Model\FormElements\FileUpload;
use TYPO3\CMS\Form\Domain\Model\FormElements\Page;
use TYPO3\CMS\Form\Domain\Runtime\FormRuntime;
use TYPO3\CMS\Form\Mvc\Property\TypeConverter\UploadedFileReferenceConverter;
use TYPO3\CMS\Form\Security\HashScope;

/**
 * The lifecycle of the files of FileUpload and ImageUpload fields.
 *
 * EXT:form stores an uploaded file when the page of its field is submitted,
 * with every check it makes before (file name, the validators of the
 * field), in the upload folder of the field. The API stores it in the
 * interaction's folder of the site's quarantine instead: a folder of a
 * storage that is not public. When the form is submitted, every file of an
 * enabled field passes BeforeUploadLeavesQuarantineEvent, then moves to the
 * folder EXT:form would have stored it in, before the finishers run.
 * Whatever else is left in the quarantine goes with the interaction.
 *
 * Clients name a file by its upload id, a hash of the file with the seed of
 * the interaction: no other interaction can name it.
 *
 * @internal
 */
final readonly class FormUploads
{
    public const QUARANTINE_SETTING = 'tca_api_headless.forms.uploads.quarantineFolder';

    public const MAX_FILE_SIZE_SETTING = 'tca_api_headless.forms.uploads.maxFileSize';

    public const MAX_FILES_SETTING = 'tca_api_headless.forms.uploads.maxFiles';

    /** The upload folder of EXT:form when a field names none it can use. */
    private const DEFAULT_FOLDER = '1:/user_upload/';

    /** The folder that FAL moves deleted files to instead of deleting them. */
    private const RECYCLER = '_recycler_';

    public function __construct(
        private StorageRepository $storageRepository,
        private ResourceFactory $resourceFactory,
        private HashService $hashService,
        private EventDispatcherInterface $eventDispatcher,
        private LanguageServiceFactory $languageServiceFactory,
    ) {
    }

    /**
     * The combined identifier of the site's quarantine folder; null if the
     * site names none, or one that is missing, of a storage that is public,
     * offline or not writable, or below a recycler folder, where deleted files
     * would stay.
     */
    public function quarantine(Site $site): ?string
    {
        $identifier = (string)$site->getSettings()->get(self::QUARANTINE_SETTING, '');
        if (preg_match('/^(\d+):(\/.*)$/', $identifier, $matches) !== 1) {
            return null;
        }
        $storage = $this->storageRepository->findByUid((int)$matches[1]);
        $path = rtrim($matches[2], '/') . '/';
        if ($storage === null || $storage->isPublic() || !$storage->isOnline() || !$storage->isWritable() || !$storage->hasFolder($path) || self::hasRecycler($storage, $path)) {
            return null;
        }

        return $storage->getFolder($path)->getCombinedIdentifier();
    }

    /**
     * The name of an interaction's folder in the quarantine: the folder
     * EXT:form names after the seed of a form session, below the upload
     * folder too.
     */
    public function folderName(string $seed): string
    {
        return 'form_' . $this->hashService->hmac($seed, UploadedFileReferenceConverter::class);
    }

    public function id(string $seed, int $fileUid): string
    {
        return $this->hashService->hmac($seed . ':' . $fileUid, self::class);
    }

    /**
     * Whether the field takes several files: since TYPO3 14, if it is
     * configured to.
     */
    public static function isMultiple(FileUpload $field): bool
    {
        return (new Typo3Version())->getMajorVersion() >= 14 && !empty($field->getProperties()['multiple']);
    }

    /**
     * Whether a file the field holds may be removed: since TYPO3 14, if it
     * is configured to.
     */
    public static function allowsRemoval(FileUpload $field): bool
    {
        return (new Typo3Version())->getMajorVersion() >= 14 && !empty($field->getProperties()['allowRemoval']);
    }

    /**
     * The files of the value of an upload field.
     *
     * @return list<File>
     */
    public static function files(mixed $value): array
    {
        $files = [];
        foreach ($value instanceof ObjectStorage ? $value->toArray() : [$value] as $reference) {
            $resource = $reference instanceof FileReference ? $reference->getOriginalResource() : $reference;
            $file = $resource instanceof CoreFileReference ? $resource->getOriginalFile() : $resource;
            if ($file instanceof File) {
                $files[] = $file;
            }
        }

        return $files;
    }

    /**
     * The files of a field as the API answers them.
     *
     * @return list<array{id: string, name: string, size: int, mediaType: string}>
     */
    public function value(mixed $value, string $seed): array
    {
        return array_map(fn (File $file): array => [
            'id' => $this->id($seed, $file->getUid()),
            'name' => $file->getName(),
            'size' => (int)$file->getSize(),
            'mediaType' => $file->getMimeType(),
        ], self::files($value));
    }

    /**
     * The files every upload field holds, by upload id.
     *
     * @return array<string, int>
     */
    public function held(FormRuntime $runtime, string $seed): array
    {
        $held = [];
        foreach ($runtime->getFormDefinition()->getRenderablesRecursively() as $field) {
            if ($field instanceof FileUpload) {
                foreach (self::files($runtime->getFormState()?->getFormValue($field->getIdentifier())) as $file) {
                    $held[$this->id($seed, $file->getUid())] = $file->getUid();
                }
            }
        }

        return $held;
    }

    /**
     * Turns the files of upload fields, as checked by their FieldShape, into
     * what the native file input and its hidden fields send: the files kept
     * by their signed resource pointer, new ones as uploaded files. Every
     * part of the submission must belong to a field.
     *
     * @param array<array-key, mixed> $arguments
     * @param array<string, FieldShape> $fields
     * @return array<array-key, mixed>
     * @throws InvalidFormValues
     */
    public function arguments(array $arguments, array $fields, Uploads $uploads): array
    {
        $parts = [];
        foreach ($fields as $identifier => $shape) {
            $path = FormValues::path((string)$identifier);
            if (!$shape->upload || !ArrayUtility::isValidPath($arguments, $path)) {
                continue;
            }
            $pointers = [];
            $files = [];
            foreach ((array)ArrayUtility::getValueByPath($arguments, $path) as $entry) {
                if (isset($entry['id'])) {
                    $pointers[] = ['submittedFile' => ['resourcePointer' => $this->hashService->appendHmac('file:' . $uploads->held[$entry['id']], HashScope::ResourcePointer->prefix())]];
                } else {
                    $files[] = $uploads->parts[$entry['part']] ?? throw new InvalidFormValues(false);
                    $parts[] = $entry['part'];
                }
            }
            $argument = match (true) {
                $shape->multiple => $pointers === [] && $files === [] ? null : ['__submittedFiles' => $pointers, ...$files],
                $files !== [] => $files[0],
                $pointers === [] => null,
                (new Typo3Version())->getMajorVersion() >= 14 => ['__submittedFiles' => $pointers],
                default => $pointers[0],
            };
            $arguments = $argument === null
                ? ArrayUtility::removeByPath($arguments, (string)$identifier, '.')
                : ArrayUtility::setValueByPath($arguments, $path, $argument);
        }
        // Each part once, and none that no field takes.
        if (\count(array_unique($parts)) !== \count($parts) || array_diff(array_keys($uploads->parts), $parts) !== []) {
            throw new InvalidFormValues(false);
        }

        return $arguments;
    }

    /**
     * Lets listeners judge every file of an enabled field before it leaves
     * the quarantine.
     *
     * @return array{Page, FileUpload, string}|null the first field with a rejected file, its page and the error to show
     */
    public function scan(FormRuntime $runtime): ?array
    {
        foreach ($this->enabledFields($runtime) as [$page, $field]) {
            foreach (self::files($runtime->getFormState()?->getFormValue($field->getIdentifier())) as $file) {
                $event = new BeforeUploadLeavesQuarantineEvent(
                    $file,
                    (string)($runtime->getFormDefinition()->getRenderingOptions()['_originalIdentifier'] ?? $runtime->getIdentifier()),
                    $field->getIdentifier(),
                    $runtime->getRequest(),
                );
                $this->eventDispatcher->dispatch($event);
                if ($event->isRejected()) {
                    return [$page, $field, (string)$event->getRejection() ?: $this->rejection($runtime)];
                }
            }
        }

        return null;
    }

    /**
     * Moves the files of the enabled fields from the quarantine to the
     * folder of their field, where EXT:form stores uploads, and deletes the
     * interaction's folder in the quarantine with what is left. The guard
     * runs before each move and throws to stop them.
     *
     * @param \Closure(): void $guard
     */
    public function release(FormRuntime $runtime, Uploads $uploads, \Closure $guard): void
    {
        $fields = $this->enabledFields($runtime);
        // Variants may have moved an upload folder since the form was bound.
        foreach ($fields as [, $field]) {
            if ($uploads->quarantine === null || !$this->canRelease($field, $uploads->quarantine)) {
                throw new UnsupportedFormConfiguration('Upload fields need an upload folder outside the quarantine, which no recycler may keep files of.', 1796050024);
            }
        }
        $name = $this->folderName($uploads->seed);
        foreach ($fields as [, $field]) {
            $target = null;
            foreach (self::files($runtime->getFormState()?->getFormValue($field->getIdentifier())) as $file) {
                $guard();
                $target ??= $this->subfolder($this->uploadFolder($field), $name);
                $file->moveTo($target);
            }
        }
        if ($uploads->quarantine !== null) {
            $this->discard($uploads->quarantine, $uploads->seed);
        }
    }

    /**
     * Deletes an interaction's folder in the quarantine, with its files. A
     * recycler added since would only move them: they stay where they are
     * until the folder is swept without one.
     */
    public function discard(string $quarantine, string $seed): void
    {
        try {
            $folder = $this->resourceFactory->getFolderObjectFromCombinedIdentifier($quarantine);
        } catch (FolderDoesNotExistException) {
            return;
        }
        $name = $this->folderName($seed);
        if ($folder->hasFolder($name) && !self::hasRecycler($folder->getStorage(), $folder->getIdentifier())) {
            $folder->getSubfolder($name)->delete(true);
        }
    }

    /**
     * Deletes the folders in the quarantine that no interaction owns, if
     * nothing changed in them since $before.
     *
     * @param list<string> $owned names of the folders of the interactions
     * @return int the number of deleted folders
     */
    public function sweep(string $quarantine, array $owned, int $before): int
    {
        try {
            $folder = $this->resourceFactory->getFolderObjectFromCombinedIdentifier($quarantine);
        } catch (FolderDoesNotExistException) {
            return 0;
        }
        if (self::hasRecycler($folder->getStorage(), $folder->getIdentifier())) {
            return 0;
        }
        $deleted = 0;
        foreach ($folder->getSubfolders() as $subfolder) {
            if (str_starts_with($subfolder->getName(), 'form_') && !\in_array($subfolder->getName(), $owned, true) && $subfolder->getModificationTime() < $before) {
                $subfolder->delete(true);
                $deleted++;
            }
        }

        return $deleted;
    }

    /**
     * Whether FAL would move what is deleted in the folder to a recycler
     * folder in it or above it instead of deleting it.
     */
    private static function hasRecycler(ResourceStorage $storage, string $path): bool
    {
        for ($ancestor = rtrim($path, '/') . '/'; $ancestor !== null; $ancestor = $ancestor === '/' ? null : rtrim(\dirname($ancestor), '/') . '/') {
            if ($storage->hasFolder($ancestor . self::RECYCLER)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<array{Page, FileUpload}> the active upload fields with their page
     */
    private function enabledFields(FormRuntime $runtime): array
    {
        $fields = [];
        foreach ($runtime->getFormDefinition()->getPages() as $page) {
            foreach ($page->getElementsRecursively() as $field) {
                if ($field instanceof FileUpload && FormSupport::isActive($field)) {
                    $fields[] = [$page, $field];
                }
            }
        }

        return $fields;
    }

    /**
     * Whether the files of the field can leave the quarantine for good: its
     * upload folder lies outside the quarantine, and no recycler would keep
     * a copy of a file moved to another storage.
     */
    public function canRelease(FileUpload $field, string $quarantine): bool
    {
        try {
            $folder = $this->resourceFactory->getFolderObjectFromCombinedIdentifier($quarantine);
        } catch (FolderDoesNotExistException) {
            return false;
        }
        $target = $this->uploadFolderIdentifier($field);

        return !str_starts_with($target, $folder->getCombinedIdentifier()) && !self::hasRecycler($folder->getStorage(), $folder->getIdentifier());
    }

    /**
     * The upload folder of a field as EXT:form resolves it: its
     * saveToFileMount, else the folder of the form definition, if either is
     * a folder; else the default.
     */
    private function uploadFolder(FileUpload $field): Folder
    {
        $identifier = $this->uploadFolderIdentifier($field);
        if ($identifier !== self::DEFAULT_FOLDER) {
            return $this->resourceFactory->getFolderObjectFromCombinedIdentifier($identifier);
        }
        try {
            return $this->resourceFactory->getFolderObjectFromCombinedIdentifier(self::DEFAULT_FOLDER);
        } catch (FolderDoesNotExistException) {
            [$storage, $path] = explode(':', self::DEFAULT_FOLDER, 2);
            $folder = $this->storageRepository->getStorageObject((int)$storage)->createFolder($path);
            $folder->createFile('index.html');

            return $folder;
        }
    }

    /**
     * The combined identifier of the upload folder of a field, which only
     * the default may not exist yet.
     */
    private function uploadFolderIdentifier(FileUpload $field): string
    {
        $persistenceIdentifier = (string)$field->getRootForm()->getPersistenceIdentifier();
        $candidates = [
            (string)($field->getProperties()['saveToFileMount'] ?? ''),
            $persistenceIdentifier === '' ? '' : PathUtility::dirname($persistenceIdentifier),
        ];
        foreach ($candidates as $identifier) {
            if ($identifier === '' || PathUtility::isExtensionPath($identifier)) {
                continue;
            }
            try {
                return $this->resourceFactory->getFolderObjectFromCombinedIdentifier($identifier)->getCombinedIdentifier();
            } catch (\InvalidArgumentException|InsufficientFolderAccessPermissionsException|FolderDoesNotExistException) {
            }
        }

        return self::DEFAULT_FOLDER;
    }

    private function subfolder(Folder $parent, string $name): Folder
    {
        return $parent->hasFolder($name) ? $parent->getSubfolder($name) : $parent->createFolder($name);
    }

    /**
     * The default error of a rejected file, in the language of the form.
     */
    private function rejection(FormRuntime $runtime): string
    {
        $language = $runtime->getRequest()->getAttribute('language');

        return $this->languageServiceFactory
            ->createFromSiteLanguage($language instanceof SiteLanguage ? $language : throw new \LogicException('A form is bound in a site language.', 1796050702))
            ->sL('LLL:EXT:tca_api_headless/Resources/Private/Language/locallang.xlf:form.upload.rejected');
    }
}
