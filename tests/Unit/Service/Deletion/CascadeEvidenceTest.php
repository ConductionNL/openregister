<?php

/**
 * The CascadeEvidence's own contract: read the cascade rows, cap them, de-duplicate them, find the stored objects.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Deletion
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Deletion;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTimeImmutable;
use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrail\ActionLookupOptions;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Deletion\CascadeEvidence;
use OCA\OpenRegister\Service\Deletion\CascadeRestoreContext;
use OCA\OpenRegister\Service\Deletion\CascadeRestoreRefusedException;
use OCA\OpenRegister\Service\Deletion\CascadeRestoreService;
use OCA\OpenRegister\Service\Deletion\CascadeRestoreStore;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(CascadeEvidence::class)]
#[UsesClass(CascadeRestoreStore::class)]
#[UsesClass(CascadeRestoreContext::class)]
#[UsesClass(CascadeRestoreRefusedException::class)]
#[UsesClass(AuditTrail::class)]
#[UsesClass(ActionLookupOptions::class)]
#[UsesClass(ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class CascadeEvidenceTest extends TestCase {
	private AuditTrailMapperInterface&MockObject $auditTrails;
	private MagicMapperInterface&MockObject $objects;
	private CascadeEvidence $evidence;

	protected function setUp(): void {
		parent::setUp();
		$this->auditTrails = $this->createMock(AuditTrailMapperInterface::class);
		$this->objects     = $this->createMock(MagicMapperInterface::class);
		$this->evidence    = new CascadeEvidence(
			store: new CascadeRestoreStore(
				auditTrails: $this->auditTrails,
				objects: $this->objects,
				operations: $this->createMock(ObjectOperationsInterface::class),
				db: $this->createMock(IDBConnection::class)
			)
		);
	}//end setUp()

	private static function row(string $uuid, string $action=CascadeRestoreService::ACTION_CASCADE_DELETE, ?string $property=null): AuditTrail {
		$row = new AuditTrail();
		$row->setObjectUuid($uuid);
		$row->setAction($action);
		$row->setChanged($property === null ? [] : ['property' => $property]);

		return $row;
	}//end row()

	private static function object(string $uuid): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);

		return $object;
	}//end object()

	public function testTheRowsAreReadForTheRootAndTheThreeCascadeActions(): void {
		$rows = [self::row('a')];
		$this->auditTrails->expects($this->once())->method('findTriggeredActions')->willReturnCallback(
			function (string $triggerObject, ActionLookupOptions $options) use ($rows): array {
				$this->assertSame('root-1', $triggerObject);
				$this->assertSame(
					[CascadeRestoreService::ACTION_CASCADE_DELETE, CascadeRestoreService::ACTION_SET_NULL, CascadeRestoreService::ACTION_SET_DEFAULT],
					$options->actions
				);
				$this->assertSame(CascadeRestoreService::MAX_ROWS + 1, $options->limit);

				return $rows;
			}
		);

		$this->assertSame($rows, $this->evidence->cascadeEvidence(rootUuid: 'root-1'));
	}//end testTheRowsAreReadForTheRootAndTheThreeCascadeActions()

	public function testACascadeOverTheCapIsRefusedWithA409(): void {
		$this->auditTrails->method('findTriggeredActions')->willReturn(array_fill(0, CascadeRestoreService::MAX_ROWS + 1, self::row('a')));

		try {
			$this->evidence->cascadeEvidence(rootUuid: 'root-1');
			$this->fail('A cascade over the cap must be refused.');
		} catch (CascadeRestoreRefusedException $refusal) {
			$this->assertSame(409, $refusal->status);
		}
	}//end testACascadeOverTheCapIsRefusedWithA409()

	public function testDistinctRowsDropTheRootEmptyUuidsAndRepeatsOfTheSameAct(): void {
		$rows = [
			self::row('a'),
			self::row('a'),
			self::row('root-1'),
			self::row(''),
			self::row('a', CascadeRestoreService::ACTION_SET_NULL, 'lead'),
			self::row('a', CascadeRestoreService::ACTION_SET_NULL, 'lead'),
			self::row('a', CascadeRestoreService::ACTION_SET_NULL, 'owner'),
		];

		$distinct = $this->evidence->distinctRows(rows: $rows, rootUuid: 'root-1');

		$this->assertCount(4 - 1, $distinct, 'a/cascade, a/set_null/lead and a/set_null/owner stay; repeats, the root and the empty uuid go.');
		$this->assertSame([$rows[0], $rows[4], $rows[6]], $distinct);
	}//end testDistinctRowsDropTheRootEmptyUuidsAndRepeatsOfTheSameAct()

	public function testFoundObjectsAreKeyedByUuidAndNothingIsReadWithoutDependants(): void {
		$this->objects->expects($this->once())->method('findStoredAcrossAllMagicTablesIncludingDeleted')->with(['a', 'b'])->willReturn([self::object('a'), self::object('b')]);

		$found = $this->evidence->foundObjects(rows: [self::row('a'), self::row('b'), self::row('a'), self::row('root-1')], rootUuid: 'root-1');

		$this->assertSame(['a', 'b'], array_keys($found));
		$this->assertSame([], $this->evidence->foundObjects(rows: [self::row('root-1')], rootUuid: 'root-1'));
	}//end testFoundObjectsAreKeyedByUuidAndNothingIsReadWithoutDependants()

	public function testTheContextCarriesTheRootTheMomentAndTheFoundObjects(): void {
		$root = self::object('root-1');
		$this->objects->method('findStoredAcrossAllMagicTablesIncludingDeleted')->willReturn([self::object('a')]);
		$moment = new DateTimeImmutable('2026-11-24T12:00:00+00:00');

		$context = $this->evidence->contextOf(root: $root, evidence: ['rows' => [self::row('a')], 'now' => $moment]);

		$this->assertSame($root, $context->root);
		$this->assertSame($moment, $context->now);
		$this->assertSame(['a'], array_keys($context->found));
	}//end testTheContextCarriesTheRootTheMomentAndTheFoundObjects()

	public function testWithoutAMomentTheContextUsesNow(): void {
		$this->objects->method('findStoredAcrossAllMagicTablesIncludingDeleted')->willReturn([]);
		$before = new DateTimeImmutable();

		$context = $this->evidence->contextOf(root: self::object('root-1'), evidence: ['rows' => [], 'now' => null]);

		$this->assertGreaterThanOrEqual($before->getTimestamp(), $context->now->getTimestamp());
	}//end testWithoutAMomentTheContextUsesNow()
}//end class
