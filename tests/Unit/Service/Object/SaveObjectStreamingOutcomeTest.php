<?php

/**
 * The streaming bulk-upsert loop reports what the save actually did.
 *
 * `saveObjectsStreaming()` used to classify each row from the SHAPE OF THE INPUT
 * — "the row carried a uuid, so call it an update" — and said so in a comment
 * that also declared the `unchanged` bucket a future enhancement needing "a deep
 * diff against the previous state". Both halves were wrong. The guess misreports
 * a create whenever a client supplies the uuid for a new object, and no diff was
 * ever needed: `handleObjectUpdate()` already clones the pre-update state for the
 * audit trail, and `handleObjectCreation()` already reads the mapper's write
 * action. The verdict existed; nothing carried it to the caller.
 *
 * That left `BatchOperationStatus::recordUnchanged()` implemented, tested by
 * calling it directly, and reachable from no production path — gate-57's
 * orphaned-write-capability, and the fleet's most common orphan shape: not dead
 * code, a missing branch on a consumer that was already wired.
 *
 * These tests pin the routing table without a database, by stubbing `saveObject`
 * and having it publish a verdict the way the real terminal paths do.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Service\Object\SaveObject\StreamingSave;
use OCA\OpenRegister\Service\Object\SaveObject\ReferenceExistence;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Object\SaveObject;
use OCA\OpenRegister\Service\Object\SaveObject\SaveVerdict;
use OCA\OpenRegister\Service\Object\SaveObject\SaveHelperMemo;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionProperty;

/**
 * Row-outcome classification in the streaming bulk-upsert primitive.
 */
#[CoversClass(\OCA\OpenRegister\Service\Object\SaveObject::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\SaveLookups::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\SaveCallFrame::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\SaveCallStack::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ReferenceStrictness::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ReferenceEvents::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ReferenceExistence::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ReferenceRefusals::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ReferenceFilterGuard::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ReferenceValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ReferencePropertyRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ReferenceText::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\RegisterReferenceLookup::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Exception\ValidationException::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\BatchOperationStatus::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\SaveActor::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\SavePolicy::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RowFailure::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\StreamingSave::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SaveActor::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SavePolicy::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ObjectSaveGuards::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\SaveHelperMemo::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\SaveVerdict::class)]
class SaveObjectStreamingOutcomeTest extends TestCase {

	/**
	 * A handler whose saveObject() the test answers, with an empty reference verdict store.
	 *
	 * @return SaveObject&MockObject
	 */
	private function streamingHandler(): SaveObject {
		$handler = $this->createPartialMock(SaveObject::class, ['saveObject']);
		$existence = (new \ReflectionClass(ReferenceExistence::class))->newInstanceWithoutConstructor();
		$memo = new SaveHelperMemo();
		$memo->referenceExistence = $existence;
		(new ReflectionProperty(SaveObject::class, 'memo'))->setValue($handler, $memo);

		return $handler;
	}//end streamingHandler()

	/**
	 * A SaveObject whose `saveObject()` is stubbed to publish a given verdict.
	 *
	 * @param array<int, string|null> $verdicts One verdict per row, in order;
	 *                                          null leaves the slot unset so the
	 *                                          fallback path is exercised.
	 *
	 * @return SaveObject The instrumented handler.
	 */
	private function handlerYielding(array $verdicts): SaveObject {
		// A partial mock does not run the real constructor, which is what makes
		// this reachable without the twenty collaborators a real SaveObject
		// needs. The loop under test touches only the status object, the
		// reference cache and this one method.
		$handler = $this->streamingHandler();

		$slot = new SaveVerdict();
		(new ReflectionProperty(SaveObject::class, 'verdict'))->setValue($handler, $slot);

		$call = 0;
		$handler->method('saveObject')->willReturnCallback(
			function () use ($slot, $verdicts, &$call): ObjectEntity {
				$verdict = ($verdicts[$call] ?? null);
				$call++;

				// The real terminal paths write the slot at the END of the save;
				// the stub does the same so the loop sees it exactly as it would
				// in production.
				if ($verdict !== null) {
					$slot->outcome = $verdict;
				}

				$entity = new ObjectEntity();
				$entity->setUuid('uuid-' . $call);

				return $entity;
			}
		);

		return $handler;
	}//end handlerYielding()

