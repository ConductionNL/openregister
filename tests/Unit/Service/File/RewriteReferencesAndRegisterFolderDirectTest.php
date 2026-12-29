<?php

/**
 * Direct tests for DocumentStoreMove::rewriteReferences and FolderManagementHandler::deleteRegisterFolder.
 *
 * The rewrite was only reached through move(), the folder removal only
 * through the register delete path. Both are called by name here: the rewrite
 * writes every reference column of the node's kind in one transaction and rolls
 * it all back on a failure; the register folder is removed only when it is a
 * register folder no other register records.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 * @spec openspec/specs/file-actions/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterFolderRecordsInterface;
use OCA\OpenRegister\Service\File\DocumentMoveOutcome;
use OCA\OpenRegister\Service\File\DocumentRegisterMove;
use OCA\OpenRegister\Service\File\DocumentReferenceMap;
use OCA\OpenRegister\Service\File\FolderManagementHandler;
use OCA\OpenRegister\Service\File\FolderManagementHandlerServices;
use OCA\OpenRegister\Service\File\FolderSignals;
use OCA\OpenRegister\Service\File\FolderCaller;
use OCA\OpenRegister\Service\File\FolderRecordMappers;
use OCA\OpenRegister\Service\File\FolderTree;
use OCA\OpenRegister\Tests\Unit\Support\FolderDenialAuditDispatcher;
use OCP\Files\Config\IUserMountCache;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

class RewriteReferencesAndRegisterFolderDirectTest extends TestCase {
	use DocumentStoreMoveFixtureTrait;

	/**
	 * @var RegisterFolderRecordsInterface&MockObject Which register records a folder.
	 */
	private RegisterFolderRecordsInterface&MockObject $recorder;

	/**
	 * @var IRootFolder&MockObject Where a folder id is looked up.
	 */
	private IRootFolder&MockObject $rootFolder;

	/**
	 * @var LoggerInterface&MockObject Records why a folder is kept or removed.
	 */
	private LoggerInterface&MockObject $logger;

	protected function setUp(): void {
		$this->setUpMove();
		$this->recorder = $this->createMock(RegisterFolderRecordsInterface::class);
		$this->rootFolder = $this->createMock(IRootFolder::class);
		$this->logger = $this->createMock(LoggerInterface::class);
	}//end setUp()

	private function outcome(): DocumentMoveOutcome {
		return new DocumentMoveOutcome(registerId: 5, name: 'Woo', state: DocumentMoveOutcome::SWITCHED);
	}//end outcome()

	/**
	 * @return array{moved: array<int, int>, kinds: array<int, string>, withoutVersions: array<int, int>}
	 */
	private static function copy(): array {
		return [
			'moved' => [10 => 210, 101 => 301],
			'kinds' => [10 => DocumentReferenceMap::KIND_FOLDER, 101 => DocumentReferenceMap::KIND_FILE],
			'withoutVersions' => [101 => 101],
		];
	}//end copy()

	public function testEveryColumnOfTheNodesKindIsRewrittenInOneCommittedTransaction(): void {
		$this->db->expects($this->once())->method('beginTransaction');
		$this->db->expects($this->once())->method('commit');
		$this->db->expects($this->never())->method('rollBack');
		$this->objects->expects($this->once())->method('rewrite')
			->with($this->registers[0], [10 => 210, 101 => 301], [101 => 101])
			->willReturn(3);
		$outcome = $this->outcome();

		$changed = $this->move()->rewriteReferences(move: new DocumentRegisterMove(register: $this->registers[0], outcome: $outcome), copy: self::copy());

		$this->assertSame(3, $changed);
		$this->assertFalse($outcome->isRefused());
		$this->assertContains('openregister_registers SET folder=210 WHERE folder=10', $this->updates);
		$this->assertContains('openregister_objects SET folder=210 WHERE folder=10', $this->updates);
		$this->assertContains('openregister_file_texts SET file_id=301 WHERE file_id=101', $this->updates);
		$this->assertContains('openregister_chunks SET source_id=301 WHERE source_id=101 AND source_type=file', $this->updates);
		$this->assertContains('openregister_custody SET copy_file_id=301 WHERE copy_file_id=101', $this->updates);
		$this->assertNotContains('openregister_file_texts SET file_id=210 WHERE file_id=10', $this->updates, 'A folder id never lands in a file column.');
		$this->assertNotContains('openregister_registers SET folder=301 WHERE folder=101', $this->updates, 'A file id never lands in a folder column.');
		$expected = 0;
		foreach ((new DocumentReferenceMap())->columns() as $column) {
			$expected++;
		}

		$this->assertCount($expected, $this->updates, 'One statement per column: each node goes to the columns of its own kind.');
	}//end testEveryColumnOfTheNodesKindIsRewrittenInOneCommittedTransaction()

	public function testAFailedRewriteRollsBackAndRefusesTheRegister(): void {
		$this->db->expects($this->once())->method('beginTransaction');
		$this->db->expects($this->never())->method('commit');
		$this->db->expects($this->once())->method('rollBack');
		$this->objects->method('rewrite')->willThrowException(new RuntimeException('the object table is locked'));
		$outcome = $this->outcome();

		$changed = $this->move()->rewriteReferences(move: new DocumentRegisterMove(register: $this->registers[0], outcome: $outcome), copy: self::copy());

		$this->assertSame(0, $changed);
		$this->assertSame(DocumentMoveOutcome::REFUSED, $outcome->state);
		$this->assertSame(['The references could not be rewritten: the object table is locked'], $outcome->refusals);
	}//end testAFailedRewriteRollsBackAndRefusesTheRegister()

	public function testAMissingTableIsSkippedAndTheTablesAfterItAreStillRewritten(): void {
		$recording = $this->db;
		$this->db = $this->createMock(\OCP\IDBConnection::class);
		$this->db->method('tableExists')->willReturnCallback(fn (string $table): bool => $table !== 'openregister_chunks');
		$this->db->method('getQueryBuilder')->willReturnCallback(fn () => $recording->getQueryBuilder());
		$this->objects->method('rewrite')->willReturn(1);
		$outcome = $this->outcome();

		$changed = $this->move()->rewriteReferences(move: new DocumentRegisterMove(register: $this->registers[0], outcome: $outcome), copy: self::copy());

		$this->assertSame(1, $changed);
		$this->assertFalse($outcome->isRefused());
		$this->assertSame([], preg_grep('/^openregister_chunks /', $this->updates));
		$this->assertContains('openregister_custody SET copy_file_id=301 WHERE copy_file_id=101', $this->updates);
	}//end testAMissingTableIsSkippedAndTheTablesAfterItAreStillRewritten()

	public function testNothingMovedRewritesNoColumnButStillAsksTheObjects(): void {
		$this->objects->expects($this->once())->method('rewrite')->willReturn(0);
		$outcome = $this->outcome();

		$changed = $this->move()->rewriteReferences(
			move: new DocumentRegisterMove(register: $this->registers[0], outcome: $outcome),
			copy: ['moved' => [], 'kinds' => [], 'withoutVersions' => []]
		);

		$this->assertSame(0, $changed);
		$this->assertSame([], $this->updates);
		$this->assertFalse($outcome->isRefused());
	}//end testNothingMovedRewritesNoColumnButStillAsksTheObjects()

	private function handler(): FolderManagementHandler {
		return new FolderManagementHandler(
			services: new FolderManagementHandlerServices(
				tree: new FolderTree($this->rootFolder, $this->createMock(IUserMountCache::class)),
				records: new FolderRecordMappers(
					$this->createMock(MagicMapperInterface::class),
					$this->createMock(RegisterMapperInterface::class),
					$this->recorder
				),
				caller: new FolderCaller(
					$this->createMock(IUserSession::class),
					$this->createMock(IGroupManager::class)
				),
				signals: new FolderSignals(
					$this->logger,
					new FolderDenialAuditDispatcher($this->createMock(AuditTrailMapper::class), $this->logger)
				)
			)
		);
	}//end handler()

	private static function registerWithFolder(?string $folder): Register {
		$register = new Register();
		$register->setId(7);
		$register->setFolder($folder);
		return $register;
	}//end registerWithFolder()

	private function folderAt(string $path): Folder&MockObject {
		$folder = $this->createMock(Folder::class);
		$folder->method('getPath')->willReturn($path);
		$this->rootFolder->method('getById')->with(42)->willReturn([$folder]);
		return $folder;
	}//end folderAt()

	public function testAFolderlessRegisterKeepsEverythingAndAsksNobody(): void {
		$this->recorder->expects($this->never())->method('isRecordedByAnotherRegister');
		$this->rootFolder->expects($this->never())->method('getById');

		foreach ([null, '', 'Woo', '4 2'] as $folder) {
			$this->assertFalse($this->handler()->deleteRegisterFolder(register: self::registerWithFolder(folder: $folder)));
		}
	}//end testAFolderlessRegisterKeepsEverythingAndAsksNobody()

	public function testAFolderAnotherRegisterRecordsIsKept(): void {
		$this->recorder->expects($this->once())->method('isRecordedByAnotherRegister')->with('42', 7)->willReturn(true);
		$this->rootFolder->expects($this->never())->method('getById');
		$this->logger->expects($this->once())->method('info')
			->with($this->stringContains('Kept folder 42 of deleted register 7: another register records it'));

		$this->assertFalse($this->handler()->deleteRegisterFolder(register: self::registerWithFolder(folder: '42')));
	}//end testAFolderAnotherRegisterRecordsIsKept()

	public function testTheRegistersOwnFolderIsDeleted(): void {
		$this->recorder->method('isRecordedByAnotherRegister')->willReturn(false);
		$folder = $this->folderAt(path: '/openregister/files/Open Registers/Woo');
		$folder->expects($this->once())->method('delete');
		$this->logger->expects($this->once())->method('info')
			->with($this->stringContains('Removed folder 42 of deleted register 7'));

		$this->assertTrue($this->handler()->deleteRegisterFolder(register: self::registerWithFolder(folder: '42')));
	}//end testTheRegistersOwnFolderIsDeleted()

	public function testAFolderOutsideTheRegisterLevelIsKept(): void {
		$this->recorder->method('isRecordedByAnotherRegister')->willReturn(false);
		foreach (['/openregister/files/Open Registers/Woo/obj-1', '/alice/files/Private', '/openregister/files/Open Registers'] as $path) {
			$this->rootFolder = $this->createMock(IRootFolder::class);
			$folder = $this->folderAt(path: $path);
			$folder->expects($this->never())->method('delete');

			$this->assertFalse($this->handler()->deleteRegisterFolder(register: self::registerWithFolder(folder: '42')), $path);
		}
	}//end testAFolderOutsideTheRegisterLevelIsKept()

	public function testAFileOrAMissingNodeIsKeptWithAWarning(): void {
		$this->recorder->method('isRecordedByAnotherRegister')->willReturn(false);
		$file = $this->createMock(File::class);
		$file->method('getPath')->willReturn('/openregister/files/Open Registers/Woo');
		$file->expects($this->never())->method('delete');
		$this->rootFolder->method('getById')->willReturnOnConsecutiveCalls([$file], []);
		$this->logger->expects($this->exactly(2))->method('warning')
			->with($this->stringContains('Kept folder 42 of deleted register 7: it is not a register folder'));

		$this->assertFalse($this->handler()->deleteRegisterFolder(register: self::registerWithFolder(folder: '42')));
		$this->assertFalse($this->handler()->deleteRegisterFolder(register: self::registerWithFolder(folder: '42')));
	}//end testAFileOrAMissingNodeIsKeptWithAWarning()
}//end class
