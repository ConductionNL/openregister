<?php

/**
 * Unit tests for ExportWholeSetAction — the datawarehouse extract as a bulk act.
 *
 * The rehearsal is the case worth guarding: the bulk engine calls the same
 * method to preview and to commit, and a preview that wrote rows would be a
 * promise rather than a rehearsal. The second is the flag: a filtered profile
 * carrying `wholeSet` is a report somebody mislabelled, and running it over
 * every register overnight is the wrong answer to it.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\BulkAction
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/data-import-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\BulkAction;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable Squiz.Commenting.VariableComment.Missing -- typed PHPUnit doubles, the type IS the documentation.

use OCA\OpenRegister\BulkAction\BulkStep;
use OCA\OpenRegister\BulkAction\ExportWholeSetAction;
use OCA\OpenRegister\BulkAction\WholeSetExportReads;
use OCA\OpenRegister\BulkAction\WholeSetExportWrites;
use OCA\OpenRegister\Db\BulkJobMember;
use OCA\OpenRegister\Db\ExportProfile;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Export\ExportAuditRecorder;
use OCA\OpenRegister\Service\Export\ExportProfileService;
use OCA\OpenRegister\Service\Export\ExportProfileWriter;
use OCA\OpenRegister\Service\Export\ExportRefusedException;
use OCA\OpenRegister\Service\Export\ExportRightService;
use OCA\OpenRegister\Service\Export\ExportRunFile;
use OCA\OpenRegister\Service\Export\ExportRunOrigin;
use OCA\OpenRegister\Service\Export\ExportRunRecorder;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IUser;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use OCA\OpenRegister\Exception\RefusalAnswer;

final class ExportWholeSetActionTest extends TestCase {
	private ExportProfileService&MockObject $profiles;

	private ExportProfileWriter&MockObject $writer;

	private ExportRightService&MockObject $rights;

	private ExportAuditRecorder&MockObject $recorder;

	private IRootFolder&MockObject $rootFolder;

	protected function setUp(): void {
		$this->profiles = $this->createMock(ExportProfileService::class);
		$this->writer = $this->createMock(ExportProfileWriter::class);
		$this->rights = $this->createMock(ExportRightService::class);
		$this->recorder = $this->createMock(ExportAuditRecorder::class);
		$this->rootFolder = $this->createMock(IRootFolder::class);
	}//end setUp()

	private function action(): ExportWholeSetAction {
		return new ExportWholeSetAction(
			new WholeSetExportReads($this->profiles, $this->createMock(SchemaMapper::class), $this->rights),
			new WholeSetExportWrites($this->writer, $this->recorder, $this->rootFolder)
		);
	}//end action()

	private function profile(bool $wholeSet, ?string $filters = null): ExportProfile {
		$profile = new ExportProfile();
		$profile->setName('Datawarehouse');
		$profile->setWholeSet($wholeSet);
		$profile->setFilters($filters);
		$profile->setFields((string)json_encode(['zaaknummer']));
		$profile->setValueMode(ExportProfile::MODE_STORED);

		return $profile;
	}//end profile()

	private function object(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('zaak-1');
		$object->setRegister('7');
		$object->setSchema('19');
		$object->setObject(['zaaknummer' => 'Z-001']);

		return $object;
	}//end object()

	private function actor(): IUser {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('eigenaar-1');

		return $user;
	}//end actor()

	public function testTheActionIsRegisteredUnderAStableId(): void {
		self::assertSame('openregister:export-whole-set', $this->action()->getId());
		self::assertFalse($this->action()->requiresJustification());
		self::assertSame([], $this->action()->getGuards());
	}//end testTheActionIsRegisteredUnderAStableId()

	public function testAJobWithoutAProfileIsRefusedBeforeItIsCreated(): void {
		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('profileId');

		$this->action()->validateParameters([]);
	}//end testAJobWithoutAProfileIsRefusedBeforeItIsCreated()

	public function testAFilteredProfileIsNotAWholeSetJob(): void {
		$this->profiles->method('find')->willReturn(
			$this->profile(true, (string)json_encode(['status' => 'open']))
		);

		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('not a whole-set profile');

		$this->action()->validateParameters(['profileId' => 42]);
	}//end testAFilteredProfileIsNotAWholeSetJob()

	public function testAWholeSetProfileIsAccepted(): void {
		$this->expectNotToPerformAssertions();

		$this->profiles->method('find')->willReturn($this->profile(true));

		$this->action()->validateParameters(['profileId' => 42]);

	}//end testAWholeSetProfileIsAccepted()

	public function testTheRehearsalWritesNothing(): void {
		$this->profiles->method('find')->willReturn($this->profile(true));
		$this->rights->method('refusalForUid')->willReturn(null);
		$this->writer->method('csvLineFor')->willReturn("\"Z-001\"\n");

		// The one assertion that separates a rehearsal from a commit.
		$this->rootFolder->expects(self::never())->method('getUserFolder');
		$this->recorder->expects(self::never())->method('recordCompletion');

		$result = $this->action()->apply(step: new BulkStep(object: $this->object(), parameters: ['profileId' => 42], commit: false, actor: $this->actor()));

		self::assertSame(BulkJobMember::OUTCOME_APPLIED, $result->getOutcome());
		self::assertStringContainsString('Would be written', (string)$result->getReason());
	}//end testTheRehearsalWritesNothing()

	public function testAnObjectTheProfileCannotProjectIsSkippedNotFailed(): void {
		$this->profiles->method('find')->willReturn($this->profile(true));
		$this->rights->method('refusalForUid')->willReturn(null);
		$this->writer->method('csvLineFor')->willReturn('');

		$result = $this->action()->apply(step: new BulkStep(object: $this->object(), parameters: ['profileId' => 42], commit: true, actor: $this->actor()));

		self::assertSame(BulkJobMember::OUTCOME_SKIPPED, $result->getOutcome());
	}//end testAnObjectTheProfileCannotProjectIsSkippedNotFailed()

	public function testARowTheActorMayNotExportIsRefusedAndRecorded(): void {
		$this->profiles->method('find')->willReturn($this->profile(true));
		$this->rights->method('refusalForUid')->willReturn(
			new ExportRefusedException('export-right-missing', 'no export for you', new RefusalAnswer(statusCode: 403))
		);
		$this->recorder->expects(self::once())->method('recordRefusal');
		$this->rootFolder->expects(self::never())->method('getUserFolder');

		$result = $this->action()->apply(step: new BulkStep(object: $this->object(), parameters: ['profileId' => 42], commit: true, actor: $this->actor()));

		self::assertSame(BulkJobMember::OUTCOME_REFUSED, $result->getOutcome());
		self::assertSame('export-right-missing', $result->getReason());
	}//end testARowTheActorMayNotExportIsRefusedAndRecorded()

	public function testAJobWithNoActorIsRefusedRatherThanRunningAsNobody(): void {
		$result = $this->action()->apply(step: new BulkStep(object: $this->object(), parameters: ['profileId' => 42], commit: true, actor: null));

		self::assertSame(BulkJobMember::OUTCOME_REFUSED, $result->getOutcome());
		self::assertSame('not-authenticated', $result->getReason());
	}//end testAJobWithNoActorIsRefusedRatherThanRunningAsNobody()

	public function testACommittedRowGrowsTheRunOfItsFile(): void {
		$profile = $this->profile(true);
		$profile->setRetentionDays(30);
		$this->profiles->method('find')->willReturn($profile);
		$this->rights->method('refusalForUid')->willReturn(null);
		$this->writer->method('csvLineFor')->willReturn("\"Z-001\"\n");
		$this->writer->method('csvOpeningFor')->willReturn("#meta\n\"zaaknummer\"\n");

		$path = (string)tempnam(sys_get_temp_dir(), 'wholeset');
		$stream = fopen($path, 'a');
		$file = $this->createMock(File::class);
		$file->method('getId')->willReturn(4242);
		$file->method('getPath')->willReturn('/eigenaar-1/files/Exports/datawarehouse_schema-19.csv');
		$file->method('fopen')->willReturn($stream);

		$exports = $this->createMock(Folder::class);
		$exports->method('nodeExists')->willReturn(true);
		$exports->method('get')->willReturn($file);

		$userFolder = $this->createMock(Folder::class);
		$userFolder->method('nodeExists')->willReturn(true);
		$userFolder->method('get')->willReturn($exports);
		$this->rootFolder->method('getUserFolder')->willReturn($userFolder);

		$runs = $this->createMock(ExportRunRecorder::class);
		$runs->expects(self::once())->method('recordAppended')->with(
			new ExportRunOrigin(source: 'whole-set', actor: 'eigenaar-1', profile: 'Datawarehouse'),
			'csv',
			new ExportRunFile(
				filename: 'datawarehouse_schema-19.csv',
				fileId: 4242,
				filePath: '/eigenaar-1/files/Exports/datawarehouse_schema-19.csv'
			),
			30 * 86400
		);

		$action = new ExportWholeSetAction(
			new WholeSetExportReads($this->profiles, $this->createMock(SchemaMapper::class), $this->rights),
			new WholeSetExportWrites($this->writer, $this->recorder, $this->rootFolder, $runs)
		);
		$result = $action->apply(step: new BulkStep(object: $this->object(), parameters: ['profileId' => 42], commit: true, actor: $this->actor()));

		self::assertSame(BulkJobMember::OUTCOME_APPLIED, $result->getOutcome());
		self::assertSame("\"Z-001\"\n", (string)file_get_contents($path));
		unlink($path);
	}//end testACommittedRowGrowsTheRunOfItsFile()

	public function testARunThatCannotBeRecordedDoesNotFailTheRow(): void {
		$this->profiles->method('find')->willReturn($this->profile(true));
		$this->rights->method('refusalForUid')->willReturn(null);
		$this->writer->method('csvLineFor')->willReturn("\"Z-001\"\n");

		$file = $this->createMock(File::class);
		$file->method('getId')->willReturn(4242);
		$file->method('getPath')->willReturn('/x.csv');
		$file->method('fopen')->willReturn(fopen('php://memory', 'w+'));
		$exports = $this->createMock(Folder::class);
		$exports->method('nodeExists')->willReturn(true);
		$exports->method('get')->willReturn($file);
		$userFolder = $this->createMock(Folder::class);
		$userFolder->method('nodeExists')->willReturn(true);
		$userFolder->method('get')->willReturn($exports);
		$this->rootFolder->method('getUserFolder')->willReturn($userFolder);

		$runs = $this->createMock(ExportRunRecorder::class);
		$runs->method('recordAppended')->willThrowException(new \RuntimeException('table missing'));

		$action = new ExportWholeSetAction(
			new WholeSetExportReads($this->profiles, $this->createMock(SchemaMapper::class), $this->rights),
			new WholeSetExportWrites($this->writer, $this->recorder, $this->rootFolder, $runs)
		);

		$step = new BulkStep(object: $this->object(), parameters: ['profileId' => 42], commit: true, actor: $this->actor());
		self::assertSame(BulkJobMember::OUTCOME_APPLIED, $action->apply(step: $step)->getOutcome());
	}//end testARunThatCannotBeRecordedDoesNotFailTheRow()
}//end class
