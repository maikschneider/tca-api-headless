<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Form;

use MaikSchneider\TcaApiHeadless\Command\CleanUpFormInteractionsCommand;
use MaikSchneider\TcaApiHeadless\Form\FormCompletion;
use MaikSchneider\TcaApiHeadless\Form\InteractionStore;
use MaikSchneider\TcaApiHeadless\Form\Upload\FormUploads;
use MaikSchneider\TcaApiHeadless\Tests\Functional\Form\Fixture\RejectingScanner;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Information\Typo3Version;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteSettings;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * FileUpload and ImageUpload fields of the probe forms: one page with a
 * document and a photo and a mail with the uploads attached (tt_content 1696),
 * a document on the first of three pages, a summary page and the finishers
 * SaveToDatabase, EmailToReceiver and DeleteUploads (1697), and fields of
 * several files (1698, TYPO3 14). Files wait in the quarantine folder of
 * site "main" (storage 2, not public) until the form is submitted.
 */
final class FormUploadsTest extends AbstractFormTestCase
{
    private const QUARANTINE = 'typo3temp/var/form-quarantine/forms/';

    private const UPLOADS = 'fileadmin/user_upload/';

    private const TEXT = "A text file.\n";

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/sys_file_storage.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Uploads/sys_file_storage.csv');
        // The test instance is reused: start with empty folders.
        foreach ([self::QUARANTINE, self::UPLOADS] as $folder) {
            GeneralUtility::rmdir(Environment::getPublicPath() . '/' . $folder, true);
        }
        GeneralUtility::mkdir_deep(Environment::getPublicPath() . '/' . self::QUARANTINE);
        GeneralUtility::mkdir_deep(Environment::getPublicPath() . '/' . self::UPLOADS);
    }

    #[Test]
    public function aFileWaitsInTheQuarantineAndMovesWhenTheFormIsSubmitted(): void
    {
        $this->requireStoredUploads();
        $begun = $this->begin(1696);
        $this->assertMatchesSchema($this->openApiDocument('main'), 'HeadlessFormsInteraction', $this->request('http://localhost/_api/headless_forms/1696'));
        self::assertSame([
            'id' => 'document', 'type' => 'FileUpload', 'label' => 'Document', 'description' => null, 'required' => true, 'valuePath' => ['document'],
            'multiple' => false, 'allowRemoval' => false, 'allowedMimeTypes' => ['text/plain', 'application/pdf'],
        ], $begun['definition']['elements'][1]);
        self::assertSame(['ImageUpload', ['image/png']], [$begun['definition']['elements'][2]['type'], $begun['definition']['elements'][2]['allowedMimeTypes']]);
        self::assertSame(['name' => null, 'document' => [], 'photo' => []], $begun['values']);

        $invalid = $this->answer($this->submitMultipart($begun, ['name' => '', 'document' => [['part' => 'file']]], ['file' => ['note.txt', self::TEXT, 'text/plain']]), 422);
        self::assertSame([['path' => ['name'], 'code' => '1221560718']], self::codes($invalid['fieldErrors']));
        self::assertCount(1, $invalid['values']['document']);
        self::assertSame(['name' => 'note.txt', 'size' => \strlen(self::TEXT), 'mediaType' => 'text/plain'], array_diff_key($invalid['values']['document'][0], ['id' => true]));
        self::assertSame(['note.txt'], $this->files(self::QUARANTINE), 'stored in the quarantine');
        self::assertSame([], $this->files(self::UPLOADS));
        self::assertStringNotContainsString('form-quarantine', json_encode($invalid, JSON_THROW_ON_ERROR), 'no path, no URL');

        $completed = $this->answer($this->submit($invalid + ['uid' => 1696], ['name' => 'Jane']), 200);
        self::assertSame('Thanks Jane.', self::plain($completed['completion']['message']));
        self::assertSame([], $this->files(self::QUARANTINE), 'nothing is left in the quarantine');
        self::assertSame(['note.txt'], $this->files(self::UPLOADS), 'moved to the folder of the field');
        self::assertSame(['Upload from Jane'], $this->mails());
        self::assertStringContainsString('filename=note.txt', (string)file_get_contents(self::MAILBOX), 'attached to the mail');
    }

    #[Test]
    public function theFieldsValidateTheBytesNotWhatTheClientClaims(): void
    {
        $this->requireStoredUploads();
        $begun = $this->begin(1696);
        $png = (string)base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', true);
        $invalid = $this->answer($this->submitMultipart($begun, ['name' => 'Jane', 'document' => [['part' => 'a']], 'photo' => [['part' => 'b']]], [
            'a' => ['note.txt', $png, 'text/plain'],
            'b' => ['photo.png', self::TEXT, 'image/png'],
        ]), 422);
        self::assertSame([['document'], ['photo']], array_column($invalid['fieldErrors'], 'path'), 'the media type is detected from the content');
        self::assertSame(['document' => [], 'photo' => []], array_intersect_key($invalid['values'], ['document' => true, 'photo' => true]), 'an invalid file is not kept');

        $tooLarge = $this->answer($this->submitMultipart($invalid + ['uid' => 1696], ['name' => 'Jane', 'document' => [['part' => 'a']]], ['a' => ['big.txt', str_repeat('x', 2048), 'text/plain']]), 422);
        self::assertSame([['document']], array_column($tooLarge['fieldErrors'], 'path'), 'the FileSize validator of the field applies');
        self::assertSame([], $this->files(self::QUARANTINE), 'invalid files are not kept in the quarantine');
    }

    #[Test]
    public function theSiteCapsApplyBeforeAnythingIsStored(): void
    {
        $this->requireStoredUploads();
        $begun = $this->begin(1696);
        $site = $this->get(SiteFinder::class)->getSiteByIdentifier('main');
        $maxFileSize = (int)$site->getSettings()->get(FormUploads::MAX_FILE_SIZE_SETTING);
        $maxFiles = (int)$site->getSettings()->get(FormUploads::MAX_FILES_SETTING);
        self::assertSame([10485760, 10], [$maxFileSize, $maxFiles], 'the defaults');

        $response = $this->submitMultipart($begun, ['name' => 'Jane', 'document' => [['part' => 'a']]], ['a' => ['huge.txt', str_repeat('x', $maxFileSize + 1), 'text/plain']]);
        self::assertSame('upload_too_large', $this->error($response, 413));
        self::assertSame([], $this->files(self::QUARANTINE));

        $current = $begun;
        for ($i = 0; $i < $maxFiles; $i++) {
            $current = $this->answer($this->submitMultipart($current + ['uid' => 1696], ['name' => '', 'document' => [['part' => 'a']]], ['a' => ['note-' . $i . '.txt', self::TEXT, 'text/plain']]), 422) + ['uid' => 1696];
        }
        self::assertSame(['note-9.txt'], array_column($current['values']['document'], 'name'), 'a new file replaces the one of a field of one file');
        $response = $this->submitMultipart($current, ['name' => '', 'document' => [['part' => 'a']]], ['a' => ['one-too-many.txt', self::TEXT, 'text/plain']]);
        self::assertSame('too_many_uploads', $this->error($response, 413), 'replaced files count too');
        self::assertSame(200, $this->submit($current, ['name' => 'Jane'])->getStatusCode(), 'a submission without new files still completes');
    }

    #[Test]
    public function aRetryMustRepeatTheBytesOfItsFiles(): void
    {
        $this->requireStoredUploads();
        $begun = $this->begin(1696);
        $first = $this->submitMultipart($begun, ['name' => '', 'document' => [['part' => 'a']]], ['a' => ['note.txt', self::TEXT, 'text/plain']], 'retry-upload-1');
        $answer = $this->answer($first, 422);
        self::assertSame($answer, $this->answer($this->submitMultipart($begun, ['name' => '', 'document' => [['part' => 'a']]], ['a' => ['note.txt', self::TEXT, 'text/plain']], 'retry-upload-1'), 422), 'the same bytes get the stored answer');
        self::assertSame('request_id_conflict', $this->error($this->submitMultipart($begun, ['name' => '', 'document' => [['part' => 'a']]], ['a' => ['note.txt', "Other text.\n", 'text/plain']], 'retry-upload-1'), 409), 'other bytes are another request');
        self::assertSame(['note.txt'], $this->files(self::QUARANTINE), 'the retry stored nothing');
    }

    #[Test]
    public function partsMustBelongToAFieldOfThePage(): void
    {
        $begun = $this->begin(1696);
        self::assertSame('invalid_values', $this->error($this->submitMultipart($begun, ['name' => '', 'document' => [['part' => 'a']]], [
            'a' => ['note.txt', self::TEXT, 'text/plain'],
            'b' => ['stray.txt', self::TEXT, 'text/plain'],
        ]), 400), 'a part no value names');
        self::assertSame('invalid_values', $this->error($this->submitMultipart($begun, ['name' => '', 'document' => [['part' => 'missing']]], []), 400), 'a value naming no part');
        self::assertSame('invalid_values', $this->error($this->submitMultipart($begun, ['name' => '', 'document' => [['id' => 'forged']]], []), 400), 'an id the field does not hold');
        self::assertSame('invalid_values', $this->error($this->submitMultipart($begun, ['name' => '', 'document' => [['part' => 'a'], ['part' => 'b']]], [
            'a' => ['one.txt', self::TEXT, 'text/plain'],
            'b' => ['two.txt', self::TEXT, 'text/plain'],
        ]), 400), 'two files for a field of one');
        self::assertSame('invalid_request', $this->error($this->submitMultipart($begun, ['name' => '', 'document' => [['part' => 'a']]], ['a' => ["\xFF.txt", self::TEXT, 'text/plain']]), 400), 'a name that is no UTF-8');
        self::assertSame([], $this->files(self::QUARANTINE));
    }

    #[Test]
    public function aFileFromAnotherInteractionCannotBeNamed(): void
    {
        $this->requireStoredUploads();
        $other = $this->answer($this->submitMultipart($this->begin(1696), ['name' => '', 'document' => [['part' => 'a']]], ['a' => ['note.txt', self::TEXT, 'text/plain']]), 422);
        $begun = $this->begin(1696);
        self::assertSame('invalid_values', $this->error($this->submit($begun, ['name' => 'Jane', 'document' => [['id' => $other['values']['document'][0]['id']]]]), 400));
    }

    #[Test]
    public function aRejectedFileNeverLeavesTheQuarantine(): void
    {
        $this->requireStoredUploads();
        $begun = $this->begin(1697);
        $person = $this->answer($this->submitMultipart($begun, ['document' => [['part' => 'a']]], ['a' => ['eicar.txt', RejectingScanner::SIGNATURE . "\n", 'text/plain']], action: 'next'), 200) + ['uid' => 1697];
        $summary = $this->answer($this->submit($person, ['name' => 'Jane'], action: 'next'), 200) + ['uid' => 1697];
        self::assertSame(['Document' => 'eicar.txt', 'Name' => 'Jane'], array_column(self::summaryFields($summary), 'value', 'label'), 'the summary shows the file name');

        $rejected = $this->answer($this->submit($summary, []), 422);
        self::assertSame('step-document', $rejected['definition']['step']['id'], 'the page of the field');
        self::assertSame([['path' => ['document'], 'code' => (string)FormCompletion::UPLOAD_REJECTED, 'message' => 'Malware found in document.']], $rejected['fieldErrors']);
        self::assertSame(['eicar.txt'], $this->files(self::QUARANTINE), 'still in the quarantine');
        self::assertSame([], $this->files(self::UPLOADS));
        self::assertSame([], $this->mails(), 'no finisher ran');
        self::assertSame(0, $this->rows(self::SUBMISSIONS));

        $replaced = $this->answer($this->submitMultipart($rejected + ['uid' => 1697], ['document' => [['part' => 'a']]], ['a' => ['rejected-clean.txt', self::TEXT, 'text/plain']], action: 'next'), 200) + ['uid' => 1697];
        $summary = $this->answer($this->submit($replaced, ['name' => 'Jane'], action: 'next'), 200) + ['uid' => 1697];
        $rejected = $this->answer($this->submit($summary, []), 422);
        self::assertSame('The file was rejected.', $rejected['fieldErrors'][0]['message'], 'the default message');
    }

    #[Test]
    public function deleteUploadsRunsAfterTheFinishersThatUseTheFiles(): void
    {
        $this->requireStoredUploads();
        $begun = $this->begin(1697);
        $person = $this->answer($this->submitMultipart($begun, ['document' => [['part' => 'a']]], ['a' => ['cv.txt', self::TEXT, 'text/plain']], action: 'next'), 200) + ['uid' => 1697];
        $summary = $this->answer($this->submit($person, ['name' => 'Jane'], action: 'next'), 200) + ['uid' => 1697];
        $completed = $this->answer($this->submit($summary, []), 200);
        self::assertSame('Application received.', self::plain($completed['completion']['message']));

        $row = $this->connection(self::SUBMISSIONS)->select(['name', 'message'], self::SUBMISSIONS, [])->fetchAssociative();
        self::assertIsArray($row);
        self::assertSame('Jane', $row['name']);
        self::assertMatchesRegularExpression('#^1:/user_upload/form_[0-9a-f]+/cv\.txt$#', $row['message'], 'saved where it was moved to');
        self::assertSame(['Application from Jane'], $this->mails());
        self::assertStringContainsString('filename=cv.txt', (string)file_get_contents(self::MAILBOX), 'attached before it was deleted');
        self::assertSame([], $this->files(self::UPLOADS), 'deleted by DeleteUploads');
        self::assertSame([], $this->files(self::QUARANTINE));
    }

    #[Test]
    public function expiredAndOrphanedUploadsAreCleanedUp(): void
    {
        $this->requireStoredUploads();
        $expired = $this->answer($this->submitMultipart($this->begin(1696), ['name' => '', 'document' => [['part' => 'a']]], ['a' => ['expired.txt', self::TEXT, 'text/plain']]), 422);
        $kept = $this->answer($this->submitMultipart($this->begin(1696), ['name' => '', 'document' => [['part' => 'a']]], ['a' => ['kept.txt', self::TEXT, 'text/plain']]), 422);
        $orphan = Environment::getPublicPath() . '/' . self::QUARANTINE . 'form_orphan/';
        GeneralUtility::mkdir_deep($orphan);
        file_put_contents($orphan . 'orphan.txt', self::TEXT);
        touch($orphan, time() - InteractionStore::DEADLINE - 1);
        $recent = Environment::getPublicPath() . '/' . self::QUARANTINE . 'form_recent/';
        GeneralUtility::mkdir_deep($recent);
        $this->connection(InteractionStore::INTERACTIONS)->update(InteractionStore::INTERACTIONS, ['expires' => time() - 1], ['handle' => hash('sha256', $expired['state'])]);

        $tester = new CommandTester($this->get(CleanUpFormInteractionsCommand::class));
        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertSame('0 abandoned submission(s) ended, 1 expired interaction(s) deleted, 1 orphaned upload folder(s) deleted.', trim($tester->getDisplay()));
        self::assertSame(['kept.txt'], $this->files(self::QUARANTINE), 'the files of the active interaction stay');
        self::assertDirectoryExists($recent, 'a folder a running request may still fill stays');
        self::assertSame(200, $this->submit($kept + ['uid' => 1696], ['name' => 'Jane'])->getStatusCode());
    }

    #[Test]
    public function uploadsAreReservedBeforeAnyIsStored(): void
    {
        $begun = $this->begin(1696);
        $uid = (int)$this->interactionRow($begun['state'])['uid'];
        $store = $this->get(InteractionStore::class);

        self::assertTrue($store->reserveUploads($uid, 6, 10));
        self::assertFalse($store->reserveUploads($uid, 5, 10), 'a concurrent submission can not exceed the cap');
        self::assertTrue($store->reserveUploads($uid, 4, 10));
        self::assertSame(10, (int)$this->interactionRow($begun['state'])['upload_count']);
        self::assertSame('too_many_uploads', $this->error($this->submitMultipart($begun, ['name' => '', 'document' => [['part' => 'a']]], ['a' => ['note.txt', self::TEXT, 'text/plain']]), 413));
        self::assertSame([], $this->files(self::QUARANTINE));
    }

    #[Test]
    public function noFileMovesAfterTheRunLostItsLease(): void
    {
        $this->requireStoredUploads();
        if ((new Typo3Version())->getMajorVersion() < 14) {
            self::markTestSkipped('Fields of several files came with TYPO3 14.');
        }
        $summary = $this->answer($this->submitMultipart($this->begin(1698), ['documents' => [['part' => 'a'], ['part' => 'b']]], [
            'a' => ['slow-one.txt', self::TEXT, 'text/plain'],
            'b' => ['two.txt', self::TEXT, 'text/plain'],
        ], action: 'next'), 200) + ['uid' => 1698];

        $this->submit($summary, []);
        self::assertSame(['slow-one.txt'], $this->files(self::UPLOADS), 'the move that outlasted the lease was the last');
        self::assertSame(['two.txt'], $this->files(self::QUARANTINE));
        self::assertSame([], $this->mails());
    }

    #[Test]
    public function aRecyclerAddedLaterKeepsTheCleanUpFromMovingFiles(): void
    {
        $this->requireStoredUploads();
        $expired = $this->answer($this->submitMultipart($this->begin(1696), ['name' => '', 'document' => [['part' => 'a']]], ['a' => ['expired.txt', self::TEXT, 'text/plain']]), 422);
        $recycler = Environment::getPublicPath() . '/typo3temp/var/form-quarantine/_recycler_';
        GeneralUtility::mkdir($recycler);
        $this->connection(InteractionStore::INTERACTIONS)->update(InteractionStore::INTERACTIONS, ['expires' => time() - 1], ['handle' => hash('sha256', $expired['state'])]);

        $this->cleanUp();
        self::assertSame(['expired.txt'], $this->files(self::QUARANTINE), 'not moved to the recycler');
        self::assertSame([], glob($recycler . '/*') ?: []);

        GeneralUtility::rmdir($recycler);
        foreach (glob(Environment::getPublicPath() . '/' . self::QUARANTINE . 'form_*') ?: [] as $folder) {
            touch($folder, time() - InteractionStore::DEADLINE - 1);
        }
        $this->cleanUp();
        self::assertSame([], $this->files(self::QUARANTINE), 'swept as an orphan without the recycler');
    }

    #[Test]
    public function uploadFormsNeedAQuarantineThatIsNotPublic(): void
    {
        $uploads = $this->get(FormUploads::class);
        $site = static fn (string $folder): Site => new Site('probe', 1, [], SiteSettings::createFromSettingsTree(['tca_api_headless' => ['forms' => ['uploads' => ['quarantineFolder' => $folder]]]]));
        self::assertSame('2:/forms/', $uploads->quarantine($site('2:/forms')));
        self::assertNull($uploads->quarantine($site('1:/forms/')), 'fileadmin is public');
        self::assertNull($uploads->quarantine($site('')));
        GeneralUtility::mkdir(Environment::getPublicPath() . '/typo3temp/var/form-quarantine/_recycler_');
        self::assertNull($uploads->quarantine($site('2:/forms/')), 'deleted files would stay in a recycler');
        GeneralUtility::rmdir(Environment::getPublicPath() . '/typo3temp/var/form-quarantine/_recycler_');

        $this->connection('sys_file_storage')->update('sys_file_storage', ['is_public' => 1], ['uid' => 2]);
        $this->get(CacheManager::class)->flushCaches();
        $response = $this->request('http://localhost/_api/headless_forms/1696');
        self::assertSame('unsupported_form_configuration', $this->error($response, 501));
        self::assertSame(200, $this->request('http://localhost/_api/headless_forms/1600')->getStatusCode(), 'forms without uploads are served');
    }

    #[Test]
    public function filesLeaveTheQuarantineForGood(): void
    {
        $this->requireStoredUploads();
        $quarantine = Environment::getPublicPath() . '/' . self::QUARANTINE;
        GeneralUtility::mkdir_deep($quarantine . 'kept/');
        $begun = $this->begin(1699);
        $failed = $this->answer($this->submitMultipart($begun, ['name' => 'inside', 'document' => [['part' => 'a']]], ['a' => ['inside.txt', self::TEXT, 'text/plain']]), 500);
        self::assertSame('failed', $failed['status'], 'a variant that moves the upload folder inside the quarantine');
        self::assertSame(['inside.txt'], $this->files(self::QUARANTINE), 'the file stays where the clean-up reaches it');
        self::assertSame([], glob($quarantine . 'kept/*') ?: []);
        self::assertSame([], $this->files(self::UPLOADS));

        $begun = $this->begin(1696);
        GeneralUtility::mkdir(Environment::getPublicPath() . '/typo3temp/var/form-quarantine/_recycler_');
        self::assertSame('unsupported_form_configuration', $this->error($this->submit($begun, ['name' => 'Jane']), 501), 'a recycler added later would keep a copy of each file moved to another storage');
        GeneralUtility::rmdir(Environment::getPublicPath() . '/typo3temp/var/form-quarantine/_recycler_');
    }

    #[Test]
    public function fieldsOfSeveralFilesKeepAddAndRemoveFiles(): void
    {
        if ((new Typo3Version())->getMajorVersion() < 14) {
            self::markTestSkipped('Fields of several files came with TYPO3 14.');
        }
        $begun = $this->begin(1698);
        self::assertSame([true, true], [$begun['definition']['elements'][0]['multiple'], $begun['definition']['elements'][0]['allowRemoval']]);
        self::assertSame([true, false], [$begun['definition']['elements'][1]['multiple'], $begun['definition']['elements'][1]['allowRemoval']]);

        $first = $this->answer($this->submitMultipart($begun, ['documents' => [['part' => 'a'], ['part' => 'b']], 'appendix' => [['part' => 'c']]], [
            'a' => ['one.txt', self::TEXT, 'text/plain'],
            'b' => ['two.txt', self::TEXT, 'text/plain'],
            'c' => ['appendix.txt', self::TEXT, 'text/plain'],
        ], action: 'next'), 200) + ['uid' => 1698];
        self::assertSame('summary', $first['definition']['step']['id']);
        $back = $this->answer($this->submit($first, [], action: 'back'), 200) + ['uid' => 1698];
        self::assertSame(['one.txt', 'two.txt'], array_column($back['values']['documents'], 'name'));
        [$one, $two] = array_column($back['values']['documents'], 'id');

        self::assertSame('invalid_values', $this->error($this->submit($back, ['documents' => [['id' => $one], ['id' => $two]], 'appendix' => []], action: 'next'), 400), 'appendix keeps its files');
        $tooMany = $this->answer($this->submitMultipart($back, ['documents' => [['id' => $one], ['id' => $two], ['part' => 'a']]], ['a' => ['three.txt', self::TEXT, 'text/plain']], action: 'next'), 422) + ['uid' => 1698];
        self::assertSame([[['documents'], '1475002994']], array_map(static fn (array $error): array => [$error['path'], $error['code']], $tooMany['fieldErrors']), 'the Count validator judges all files of the field');
        [, $two, $three] = array_column($tooMany['values']['documents'], 'id');
        $removed = $this->answer($this->submit($tooMany, ['documents' => [['id' => $two], ['id' => $three]]], action: 'next'), 200) + ['uid' => 1698];
        self::assertSame(['Documents' => ['two.txt', 'three.txt'], 'Appendix' => ['appendix.txt']], array_column(self::summaryFields($removed), 'value', 'label'));

        $back = $this->answer($this->submit($removed, [], action: 'back'), 200) + ['uid' => 1698];
        $tooLarge = $this->answer($this->submitMultipart($back, ['documents' => [...array_map(static fn (array $file): array => ['id' => $file['id']], $back['values']['documents']), ['part' => 'a']]], ['a' => ['big.txt', str_repeat('x', 2048), 'text/plain']], action: 'next'), 422) + ['uid' => 1698];
        self::assertSame([['documents']], array_column($tooLarge['fieldErrors'], 'path'), 'the FileSize validator applies to each file');
        self::assertSame([], $tooLarge['values']['documents'], 'like the native field, it holds no file after an invalid one');

        $replaced = $this->answer($this->submitMultipart($tooLarge, ['documents' => [['part' => 'a']]], ['a' => ['four.txt', self::TEXT, 'text/plain']], action: 'next'), 200) + ['uid' => 1698];
        $completed = $this->answer($this->submit($replaced, []), 200);
        self::assertSame('Files received.', self::plain($completed['completion']['message']));
        self::assertSame(['appendix.txt', 'four.txt'], $this->files(self::UPLOADS), 'only the files the fields hold leave the quarantine');
        self::assertSame([], $this->files(self::QUARANTINE), 'the others are deleted with the quarantine folder');
    }

    /**
     * @param array<string, mixed> $interaction
     * @return list<array<string, mixed>>
     */
    private static function summaryFields(array $interaction): array
    {
        return array_values(array_filter($interaction['definition']['summary'] ?? [], static fn (array $entry): bool => $entry['kind'] === 'field'));
    }

    /**
     * TYPO3 13 stores only files PHP received with the request
     * (is_uploaded_file()), which a sub-request of a functional test can't
     * fake; Tests/Http sends real uploads on both versions.
     */
    private function requireStoredUploads(): void
    {
        if ((new Typo3Version())->getMajorVersion() < 14) {
            self::markTestSkipped('TYPO3 13 stores only files PHP received with the request.');
        }
    }

    private function error(ResponseInterface $response, int $status): string
    {
        return (string)$this->uncached($response, $status)['code'];
    }

    /**
     * @return array<string, mixed>
     */
    private function answer(ResponseInterface $response, int $status): array
    {
        return $this->uncached($response, $status);
    }

    /**
     * The names of the files below a folder of the instance.
     *
     * @return list<string>
     */
    private function files(string $folder): array
    {
        $files = [];
        $directory = Environment::getPublicPath() . '/' . $folder;
        if (is_dir($directory)) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS)) as $file) {
                if ($file instanceof \SplFileInfo && $file->getFilename() !== 'index.html') {
                    $files[] = $file->getFilename();
                }
            }
        }
        sort($files);

        return $files;
    }

    /**
     * @param list<array{path: list<string>, code: string, message: string}> $errors
     * @return list<array{path: list<string>, code: string}>
     */
    private static function codes(array $errors): array
    {
        return array_map(static fn (array $error): array => ['path' => $error['path'], 'code' => $error['code']], $errors);
    }
}