	/**
	 * A SaveObject whose `saveObject()` throws for exactly one row position.
	 *
	 * The failure branch logs, so the logger — a readonly promoted property the
	 * skipped constructor never filled — is injected here; without it the catch
	 * block would fail on an uninitialised property instead of on the row.
	 *
	 * @param int $failIndex Zero-based position of the row that throws.
	 *
	 * @return SaveObject The instrumented handler.
	 */
	private function handlerYieldingWithFailureAt(int $failIndex): SaveObject {
		$handler = $this->streamingHandler();

		$logger = new ReflectionProperty(SaveObject::class, 'logger');
		$logger->setAccessible(true);
		$logger->setValue($handler, $this->createMock(LoggerInterface::class));

		$call = 0;
		$handler->method('saveObject')->willReturnCallback(
			function () use ($failIndex, &$call): ObjectEntity {
				$current = $call;
				$call++;

				if ($current === $failIndex) {
					throw new \OCA\OpenRegister\Exception\ValidationException(
						'resolutiondate must match the date-time format'
					);
				}

				$entity = new ObjectEntity();
				$entity->setUuid('uuid-' . $call);

				return $entity;
			}
		);

		return $handler;
	}//end handlerYieldingWithFailureAt()

	/**
	 * THE MISSING BRANCH. A row the save path resolved as `unchanged` lands in
	 * the unchanged bucket — the first production caller
	 * `BatchOperationStatus::recordUnchanged()` has ever had.
	 *
	 * @return void
	 */
	public function testAnUnchangedRowIsRecordedAsUnchanged(): void {
		$handler = $this->handlerYielding(verdicts: ['unchanged']);

		$status = $handler->saveObjectsStreaming(
			save: new StreamingSave(
				register: 1,
				schema: 1,
				rows: [['id' => 'uuid-1', 'title' => 'same as stored']]
			)
		);

		$this->assertSame(['uuid-1'], $status->getUnchanged());
		$this->assertSame([], $status->getUpdated());
		$this->assertSame([], $status->getCreated());

	}//end testAnUnchangedRowIsRecordedAsUnchanged()

	/**
	 * THE MISREPORT the old heuristic produced: a row that SUPPLIES a uuid for
	 * an object that does not exist yet is a create. Shape-of-input said
	 * "update"; the save path says "created", and the save path is right.
	 *
	 * @return void
	 */
	public function testARowSupplyingAUuidForANewObjectIsRecordedAsCreated(): void {
		$handler = $this->handlerYielding(verdicts: ['created']);

		$status = $handler->saveObjectsStreaming(
			save: new StreamingSave(
				register: 1,
				schema: 1,
				rows: [['id' => 'client-chosen-uuid', 'title' => 'brand new']]
			)
		);

		$this->assertSame(['uuid-1'], $status->getCreated());
		$this->assertSame([], $status->getUpdated());

	}//end testARowSupplyingAUuidForANewObjectIsRecordedAsCreated()

	/**
	 * The positive control for the update bucket, so the two tests above are not
	 * satisfied by a loop that never records an update at all.
	 *
	 * @return void
	 */
	public function testAGenuineUpdateIsStillRecordedAsUpdated(): void {
		$handler = $this->handlerYielding(verdicts: ['updated']);

		$status = $handler->saveObjectsStreaming(
			save: new StreamingSave(
				register: 1,
				schema: 1,
				rows: [['id' => 'uuid-1', 'title' => 'changed']]
			)
		);

		$this->assertSame(['uuid-1'], $status->getUpdated());
		$this->assertSame([], $status->getUnchanged());

	}//end testAGenuineUpdateIsStillRecordedAsUpdated()

	/**
	 * All three buckets in one batch. A per-row slot that leaked between
	 * iterations would show up here as three identical verdicts.
	 *
	 * @return void
	 */
	public function testEachRowIsClassifiedIndependently(): void {
		$handler = $this->handlerYielding(verdicts: ['created', 'unchanged', 'updated']);

		$status = $handler->saveObjectsStreaming(
			save: new StreamingSave(
				register: 1,
				schema: 1,
				rows: [['title' => 'a'], ['id' => 'b'], ['id' => 'c']]
			)
		);

		$this->assertSame(['uuid-1'], $status->getCreated());
		$this->assertSame(['uuid-2'], $status->getUnchanged());
		$this->assertSame(['uuid-3'], $status->getUpdated());

	}//end testEachRowIsClassifiedIndependently()

