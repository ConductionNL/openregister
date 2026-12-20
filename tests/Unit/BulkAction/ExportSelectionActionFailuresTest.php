<?php

/**
 * ExportSelectionAction rows that are not written: a bad file name, nothing to export, an unwritable target.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\BulkAction
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\BulkAction;

use OCA\OpenRegister\BulkAction\BulkStep;
use OCA\OpenRegister\BulkAction\ExportFileAppender;
use OCA\OpenRegister\BulkAction\ExportSelectionAction;
use OCA\OpenRegister\Db\BulkJobMember;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Export\ExportProfileWriter;
use OCA\OpenRegister\Service\Export\ExportRightService;
use OCA\OpenRegister\Service\Export\ProfileProjection;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IUser;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Each row that cannot be written says why, as its own outcome; the job goes on.
 */
final class ExportSelectionActionFailuresTest extends TestCase {
	private ExportProfileWriter&MockObject $writer;

	private SchemaMapper&MockObject $schemas;

	private IRootFolder&MockObject $rootFolder;

	protected function setUp(): void {
		$this->writer = $this->createMock(ExportProfileWriter::class);
		$this->schemas = $this->createMock(SchemaMapper::class);
		$this->rootFolder = $this->createMock(IRootFolder::class);
	}

	private function apply(bool $commit = true, array $parameters = ['fileName' => 'tables-zaken'], string $schemaId = '19'): \OCA\OpenRegister\BulkAction\BulkActionResult {
		$rights = $this->createMock(ExportRightService::class);
		$rights->method('refusalForUid')->willReturn(null);

		$object = new ObjectEntity();
		$object->setUuid('zaak-1');
		$object->setSchema($schemaId);
		$actor = $this->createMock(IUser::class);
		$actor->method('getUID')->willReturn('behandelaar-1');

		return (new ExportSelectionAction($this->writer, $rights, $this->schemas, new ExportFileAppender($this->rootFolder, $this->writer)))
			->apply(step: new BulkStep(object: $object, parameters: $parameters, commit: $commit, actor: $actor));
	}

	private function userFolderWith(bool $exportsExists, mixed $exports): Folder&MockObject {
		$userFolder = $this->createMock(Folder::class);
		$userFolder->method('nodeExists')->with('Exports')->willReturn($exportsExists);
		$userFolder->method('get')->with('Exports')->willReturn($exports);
		$this->rootFolder->method('getUserFolder')->with('behandelaar-1')->willReturn($userFolder);

		return $userFolder;
	}

	public function testABadFileNameFailsTheRow(): void {
		$result = $this->apply(parameters: ['fileName' => '../config']);

		self::assertSame(BulkJobMember::OUTCOME_FAILED, $result->getOutcome());
		self::assertStringContainsString('needs a fileName of letters, digits, dashes and underscores', (string)$result->getReason());
	}

	public function testAJobWithNoActorIsRefusedBeforeItsFileNameIsChecked(): void {
		$object = new ObjectEntity();
		$object->setUuid('zaak-1');
		$object->setSchema('19');

		$result = (new ExportSelectionAction($this->writer, $this->createMock(ExportRightService::class), $this->schemas, new ExportFileAppender($this->rootFolder, $this->writer)))
			->apply(step: new BulkStep(object: $object, parameters: ['fileName' => '../config'], commit: true, actor: null));

		self::assertSame(BulkJobMember::OUTCOME_REFUSED, $result->getOutcome());
		self::assertSame('not-authenticated', $result->getReason());
	}

	public function testANonNumericSchemaIsNotReadAndOnlyTheUuidIsExported(): void {
		$this->schemas->expects(self::never())->method('find');
		$seen = null;
		$this->writer->method('csvLineFor')->willReturnCallback(
			static function (\OCA\OpenRegister\Service\Export\ProfileProjection $projection) use (&$seen): string {
				$seen = $projection;
				return "zaak-1\n";
			}
		);

		$result = $this->apply(commit: false, schemaId: 'zaken');

		self::assertSame(BulkJobMember::OUTCOME_APPLIED, $result->getOutcome());
		self::assertNull($seen->schema);
		self::assertSame('["@self.uuid"]', $seen->profile->getFields());
	}

	public function testARecordWithNothingToExportIsSkipped(): void {
		$this->writer->method('csvLineFor')->willReturn('');
		$this->rootFolder->expects(self::never())->method('getUserFolder');

		$result = $this->apply();

		self::assertSame(BulkJobMember::OUTCOME_SKIPPED, $result->getOutcome());
		self::assertSame('The record has no fields to export.', $result->getReason());
	}

	public function testWithoutAReadableSchemaOnlyTheUuidIsExported(): void {
		$fields = [];
		$this->writer->method('csvLineFor')->willReturnCallback(
			static function (ProfileProjection $projection) use (&$fields): string {
				$fields[] = json_decode((string)$projection->profile->getFields(), true);
				return '';
			}
		);
		$schema = new Schema();
		$schema->setProperties(['zaaknummer' => ['type' => 'string']]);
		$this->schemas->method('find')->willReturnCallback(
			static fn (int $id): Schema => ($id === 19 ? throw new DoesNotExistException('gone') : $schema)
		);

		$this->apply(schemaId: 'not-a-number');
		$this->apply(schemaId: '19');
		$this->apply(schemaId: '20');

		self::assertSame([['@self.uuid'], ['@self.uuid'], ['@self.uuid', 'zaaknummer']], $fields, 'a non-numeric or missing schema adds no columns');
	}

	public function testAMissingExportsFolderIsCreated(): void {
		$this->writer->method('csvLineFor')->willReturn("\"zaak-1\"\n");
		$this->writer->method('csvOpeningFor')->willReturn("\"@self.uuid\"\n");
		$path = (string)tempnam(sys_get_temp_dir(), 'selection');
		$file = $this->createMock(File::class);
		$file->method('fopen')->willReturnCallback(static fn () => fopen($path, 'a'));
		$exports = $this->createMock(Folder::class);
		$exports->method('nodeExists')->willReturn(true);
		$exports->method('get')->willReturn($file);

		$this->userFolderWith(exportsExists: false, exports: $exports)
			->expects(self::once())->method('newFolder')->with('Exports');

		self::assertSame(BulkJobMember::OUTCOME_APPLIED, $this->apply()->getOutcome());
		self::assertSame("\"zaak-1\"\n", file_get_contents($path));
		unlink($path);
	}

	public function testAnExportsPathThatIsAFileFailsTheRow(): void {
		$this->writer->method('csvLineFor')->willReturn("\"zaak-1\"\n");
		$this->userFolderWith(exportsExists: true, exports: $this->createMock(File::class));

		$result = $this->apply();

		self::assertSame(BulkJobMember::OUTCOME_FAILED, $result->getOutcome());
		self::assertSame('The row could not be written: The path Exports in your files is not a folder.', $result->getReason());
	}

	public function testATargetThatIsNotAWritableFileFailsTheRow(): void {
		$this->writer->method('csvLineFor')->willReturn("\"zaak-1\"\n");
		$exports = $this->createMock(Folder::class);
		$exports->method('nodeExists')->willReturn(true);
		$exports->method('get')->willReturn($this->createMock(Folder::class));
		$this->userFolderWith(exportsExists: true, exports: $exports);

		$result = $this->apply();

		self::assertSame(BulkJobMember::OUTCOME_FAILED, $result->getOutcome());
		self::assertSame('The row could not be written: The file tables-zaken.csv could not be opened for writing.', $result->getReason());
	}
}
