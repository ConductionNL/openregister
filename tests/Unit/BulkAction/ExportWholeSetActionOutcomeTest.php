<?php

/**
 * Pins every outcome ExportWholeSetAction::apply() gives, allowed and refused.
 *
 * The schema is read without RBAC or multitenancy and handed to the export
 * right as is (null when unreadable); a refusal is audited with the profile,
 * the rule, the reason, the ids and the actor before anything is written; a
 * committed row is appended and audited as completed.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\BulkAction;

use OCA\OpenRegister\BulkAction\BulkStep;
use OCA\OpenRegister\BulkAction\ExportWholeSetAction;
use OCA\OpenRegister\BulkAction\WholeSetExportReads;
use OCA\OpenRegister\BulkAction\WholeSetExportWrites;
use OCA\OpenRegister\Db\BulkJobMember;
use OCA\OpenRegister\Db\ExportProfile;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Export\ExportAuditRecorderInterface;
use OCA\OpenRegister\Service\Export\ExportProfileServiceInterface;
use OCA\OpenRegister\Service\Export\ExportProfileWriterInterface;
use OCA\OpenRegister\Service\Export\ExportRefusedException;
use OCA\OpenRegister\Service\Export\ExportRightService;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IUser;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use OCA\OpenRegister\Service\Export\ExportCompletion;
use OCA\OpenRegister\Service\Export\ExportRefusal;
use OCA\OpenRegister\Service\Export\ExportScope;
use OCA\OpenRegister\Exception\RefusalAnswer;

final class ExportWholeSetActionOutcomeTest extends TestCase {

	private ExportProfileServiceInterface&MockObject $profiles;

	private ExportProfileWriterInterface&MockObject $writer;

	private ExportRightService&MockObject $rights;

	private ExportAuditRecorderInterface&MockObject $recorder;

	private SchemaMapperInterface&MockObject $schemas;

	private IRootFolder&MockObject $rootFolder;

	protected function setUp(): void {
		$this->profiles = $this->createMock(ExportProfileServiceInterface::class);
		$this->writer = $this->createMock(ExportProfileWriterInterface::class);
		$this->rights = $this->createMock(ExportRightService::class);
		$this->recorder = $this->createMock(ExportAuditRecorderInterface::class);
		$this->schemas = $this->createMock(SchemaMapperInterface::class);
		$this->rootFolder = $this->createMock(IRootFolder::class);
	}//end setUp()

	private function action(): ExportWholeSetAction {
		return new ExportWholeSetAction(
			new WholeSetExportReads($this->profiles, $this->schemas, $this->rights),
			new WholeSetExportWrites($this->writer, $this->recorder, $this->rootFolder)
		);
	}//end action()

	private function profile(): ExportProfile {
		$profile = new ExportProfile();
		$profile->setName('Datawarehouse');
		$profile->setWholeSet(true);
		$profile->setFields((string)json_encode(['zaaknummer']));
		$profile->setValueMode(ExportProfile::MODE_STORED);

		return $profile;
	}//end profile()

	private function object(string $schema = '19'): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('zaak-1');
		$object->setRegister('7');
		$object->setSchema($schema);
		$object->setObject(['zaaknummer' => 'Z-001']);

		return $object;
	}//end object()

	private function actor(): IUser {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('eigenaar-1');

		return $user;
	}//end actor()

	/**
	 * Files: Exports/ exists and holds the schema's file, written to $path.
	 *
	 * @param string $path A temp file the row lands in.
	 *
	 * @return void
	 */
	private function files(string $path): void {
		$file = $this->createMock(File::class);
		$file->method('fopen')->willReturn(fopen($path, 'a'));
		$exports = $this->createMock(Folder::class);
		$exports->method('nodeExists')->willReturn(true);
		$exports->method('get')->willReturn($file);
		$userFolder = $this->createMock(Folder::class);
		$userFolder->method('nodeExists')->willReturn(true);
		$userFolder->method('get')->willReturn($exports);
		$this->rootFolder->method('getUserFolder')->willReturn($userFolder);
	}//end files()

	public function testAnUnreadableProfileFailsTheRow(): void {
		$this->profiles->method('find')->willThrowException(new RuntimeException('gone'));
		$this->rights->expects(self::never())->method('refusalForUid');

		$result = $this->action()->apply(step: new BulkStep(object: $this->object(), parameters: ['profileId' => 42], commit: true, actor: $this->actor()));

		self::assertSame(BulkJobMember::OUTCOME_FAILED, $result->getOutcome());
		self::assertSame('The export profile could not be read: gone', $result->getReason());
	}//end testAnUnreadableProfileFailsTheRow()

	public function testTheSchemaIsReadWithoutRbacAndHandedToTheRightForTheActor(): void {
		$this->profiles->method('find')->willReturn($this->profile());
		$schema = new Schema();
		$seen = [];
		$this->schemas->expects(self::once())->method('find')->willReturnCallback(
			function (string|int $id, ?array $_extend = [], bool $_rbac = true, bool $_multitenancy = true) use (&$seen, $schema): Schema {
				$seen = [$id, $_rbac, $_multitenancy];
				return $schema;
			}
		);
		// The row goes with it, so a row grant on the schema is decided against
		// this row (REQ-EXP-003): the job's members are not filtered by the
		// actor's read grant, the right is.
		$row = $this->object();
		$this->rights->expects(self::once())->method('refusalForUid')->with($schema, 'eigenaar-1', $row)->willReturn(null);
		$this->writer->method('csvLineFor')->willReturn("\"Z-001\"\n");

		$result = $this->action()->apply(step: new BulkStep(object: $row, parameters: ['profileId' => 42], commit: false, actor: $this->actor()));

		self::assertSame([19, false, false], $seen);
		self::assertSame(BulkJobMember::OUTCOME_APPLIED, $result->getOutcome());
		self::assertSame('Would be written to datawarehouse_schema-19.csv', $result->getReason());
	}//end testTheSchemaIsReadWithoutRbacAndHandedToTheRightForTheActor()

	public function testAnUnreadableSchemaReachesTheRightAsNull(): void {
		$this->profiles->method('find')->willReturn($this->profile());
		$this->schemas->method('find')->willThrowException(new RuntimeException('no table'));
		$this->rights->expects(self::once())->method('refusalForUid')->with(null, 'eigenaar-1')
			->willReturn(new ExportRefusedException('schema-unresolvable', 'An unreadable rule refuses.', new RefusalAnswer(statusCode: 403)));

		$result = $this->action()->apply(step: new BulkStep(object: $this->object(), parameters: ['profileId' => 42], commit: true, actor: $this->actor()));

		self::assertSame(BulkJobMember::OUTCOME_REFUSED, $result->getOutcome());
		self::assertSame('schema-unresolvable', $result->getReason());
	}//end testAnUnreadableSchemaReachesTheRightAsNull()

	public function testANonNumericSchemaIsNeverLookedUpAndNamesAnUnknownFile(): void {
		$this->profiles->method('find')->willReturn($this->profile());
		$this->schemas->expects(self::never())->method('find');
		$this->rights->method('refusalForUid')->willReturn(null);
		$this->writer->method('csvLineFor')->willReturn("\"Z-001\"\n");

		$result = $this->action()->apply(step: new BulkStep(object: $this->object('zaken'), parameters: ['profileId' => 42], commit: false, actor: $this->actor()));

		self::assertSame('Would be written to datawarehouse_schema-unknown.csv', $result->getReason());
	}//end testANonNumericSchemaIsNeverLookedUpAndNamesAnUnknownFile()

	public function testARefusalIsAuditedWithEveryFieldAndWritesNothing(): void {
		$this->profiles->method('find')->willReturn($this->profile());
		$this->rights->method('refusalForUid')->willReturn(new ExportRefusedException('export-right-missing', 'no export for you', new RefusalAnswer(statusCode: 403)));
		$this->recorder->expects(self::once())->method('recordRefusal')
			->with(
				new ExportRefusal(profile: 'Datawarehouse', rule: 'export-right-missing', reason: 'no export for you'),
				new ExportScope(register: 7, schema: 19, actorId: 'eigenaar-1')
			);
		$this->recorder->expects(self::never())->method('recordCompletion');
		$this->writer->expects(self::never())->method('csvLineFor');
		$this->rootFolder->expects(self::never())->method('getUserFolder');

		$result = $this->action()->apply(step: new BulkStep(object: $this->object(), parameters: ['profileId' => 42], commit: true, actor: $this->actor()));

		self::assertSame(BulkJobMember::OUTCOME_REFUSED, $result->getOutcome());
		self::assertSame('export-right-missing', $result->getReason());
	}//end testARefusalIsAuditedWithEveryFieldAndWritesNothing()

	public function testACommittedRowIsAppendedAndAuditedAsCompleted(): void {
		$this->profiles->method('find')->willReturn($this->profile());
		$this->rights->method('refusalForUid')->willReturn(null);
		$this->writer->method('csvLineFor')->willReturn("\"Z-001\"\n");
		$path = (string)tempnam(sys_get_temp_dir(), 'r19wholeset');
		$this->files($path);
		$this->recorder->expects(self::never())->method('recordRefusal');
		$this->recorder->expects(self::once())->method('recordCompletion')
			->with(
				new ExportCompletion(profile: 'Datawarehouse', rowCount: 1, format: 'csv', valueMode: ExportProfile::MODE_STORED),
				new ExportScope(register: 7, schema: 19, actorId: 'eigenaar-1')
			);

		$result = $this->action()->apply(step: new BulkStep(object: $this->object(), parameters: ['profileId' => 42], commit: true, actor: $this->actor()));

		self::assertSame(BulkJobMember::OUTCOME_APPLIED, $result->getOutcome());
		self::assertSame('Written to datawarehouse_schema-19.csv', $result->getReason());
		self::assertSame("\"Z-001\"\n", (string)file_get_contents($path));
		unlink($path);
	}//end testACommittedRowIsAppendedAndAuditedAsCompleted()

	public function testARowThatCannotBeWrittenFailsAndIsNotAuditedAsCompleted(): void {
		$this->profiles->method('find')->willReturn($this->profile());
		$this->rights->method('refusalForUid')->willReturn(null);
		$this->writer->method('csvLineFor')->willReturn("\"Z-001\"\n");
		$this->rootFolder->method('getUserFolder')->willThrowException(new RuntimeException('quota'));
		$this->recorder->expects(self::never())->method('recordCompletion');

		$result = $this->action()->apply(step: new BulkStep(object: $this->object(), parameters: ['profileId' => 42], commit: true, actor: $this->actor()));

		self::assertSame(BulkJobMember::OUTCOME_FAILED, $result->getOutcome());
		self::assertSame('The row could not be written: quota', $result->getReason());
	}//end testARowThatCannotBeWrittenFailsAndIsNotAuditedAsCompleted()

	/**
	 * Exports with the given target in it, and a fresh Exports folder created when it is missing.
	 *
	 * @param mixed $target       What the Exports folder answers for the file.
	 * @param bool  $exportsThere Whether the Exports folder exists.
	 *
	 * @return Folder&MockObject The user folder.
	 */
	private function exportsHolding(mixed $target, bool $exportsThere = true): Folder&MockObject {
		$exports = $this->createMock(Folder::class);
		$exports->method('nodeExists')->willReturn(true);
		$exports->method('get')->willReturn($target);
		$userFolder = $this->createMock(Folder::class);
		$userFolder->method('nodeExists')->with('Exports')->willReturn($exportsThere);
		$userFolder->method('get')->with('Exports')->willReturn($exports);
		$this->rootFolder->method('getUserFolder')->willReturn($userFolder);

		return $userFolder;
	}//end exportsHolding()

	/**
	 * Commit one row of the datawarehouse profile.
	 *
	 * @return \OCA\OpenRegister\BulkAction\BulkActionResult The row's outcome.
	 */
	private function commitOne(): \OCA\OpenRegister\BulkAction\BulkActionResult {
		$this->profiles->method('find')->willReturn($this->profile());
		$this->rights->method('refusalForUid')->willReturn(null);
		$this->writer->method('csvLineFor')->willReturn("\"Z-001\"\n");

		return $this->action()->apply(step: new BulkStep(object: $this->object(), parameters: ['profileId' => 42], commit: true, actor: $this->actor()));
	}//end commitOne()

	/**
	 * A target that is not a file fails the row; before, the row read as written and was audited as completed.
	 *
	 * @return void
	 */
	public function testATargetThatIsNotAFileFailsTheRow(): void {
		$this->exportsHolding(target: $this->createMock(Folder::class));
		$this->recorder->expects(self::never())->method('recordCompletion');

		$result = $this->commitOne();

		self::assertSame(BulkJobMember::OUTCOME_FAILED, $result->getOutcome());
		self::assertSame('The row could not be written: The path Exports/datawarehouse_schema-19.csv is not a file.', $result->getReason());
	}//end testATargetThatIsNotAFileFailsTheRow()

	/**
	 * A file that cannot be opened fails the row; before, the row read as written and was audited as completed.
	 *
	 * @return void
	 */
	public function testAFileThatCannotBeOpenedFailsTheRow(): void {
		$file = $this->createMock(File::class);
		$file->method('fopen')->willReturn(false);
		$this->exportsHolding(target: $file);
		$this->recorder->expects(self::never())->method('recordCompletion');

		$result = $this->commitOne();

		self::assertSame(BulkJobMember::OUTCOME_FAILED, $result->getOutcome());
		self::assertSame('The row could not be written: The file datawarehouse_schema-19.csv could not be opened for writing.', $result->getReason());
	}//end testAFileThatCannotBeOpenedFailsTheRow()

	/**
	 * An Exports path that is a file fails the row; a missing Exports folder is created.
	 *
	 * @return void
	 */
	public function testTheExportsFolderIsCreatedOrRefusedWhenItIsAFile(): void {
		$userFolder = $this->createMock(Folder::class);
		$userFolder->method('nodeExists')->willReturn(true);
		$userFolder->method('get')->willReturn($this->createMock(File::class));
		$this->rootFolder->method('getUserFolder')->willReturn($userFolder);

		$result = $this->commitOne();

		self::assertSame(BulkJobMember::OUTCOME_FAILED, $result->getOutcome());
		self::assertStringContainsString('The path Exports in this user\'s files is not a folder', (string)$result->getReason());
	}//end testTheExportsFolderIsCreatedOrRefusedWhenItIsAFile()

	/**
	 * A missing Exports folder is created before the row is written.
	 *
	 * @return void
	 */
	public function testAMissingExportsFolderIsCreated(): void {
		$path = (string)tempnam(sys_get_temp_dir(), 'r19wholeset');
		$file = $this->createMock(File::class);
		$file->method('fopen')->willReturn(fopen($path, 'a'));
		$this->exportsHolding(target: $file, exportsThere: false)->expects(self::once())->method('newFolder')->with('Exports');

		self::assertSame(BulkJobMember::OUTCOME_APPLIED, $this->commitOne()->getOutcome());
		self::assertSame("\"Z-001\"\n", (string)file_get_contents($path));
		unlink($path);
	}//end testAMissingExportsFolderIsCreated()
}//end class