	/**
	 * A FAILED ROW MUST NAME ITSELF. The row that throws is recorded with its
	 * POSITION in the submitted batch, not only its message: a failed create
	 * has no uuid yet, so before issue #2778 a caller reading the failure list
	 * could not tell which of its rows had been refused.
	 *
	 * @return void
	 */
	public function testAFailedRowRecordsItsPositionInTheBatch(): void {
		$handler = $this->handlerYieldingWithFailureAt(failIndex: 1);

		$status = $handler->saveObjectsStreaming(
			save: new StreamingSave(
				register: 1,
				schema: 1,
				rows: [['title' => 'a'], ['title' => 'bad'], ['title' => 'c']]
			)
		);

		$failed = $status->getFailed();
		$this->assertCount(1, $failed);
		$this->assertSame(1, $failed[0]['index']);
		$this->assertSame('resolutiondate must match the date-time format', $failed[0]['message']);
		// The rows either side still wrote — failure isolation is unchanged.
		$this->assertSame(2, $status->getCreatedCount());

	}//end testAFailedRowRecordsItsPositionInTheBatch()

	/**
	 * THE STALE-SLOT GUARD. Row 1 publishes `unchanged`; row 2 publishes
	 * nothing. Row 2 must fall back to a verdict derived from ITS OWN input
	 * (it carries a uuid, so `updated`) rather than inheriting row 1's answer.
	 * Remove the `lastSaveOutcome = null` reset at the top of the loop and this
	 * is the test that goes red.
	 *
	 * @return void
	 */
	public function testAnUnsetVerdictFallsBackInsteadOfInheritingThePreviousRow(): void {
		$handler = $this->handlerYielding(verdicts: ['unchanged', null]);

		$status = $handler->saveObjectsStreaming(
			save: new StreamingSave(
				register: 1,
				schema: 1,
				rows: [['id' => 'a'], ['id' => 'b']]
			)
		);

		$this->assertSame(['uuid-1'], $status->getUnchanged());
		$this->assertSame(['uuid-2'], $status->getUpdated());

	}//end testAnUnsetVerdictFallsBackInsteadOfInheritingThePreviousRow()

	/**
	 * A failed row reports the identifier it carries, from `@self.id`, `id` or `uuid`, and only a string one.
	 *
	 * @return void
	 */
	public function testAFailedRowReportsTheIdentifierItCarries(): void {
		$uuids = [];
		foreach ([['@self' => ['id' => 'self-id'], 'id' => 'plain'], ['id' => 'plain'], ['uuid' => 'u'], ['id' => 7], 'not-a-row'] as $row) {
			$status = $this->handlerYieldingWithFailureAt(failIndex: 0)->saveObjectsStreaming(save: new StreamingSave(register: 1, schema: 1, rows: [$row]));
			$uuids[] = $status->getFailed()[0]['uuid'];
		}

		$this->assertSame(['self-id', 'plain', 'u', null, null], $uuids);
	}//end testAFailedRowReportsTheIdentifierItCarries()

	/**
	 * Each reference-cache entry a row adds counts as a miss; a row that adds none counts as one hit.
	 *
	 * @return void
	 */
	public function testReferenceCacheGrowthCountsAsMissesAndNoGrowthAsAHit(): void {
		$handler = $this->streamingHandler();
		$existence = (new ReflectionProperty(SaveObject::class, 'memo'))->getValue($handler)->referenceExistence;
		$cache = new ReflectionProperty(ReferenceExistence::class, 'verdicts');
		$growth = [2, 0, 1];
		$call = 0;
		$handler->method('saveObject')->willReturnCallback(
			function () use ($existence, $cache, $growth, &$call): ObjectEntity {
				$entries = $cache->getValue($existence);
				for ($i = 0; $i < $growth[$call]; $i++) {
					$entries['k' . $call . '-' . $i] = true;
				}

				$cache->setValue($existence, $entries);
				$call++;
				$entity = new ObjectEntity();
				$entity->setUuid('uuid-' . $call);
				return $entity;
			}
		);

		$status = $handler->saveObjectsStreaming(save: new StreamingSave(register: 1, schema: 1, rows: [['a' => 1], ['a' => 2], ['a' => 3]]));

		$this->assertSame([1, 3], [$status->getReferenceCacheHits(), $status->getReferenceCacheMisses()]);
	}//end testReferenceCacheGrowthCountsAsMissesAndNoGrowthAsAHit()
}//end class
