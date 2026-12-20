<?php

/**
 * ExportSelectionAction: the Tables page's export as a bulk job.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\BulkAction
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-05-tables-bulk-jobs-and-file-search/specs/bulk-action-jobs/spec.md#requirement-the-tables-page-runs-bulk-actions-as-jobs
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\BulkAction;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable Squiz.Commenting.VariableComment.Missing -- typed PHPUnit doubles, the type IS the documentation.

use OCA\OpenRegister\BulkAction\BulkStep;
use OCA\OpenRegister\BulkAction\ExportFileAppender;
use OCA\OpenRegister\BulkAction\ExportSelectionAction;
use OCA\OpenRegister\Db\BulkJobMember;
use OCA\OpenRegister\Db\ExportProfile;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Export\ExportProfileWriter;
use OCA\OpenRegister\Service\Export\ExportRefusedException;
use OCA\OpenRegister\Service\Export\ExportRightService;
use OCA\OpenRegister\Service\Export\ProfileProjection;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IUser;
use OCP\Lock\LockedException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class ExportSelectionActionTest extends TestCase {
	private ExportProfileWriter&MockObject $writer;

	private ExportRightService&MockObject $rights;

	private SchemaMapper&MockObject $schemas;

	private IRootFolder&MockObject $rootFolder;

	protected function setUp(): void {
		$this->writer = $this->createMock(ExportProfileWriter::class);
		$this->rights = $this->createMock(ExportRightService::class);
		$this->schemas = $this->createMock(SchemaMapper::class);
		$this->rootFolder = $this->createMock(IRootFolder::class);

		$schema = new Schema();
		$schema->setProperties(['zaaknummer' => ['type' => 'string'], 'prioriteit' => ['type' => 'string']]);
		$this->schemas->method('find')->willReturn($schema);
	}//end setUp()

	private function action(): ExportSelectionAction {
		return new ExportSelectionAction($this->writer, $this->rights, $this->schemas, new ExportFileAppender($this->rootFolder, $this->writer));
	}//end action()

	private function object(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('zaak-1');
		$object->setRegister('7');
		$object->setSchema('19');
		$object->setObject(['zaaknummer' => 'Z-001', 'prioriteit' => 'hoog']);

		return $object;
	}//end object()

	private function actor(): IUser {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('behandelaar-1');

		return $user;
	}//end actor()

	private function step(bool $commit, array $parameters = ['fileName' => 'tables-zaken-20261205']): BulkStep {
		return new BulkStep(object: $this->object(), parameters: $parameters, commit: $commit, actor: $this->actor());
	}//end step()

	public function testTheActionIsRegisteredUnderAStableIdAndNeedsNoReason(): void {
		self::assertSame('openregister:export-selection', $this->action()->getId());
		self::assertFalse($this->action()->requiresJustification());
		self::assertSame([], $this->action()->getGuards());
	}//end testTheActionIsRegisteredUnderAStableIdAndNeedsNoReason()

	public function testAJobWithoutAFileNameIsRefusedBeforeItIsCreated(): void {
		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('fileName');

		$this->action()->validateParameters([]);
	}//end testAJobWithoutAFileNameIsRefusedBeforeItIsCreated()

	public function testAFileNameThatClimbsOutOfTheFolderIsRefused(): void {
		$this->expectException(\InvalidArgumentException::class);

		$this->action()->validateParameters(['fileName' => '../../config']);
	}//end testAFileNameThatClimbsOutOfTheFolderIsRefused()

	public function testAFileNameWithALineEndingIsRefused(): void {
		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('fileName');

		$this->action()->validateParameters(['fileName' => "tables-zaken\n"]);
	}//end testAFileNameWithALineEndingIsRefused()

	public function testThePreviewWritesNothingAndNamesTheFile(): void {
		$this->rights->method('refusalForUid')->willReturn(null);
		$this->writer->method('csvLineFor')->willReturn("\"zaak-1\",\"Z-001\",\"hoog\"\n");
		$this->rootFolder->expects(self::never())->method('getUserFolder');

		$result = $this->action()->apply(step: $this->step(false));

		self::assertSame(BulkJobMember::OUTCOME_APPLIED, $result->getOutcome());
		self::assertSame('Would be written to Exports/tables-zaken-20261205.csv', $result->getReason());
	}//end testThePreviewWritesNothingAndNamesTheFile()

	public function testTheColumnsAreTheUuidAndTheSchemaPropertiesInOrder(): void {
		$this->rights->method('refusalForUid')->willReturn(null);
		$seen = null;
		$this->writer->method('csvLineFor')->willReturnCallback(
			static function (ProfileProjection $projection) use (&$seen): string {
				$seen = $projection->profile;

				return "x\n";
			}
		);

		$this->action()->apply(step: $this->step(false));

		self::assertInstanceOf(ExportProfile::class, $seen);
		self::assertSame(['@self.uuid', 'zaaknummer', 'prioriteit'], $seen->getFieldsArray());
		self::assertSame(ExportProfile::MODE_STORED, $seen->getValueMode());
	}//end testTheColumnsAreTheUuidAndTheSchemaPropertiesInOrder()

	public function testARowTheActorMayNotExportIsRefused(): void {
		$this->rights->method('refusalForUid')->willReturn(
			new ExportRefusedException('export-right-missing', 'no export for you', 403)
		);
		$this->writer->expects(self::never())->method('csvLineFor');

		$result = $this->action()->apply(step: $this->step(true));

		self::assertSame(BulkJobMember::OUTCOME_REFUSED, $result->getOutcome());
		self::assertSame('export-right-missing', $result->getReason());
	}//end testARowTheActorMayNotExportIsRefused()

	public function testTheRightIsAskedAboutTheRowSoARowGrantDecidesIt(): void {
		// A selection holds the rows the actor picked; a row grant on the
		// schema is decided against each one (REQ-EXP-003).
		$step = $this->step(false);
		$this->rights->expects(self::once())->method('refusalForUid')
			->with(self::anything(), self::anything(), $step->object)
			->willReturn(null);
		$this->writer->method('csvLineFor')->willReturn("x\n");

		self::assertSame(BulkJobMember::OUTCOME_APPLIED, $this->action()->apply(step: $step)->getOutcome());
	}//end testTheRightIsAskedAboutTheRowSoARowGrantDecidesIt()

	public function testAJobWithNoActorIsRefused(): void {
		$result = $this->action()->apply(
			step: new BulkStep(object: $this->object(), parameters: ['fileName' => 'x'], commit: true, actor: null)
		);

		self::assertSame(BulkJobMember::OUTCOME_REFUSED, $result->getOutcome());
		self::assertSame('not-authenticated', $result->getReason());
	}//end testAJobWithNoActorIsRefused()

	public function testCommittedRowsOfOneJobAppendToOneFileUnderItsOpening(): void {
		$this->rights->method('refusalForUid')->willReturn(null);
		$this->writer->method('csvLineFor')->willReturn("\"zaak-1\",\"Z-001\",\"hoog\"\n");
		$this->writer->method('csvOpeningFor')->willReturn("#meta\n\"@self.uuid\",\"zaaknummer\",\"prioriteit\"\n");

		$path = (string)tempnam(sys_get_temp_dir(), 'selection');
		$file = $this->createMock(File::class);
		$file->method('fopen')->willReturnCallback(static fn () => fopen($path, 'a'));

		$created = false;
		$folder = $this->createMock(Folder::class);
		$folder->method('nodeExists')->willReturnCallback(static function () use (&$created): bool {
			return $created;
		});
		$folder->expects(self::once())->method('newFile')->willReturnCallback(
			static function (string $path0, string $content) use (&$created, $path, $file): File {
				file_put_contents($path, $content);
				$created = true;

				return $file;
			}
		);
		$folder->method('get')->willReturn($file);

		$userFolder = $this->createMock(Folder::class);
		$userFolder->method('nodeExists')->willReturn(true);
		$userFolder->method('get')->with('Exports')->willReturn($folder);
		$this->rootFolder->method('getUserFolder')->with('behandelaar-1')->willReturn($userFolder);

		$first = $this->action()->apply(step: $this->step(true));
		$second = $this->action()->apply(step: $this->step(true));

		self::assertSame(BulkJobMember::OUTCOME_APPLIED, $first->getOutcome());
		self::assertSame('Written to Exports/tables-zaken-20261205.csv', $second->getReason());
		self::assertSame(
			"#meta\n\"@self.uuid\",\"zaaknummer\",\"prioriteit\"\n\"zaak-1\",\"Z-001\",\"hoog\"\n\"zaak-1\",\"Z-001\",\"hoog\"\n",
			file_get_contents($path)
		);
		unlink($path);
	}//end testCommittedRowsOfOneJobAppendToOneFileUnderItsOpening()

	public function testARowWaitsWhileSomeoneReadsTheFile(): void {
		$this->rights->method('refusalForUid')->willReturn(null);
		$this->writer->method('csvLineFor')->willReturn("\"zaak-1\"\n");

		$path = (string)tempnam(sys_get_temp_dir(), 'selection');
		$calls = 0;
		$file = $this->createMock(File::class);
		$file->method('fopen')->willReturnCallback(static function () use (&$calls, $path) {
			$calls++;
			if ($calls === 1) {
				throw new LockedException('Exports/tables-zaken-20261205.csv');
			}

			return fopen($path, 'a');
		});

		$folder = $this->createMock(Folder::class);
		$folder->method('nodeExists')->willReturn(true);
		$folder->method('get')->willReturn($file);
		$userFolder = $this->createMock(Folder::class);
		$userFolder->method('nodeExists')->willReturn(true);
		$userFolder->method('get')->with('Exports')->willReturn($folder);
		$this->rootFolder->method('getUserFolder')->willReturn($userFolder);

		$result = $this->action()->apply(step: $this->step(true));

		self::assertSame(BulkJobMember::OUTCOME_APPLIED, $result->getOutcome());
		self::assertSame(2, $calls);
		self::assertSame("\"zaak-1\"\n", file_get_contents($path));
		unlink($path);
	}//end testARowWaitsWhileSomeoneReadsTheFile()
}//end class
