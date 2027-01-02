<?php

/**
 * Tests for DocumentMoveLedger: the mapping rows a document store move records.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\File
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/file-actions/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use OCA\OpenRegister\Db\DocumentMove;
use OCA\OpenRegister\Db\DocumentMoveMapper;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Service\File\DocumentCopyRun;
use OCP\Files\Folder;
use OCA\OpenRegister\Service\File\DocumentStoreMoveOptions;
use OCA\OpenRegister\Service\File\DocumentMoveTarget;
use OCA\OpenRegister\Service\File\DocumentMoveLedger;
use OCA\OpenRegister\Service\File\DocumentMoveOutcome;
use OCA\OpenRegister\Service\File\DocumentStore;
use OCA\OpenRegister\Service\File\DocumentStoreMoveGuard;
use OCA\OpenRegister\Service\File\DocumentStoreMoveRecords;
use OCP\Files\File;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The ledger builds each kind of row, inserts a new one, updates a known one and reads a switch.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[CoversClass(DocumentMoveLedger::class)]
#[UsesClass(DocumentCopyRun::class)]
#[UsesClass(DocumentMoveOutcome::class)]
#[UsesClass(DocumentStoreMoveRecords::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\DocumentMove::class)]
class DocumentMoveLedgerTest extends TestCase {

	/**
	 * The mapping mapper.
	 *
	 * @var DocumentMoveMapper&MockObject
	 */
	private DocumentMoveMapper&MockObject $moves;

	/**
	 * The ledger under test.
	 *
	 * @var DocumentMoveLedger
	 */
	private DocumentMoveLedger $ledger;

	/**
	 * Build the ledger over a mocked mapping.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->moves  = $this->createMock(DocumentMoveMapper::class);
		$this->ledger = new DocumentMoveLedger(
			records: new DocumentStoreMoveRecords(
				store: $this->createMock(DocumentStore::class),
				moves: $this->moves,
				guard: $this->createMock(DocumentStoreMoveGuard::class),
				registers: $this->createMock(RegisterMapperInterface::class),
			)
		);
	}//end setUp()

	/**
	 * Each builder gives the row shape the move records.
	 *
	 * @return void
	 */
	public function testBuildersGiveTheRowShapes(): void {
		$this->assertSame(
			['kind' => DocumentMove::KIND_FILE, 'old' => 7, 'state' => DocumentMove::STATE_REFUSED, 'reason' => 'why'],
			$this->ledger->refusedFile(fileId: 7, reason: 'why')
		);
		$this->assertSame(
			['kind' => DocumentMove::KIND_FOLDER, 'old' => 1, 'new' => 2, 'state' => DocumentMove::STATE_VERIFIED],
			$this->ledger->verifiedFolder(oldId: 1, newId: 2)
		);
		$this->assertSame(
			['kind' => DocumentMove::KIND_VERSION, 'old' => 3, 'new' => 4, 'sha' => 'abc', 'state' => DocumentMove::STATE_VERIFIED, 'time' => 99],
			$this->ledger->versionEntry(oldId: 3, newId: 4, version: ['time' => 99, 'sha' => 'abc'])
		);

		$source = $this->createMock(File::class);
		$source->method('getId')->willReturn(10);
		$copy = $this->createMock(File::class);
		$copy->method('getId')->willReturn(11);
		$this->assertSame(
			['kind' => DocumentMove::KIND_FILE, 'old' => 10, 'new' => 11, 'sha' => 'def', 'state' => DocumentMove::STATE_VERIFIED, 'reason' => null],
			$this->ledger->verifiedFile(verified: ['source' => $source, 'copy' => $copy, 'sha' => 'def'], reason: null)
		);
	}//end testBuildersGiveTheRowShapes()

	/**
	 * A new row is inserted and kept under its key; a known row is updated in place.
	 *
	 * @return void
	 */
	public function testRecordInsertsThenUpdates(): void {
		$run = new DocumentCopyRun(
			registerId: 5,
			rows: [],
			target: new DocumentMoveTarget(root: $this->createMock(Folder::class), keepsVersions: true, options: new DocumentStoreMoveOptions(target: 'x')),
			outcome: new DocumentMoveOutcome(registerId: 5, name: 'r')
		);
		$this->moves->expects($this->once())->method('insert')->willReturnCallback(
			static function (DocumentMove $row): DocumentMove {
				$row->setId(1);
				return $row;
			}
		);
		$this->moves->expects($this->once())->method('update')->willReturnArgument(0);

		$this->ledger->record(run: $run, entry: $this->ledger->refusedFile(fileId: 7, reason: 'first'));
		$key = DocumentCopyRun::key(kind: DocumentMove::KIND_FILE, oldId: 7);
		$this->assertSame(5, $run->rows[$key]->getRegisterId());
		$this->assertSame('first', $run->rows[$key]->getReason());

		$this->ledger->record(run: $run, entry: ['kind' => DocumentMove::KIND_FILE, 'old' => 7, 'new' => 8, 'sha' => 's', 'state' => DocumentMove::STATE_VERIFIED]);
		$this->assertSame(8, $run->rows[$key]->getNewId());
		$this->assertNull($run->rows[$key]->getReason());
		$this->assertSame(DocumentMove::STATE_VERIFIED, $run->rows[$key]->getState());
	}//end testRecordInsertsThenUpdates()

	/**
	 * A switched folder row matches on its old id and on its new id; other rows never do.
	 *
	 * @return void
	 */
	public function testIsSwitchedMatchesEitherSideOfASwitchedFolder(): void {
		$file = new DocumentMove();
		$file->setKind(DocumentMove::KIND_FILE);
		$file->setState(DocumentMove::STATE_SWITCHED);
		$file->setOldId(20);
		$folder = new DocumentMove();
		$folder->setKind(DocumentMove::KIND_FOLDER);
		$folder->setState(DocumentMove::STATE_SWITCHED);
		$folder->setOldId(30);
		$folder->setNewId(31);
		$this->moves->method('forRegister')->willReturn([$file, $folder]);

		$this->assertTrue($this->ledger->isSwitched(registerId: 1, folderId: 30));
		$this->assertTrue($this->ledger->isSwitched(registerId: 1, folderId: 31));
		$this->assertFalse($this->ledger->isSwitched(registerId: 1, folderId: 20));
		$this->assertCount(2, $this->ledger->indexRows(registerId: 1));
	}//end testIsSwitchedMatchesEitherSideOfASwitchedFolder()
}//end class
