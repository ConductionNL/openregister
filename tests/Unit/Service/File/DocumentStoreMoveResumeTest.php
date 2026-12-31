<?php

/**
 * DocumentStoreMove: a re-run resumes from its mapping rows, earlier versions
 * the target lost or changed stop the file, the dry run names a versioned
 * file a version-less target cannot keep, a link that cannot keep its token
 * is refused, and a target that does not exist is refused.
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
use OCA\OpenRegister\Service\File\DocumentMoveOutcome;
use OCA\OpenRegister\Service\File\DocumentRegisterMove;
use OCA\OpenRegister\Service\File\DocumentMoveTarget;
use OCA\OpenRegister\Service\File\DocumentStoreMoveOptions;
use OCP\Files\Node;
use OCP\IDBConnection;
use OCP\Share\IShare;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\File\DocumentStoreMove::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\DocumentCopyRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\DocumentMoveOutcome::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\DocumentStoreMoveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\DocumentStoreMovePlatform::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\DocumentStore::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\DocumentStoreMoveGuard::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\DocumentReferenceMap::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\DocumentStreamHash::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\DocumentStoreMoveRecords::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\DocumentStoreMoveContent::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\DocumentMoveTarget::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\DocumentCopyInto::class)]
#[UsesClass(\OCA\OpenRegister\Db\DocumentMove::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[CoversClass(\OCA\OpenRegister\Service\File\DocumentColumnRewriter::class)]
#[CoversClass(\OCA\OpenRegister\Service\File\DocumentMoveLedger::class)]
#[CoversClass(\OCA\OpenRegister\Service\File\DocumentShareCarrier::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\DocumentRegisterMove::class)]
final class DocumentStoreMoveResumeTest extends TestCase {
	use DocumentStoreMoveFixtureTrait;

	/**
	 * The copy of besluit.pdf: the register folder, the object folder, then the first file.
	 */
	private const BESLUIT_COPY_ID = 9002;

	/**
	 * Build the Woo register's tree and the new store.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->setUpMove();
	}//end setUp()

	/**
	 * Copy the Woo register into the new store.
	 *
	 * @param DocumentMoveOutcome $outcome Counts and refusals.
	 *
	 * @return array<string, mixed>
	 */
	private function copy(DocumentMoveOutcome $outcome): array {
		return $this->move()->copyRegister(
			move: new DocumentRegisterMove(register: $this->registers[0], outcome: $outcome),
			target: new DocumentMoveTarget(root: $this->target, keepsVersions: true, options: $this->options())
		);
	}//end copy()

	/**
	 * The mapping row of one source file.
	 *
	 * @param int $oldId The source file id.
	 *
	 * @return DocumentMove
	 */
	private function fileRow(int $oldId): DocumentMove {
		foreach ($this->rows as $row) {
			if ($row->getKind() === DocumentMove::KIND_FILE && $row->getOldId() === $oldId) {
				return $row;
			}
		}

		$this->fail('No mapping row for file ' . $oldId);
	}//end fileRow()

	/**
	 * A second run reuses the verified copies, rewrites an unverified one in place and adds no rows.
	 *
	 * @return void
	 */
	public function testASecondRunResumesFromItsMappingRows(): void {
		$first = $this->copy(new DocumentMoveOutcome(registerId: 5, name: 'Woo'));
		$this->assertCount(5, $first['pairs']);
		$rowCount = count($this->rows);
		$bijlage = $this->copyOf(name: 'bijlage.pdf');
		$besluit = $this->copyOf(name: 'besluit.pdf');
		$this->assertSame(self::BESLUIT_COPY_ID, $besluit->getId());
		$this->fileRow(oldId: 101)->setState(DocumentMove::STATE_COPIED);

		$outcome = new DocumentMoveOutcome(registerId: 5, name: 'Woo');
		$second = $this->copy($outcome);

		$this->assertFalse($outcome->isRefused(), implode("\n", $outcome->refusals));
		$this->assertCount($rowCount, $this->rows, 'the re-run updates its rows instead of adding new ones');
		$this->assertSame(['bijlage'], $this->writesOf(node: $bijlage), 'a verified copy is not written again');
		$this->assertSame(['besluit', 'besluit'], $this->writesOf(node: $besluit), 'an unverified copy is rewritten in place');
		$this->assertSame($besluit, $this->copyOf(name: 'besluit.pdf'));
		$this->assertSame($first['moved'], $second['moved']);
		$this->assertSame(DocumentMove::STATE_VERIFIED, $this->fileRow(oldId: 101)->getState());
	}//end testASecondRunResumesFromItsMappingRows()

	/**
	 * A verified row whose copy is gone is copied again.
	 *
	 * @return void
	 */
	public function testAVerifiedRowWhoseCopyIsGoneIsCopiedAgain(): void {
		$this->copy(new DocumentMoveOutcome(registerId: 5, name: 'Woo'));
		$this->fileRow(oldId: 103)->setNewId(424242);
		$inventaris = $this->copyOf(name: 'inventaris.csv');

		$outcome = new DocumentMoveOutcome(registerId: 5, name: 'Woo');
		$this->copy($outcome);

		$this->assertFalse($outcome->isRefused(), implode("\n", $outcome->refusals));
		$this->assertSame(['inventaris', 'inventaris'], $this->writesOf(node: $inventaris));
		$this->assertSame($inventaris->getId(), $this->fileRow(oldId: 103)->getNewId());
	}//end testAVerifiedRowWhoseCopyIsGoneIsCopiedAgain()

	/**
	 * Earlier versions the target did not keep stop the file.
	 *
	 * @return void
	 */
	public function testEarlierVersionsTheTargetDroppedStopTheFile(): void {
		$this->versionsByFile[101] = [self::version(time: 1700000000, bytes: 'v1'), self::version(time: 1710000000, bytes: 'v2')];
		$this->versionsByFile[self::BESLUIT_COPY_ID] = [self::version(time: 0, bytes: 'v1')];
		$outcome = new DocumentMoveOutcome(registerId: 5, name: 'Woo');

		$this->copy($outcome);

		$this->assertCount(1, $outcome->refusals);
		$this->assertStringContainsString('besluit.pdf', $outcome->refusals[0]);
		$this->assertStringContainsString('1 of its 2 earlier versions were kept by the target', $outcome->refusals[0]);
	}//end testEarlierVersionsTheTargetDroppedStopTheFile()

	/**
	 * An earlier version whose copy differs stops the file, named by its time.
	 *
	 * @return void
	 */
	public function testAnEarlierVersionThatDiffersStopsTheFile(): void {
		$this->versionsByFile[101] = [self::version(time: 1700000000, bytes: 'v1')];
		$this->versionsByFile[self::BESLUIT_COPY_ID] = [self::version(time: 0, bytes: 'tampered')];
		$outcome = new DocumentMoveOutcome(registerId: 5, name: 'Woo');

		$this->copy($outcome);

		$this->assertCount(1, $outcome->refusals);
		$this->assertStringContainsString('the earlier version of 2023-11-14T22:13:20+00:00 does not match its source (SHA-256)', $outcome->refusals[0]);
	}//end testAnEarlierVersionThatDiffersStopsTheFile()

	/**
	 * The dry run names a versioned file a version-less target cannot keep, and skips nodes that are neither file nor folder.
	 *
	 * @return void
	 */
	public function testTheDryRunNamesAVersionedFileAVersionlessTargetCannotKeep(): void {
		$this->versionsByFile[102] = [self::version(time: 1700000000, bytes: 'v1'), self::version(time: 1710000000, bytes: 'v2')];
		$this->state[11]['children'] = array_merge($this->state[11]['children'], [$this->createMock(Node::class)]);

		$outcome = $this->move()->moveRegister(register: $this->registers[0], target: new DocumentMoveTarget(root: $this->target, keepsVersions: false, options: $this->options(dryRun: true)));

		$this->assertSame(
			['/openregister/files/Open Registers/Woo/obj-1/bijlage.pdf: has 2 earlier versions and the target keeps none.'],
			$outcome->refusals
		);
		$this->assertSame(3, $outcome->files, 'the odd node is not counted as a file');
		$this->assertSame(2, $outcome->versions);
		$this->assertFalse($this->target->nodeExists('Woo'));
	}//end testTheDryRunNamesAVersionedFileAVersionlessTargetCannotKeep()

	/**
	 * A link share whose recreated link cannot keep its token is refused.
	 *
	 * @return void
	 */
	public function testALinkThatCannotKeepItsTokenIsRefused(): void {
		$this->sharesByNode = [$this->linkShare(nodeId: 101, token: 'open0001')];
		$created = $this->createMock(IShare::class);
		$created->method('getToken')->willReturn('fresh999');
		$created->expects($this->once())->method('setToken')->with('open0001');
		$this->shareManager->method('newShare')->willReturn($this->createMock(IShare::class));
		$this->shareManager->method('createShare')->willReturn($created);
		$this->shareManager->expects($this->once())->method('updateShare')->with($created)->willReturn($created);
		$copy = $this->fakeFile(id: 201, path: '/openregister/files/New store/besluit.pdf', bytes: 'besluit');
		$outcome = new DocumentMoveOutcome(5, 'Woo');

		$count = $this->move()->recreateShares([[$this->nodes[101], $copy]], $outcome);

		$this->assertSame(0, $count);
		$this->assertCount(1, $outcome->refusals);
		$this->assertStringContainsString('the link could not keep its token; it is now fresh999', $outcome->refusals[0]);
	}//end testALinkThatCannotKeepItsTokenIsRefused()

	/**
	 * A target folder that is not in the account's home is refused before anything is copied.
	 *
	 * @return void
	 */
	public function testATargetThatDoesNotExistIsRefused(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('The target "Missing store" does not exist: mount the new store for the openregister account first.');

		try {
			$this->move()->move(options: new DocumentStoreMoveOptions(target: 'Missing store'));
		} finally {
			$this->assertSame([], $this->rows);
		}
	}//end testATargetThatDoesNotExistIsRefused()
	/**
	 * A reference table this installation does not have is skipped; the object rewrite still runs.
	 *
	 * @return void
	 */
	public function testAMissingReferenceTableIsSkipped(): void {
		$this->db = $this->createMock(IDBConnection::class);
		$this->db->method('tableExists')->willReturn(false);
		$this->db->expects($this->never())->method('getQueryBuilder');
		$this->db->expects($this->once())->method('commit');
		$this->objects->expects($this->once())->method('rewrite')->with($this->registers[0], [101 => 9002], [])->willReturn(4);
		$outcome = new DocumentMoveOutcome(5, 'Woo');

		$changed = $this->move()->rewriteReferences(
			new DocumentRegisterMove($this->registers[0], $outcome),
			['moved' => [101 => 9002], 'kinds' => [101 => DocumentMove::KIND_FILE], 'pairs' => [], 'withoutVersions' => []]
		);

		$this->assertSame(4, $changed);
		$this->assertFalse($outcome->isRefused());
	}//end testAMissingReferenceTableIsSkipped()
}//end class
