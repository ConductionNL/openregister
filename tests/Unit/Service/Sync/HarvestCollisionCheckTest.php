<?php

/**
 * HarvestCollisionCheck: repeated outcomes, local deletes and edits, and the content hash.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/data-sync-harvesting/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Sync;

use DateTime;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Source;
use OCA\OpenRegister\Db\SyncRecord;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\MappingService;
use OCA\OpenRegister\Db\MappingMapperInterface;
use OCA\OpenRegister\Service\Sync\HarvestCollisionCheck;
use OCA\OpenRegister\Service\Sync\HarvestedRecord;
use OCA\OpenRegister\Service\Sync\HarvestImportServices;
use OCA\OpenRegister\Service\Dmn\DecisionTableEvaluator;
use OCA\OpenRegister\Service\Sync\SyncConflictResolver;
use OCA\OpenRegister\Service\Sync\SyncRecordStatus;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Sync\HarvestCollisionCheck::class)]
#[UsesClass(\OCA\OpenRegister\Service\Sync\HarvestedRecord::class)]
#[UsesClass(\OCA\OpenRegister\Service\Sync\HarvestImportServices::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Source::class)]
#[UsesClass(\OCA\OpenRegister\Db\SyncRecord::class)]
#[UsesClass(\OCA\OpenRegister\Service\Dmn\DecisionTableEvaluator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Sync\SyncConflictResolver::class)]
final class HarvestCollisionCheckTest extends TestCase {

	/**
	 * A check over an object service mock.
	 *
	 * @param ObjectOperationsInterface $objects The object service.
	 *
	 * @return HarvestCollisionCheck
	 */
	private function check(ObjectOperationsInterface $objects): HarvestCollisionCheck {
		return new HarvestCollisionCheck(new HarvestImportServices(
			$this->createMock(MappingMapperInterface::class),
			$this->createMock(MappingService::class),
			$objects,
			new SyncConflictResolver(new DecisionTableEvaluator())
		));
	}//end check()

	/**
	 * A tracked record of an earlier harvest.
	 *
	 * @param string        $hash      Its content hash.
	 * @param string        $status    Its status.
	 * @param DateTime|null $appliedAt Its last harvest write.
	 *
	 * @return SyncRecord
	 */
	private function tracked(string $hash, string $status, ?DateTime $appliedAt = null): SyncRecord {
		$previous = new SyncRecord();
		$previous->setContentHash($hash);
		$previous->setStatus($status);
		$previous->setObjectUuid('obj-1');
		$previous->setConflictReason('was');
		$previous->setLastAppliedAt($appliedAt);

		return $previous;
	}//end tracked()

	/**
	 * The same content as last time repeats an unwritten outcome with its reason, else is unchanged; new content is not a repeat.
	 *
	 * @return void
	 */
	public function testRepeatedContentRepeatsTheOutcome(): void {
		$check = $this->check($this->createMock(ObjectOperationsInterface::class));

		$conflict = new HarvestedRecord(new SyncRecord(), [], 'h', $this->tracked('h', SyncRecordStatus::CONFLICT));
		$this->assertSame(SyncRecordStatus::CONFLICT, $check->repeatedStatus($conflict));
		$this->assertSame('was', $conflict->record->getConflictReason());

		$this->assertSame(SyncRecordStatus::UNCHANGED, $check->repeatedStatus(new HarvestedRecord(new SyncRecord(), [], 'h', $this->tracked('h', SyncRecordStatus::IMPORTED))));
		$this->assertNull($check->repeatedStatus(new HarvestedRecord(new SyncRecord(), [], 'new', $this->tracked('h', SyncRecordStatus::IMPORTED))));
		$this->assertNull($check->repeatedStatus(new HarvestedRecord(new SyncRecord(), [], 'h', null)));
	}//end testRepeatedContentRepeatsTheOutcome()

	/**
	 * A tracked object that is gone is a local delete; one updated after the last harvest write is a local edit; else no collision.
	 *
	 * @return void
	 */
	public function testATrackedObjectDeletedOrEditedLocallyCollides(): void {
		$source = new Source();
		$item   = new HarvestedRecord(new SyncRecord(), [], 'h', $this->tracked('h0', SyncRecordStatus::IMPORTED, new DateTime('2026-10-01')));

		$gone = $this->createMock(ObjectOperationsInterface::class);
		$gone->method('find')->willThrowException(new DoesNotExistException('gone'));
		$this->assertSame([SyncConflictResolver::REASON_LOCAL_DELETED, 'obj-1'], $this->check($gone)->collisionOf($source, $item));

		$edited = $this->createMock(ObjectOperationsInterface::class);
		$edited->method('find')->willReturn($this->objectUpdatedAt('2026-10-03'));
		$this->assertSame([SyncConflictResolver::REASON_LOCAL_EDITED, 'obj-1'], $this->check($edited)->collisionOf($source, $item));

		$untouched = $this->createMock(ObjectOperationsInterface::class);
		$untouched->method('find')->willReturn($this->objectUpdatedAt('2026-09-01'));
		$this->assertSame([null, 'obj-1'], $this->check($untouched)->collisionOf($source, $item));
	}//end testATrackedObjectDeletedOrEditedLocallyCollides()

	/**
	 * A local object last updated at a moment.
	 *
	 * @param string $moment The update time.
	 *
	 * @return ObjectEntity
	 */
	private function objectUpdatedAt(string $moment): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUpdated(new DateTime($moment));

		return $object;
	}//end objectUpdatedAt()

	/**
	 * The content hash does not depend on key order.
	 *
	 * @return void
	 */
	public function testTheContentHashIgnoresKeyOrder(): void {
		$check = $this->check($this->createMock(ObjectOperationsInterface::class));

		$this->assertSame($check->contentHash(['a' => 1, 'b' => 2]), $check->contentHash(['b' => 2, 'a' => 1]));
		$this->assertNotSame($check->contentHash(['a' => 1]), $check->contentHash(['a' => 2]));
	}//end testTheContentHashIgnoresKeyOrder()
}//end class
