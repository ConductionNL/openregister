<?php

/**
 * The CascadeRelinker's own contract: refuse first, restore in one transaction, roll back on failure.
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

use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Deletion\CascadeRelink;
use OCA\OpenRegister\Service\Deletion\CascadeRelinker;
use OCA\OpenRegister\Service\Deletion\CascadeRestoreItem;
use OCA\OpenRegister\Service\Deletion\CascadeRestorePlan;
use OCA\OpenRegister\Service\Deletion\CascadeRestoreRefusedException;
use OCA\OpenRegister\Service\Deletion\CascadeRestoreService;
use OCA\OpenRegister\Service\Deletion\CascadeRestoreStore;
use OCA\OpenRegister\Service\Deletion\CascadeRestoreSubject;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(CascadeRelinker::class)]
#[UsesClass(CascadeRestorePlan::class)]
#[UsesClass(CascadeRestoreItem::class)]
#[UsesClass(CascadeRestoreSubject::class)]
#[UsesClass(CascadeRelink::class)]
#[UsesClass(CascadeRestoreStore::class)]
#[UsesClass(CascadeRestoreRefusedException::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class CascadeRelinkerTest extends TestCase {
	private MagicMapperInterface&MockObject $objects;
	private ObjectOperationsInterface&MockObject $operations;
	private IDBConnection&MockObject $db;
	private CascadeRelinker $relinker;

	protected function setUp(): void {
		parent::setUp();
		$this->objects    = $this->createMock(MagicMapperInterface::class);
		$this->operations = $this->createMock(ObjectOperationsInterface::class);
		$this->db         = $this->createMock(IDBConnection::class);
		$this->relinker   = new CascadeRelinker(
			store: new CascadeRestoreStore(
				auditTrails: $this->createMock(AuditTrailMapperInterface::class),
				objects: $this->objects,
				operations: $this->operations,
				db: $this->db
			)
		);
	}//end setUp()

	private static function item(string $class, string $uuid): CascadeRestoreItem {
		return new CascadeRestoreItem(
			class: $class,
			reason: 'because',
			subject: new CascadeRestoreSubject(uuid: $uuid, schema: 's', visible: true),
			relink: new CascadeRelink(property: 'lead', relinkTo: 'root-1', register: '7', schemaRef: '3')
		);
	}//end item()

	private static function root(): ObjectEntity {
		$root = new ObjectEntity();
		$root->setUuid('root-1');

		return $root;
	}//end root()

	public function testAForbiddenPlanIsRefusedBeforeAnythingIsWritten(): void {
		$plan = new CascadeRestorePlan(
			root: 'root-1',
			cascadeKnown: true,
			items: [self::item(CascadeRestoreService::CLASS_RESTORE, 'a'), self::item(CascadeRestoreService::CLASS_FORBIDDEN, 'b')]
		);

		$this->db->expects($this->never())->method('beginTransaction');
		$this->objects->expects($this->never())->method('restoreObject');

		try {
			$this->relinker->restoreInOneTransaction(root: self::root(), plan: $plan);
			$this->fail('A plan holding a forbidden object must be refused.');
		} catch (CascadeRestoreRefusedException $refusal) {
			$this->assertSame(403, $refusal->status);
		}
	}//end testAForbiddenPlanIsRefusedBeforeAnythingIsWritten()

	public function testRootDependantsAndRelinksAreWrittenInOneTransaction(): void {
		$plan = new CascadeRestorePlan(
			root: 'root-1',
			cascadeKnown: true,
			items: [
				self::item(CascadeRestoreService::CLASS_RESTORE, 'dep-1'),
				self::item(CascadeRestoreService::CLASS_RESTORE, 'dep-2'),
				self::item(CascadeRestoreService::CLASS_RELINK, 'survivor'),
				self::item(CascadeRestoreService::CLASS_GONE, 'skipped'),
			]
		);

		$restored = [];
		$this->objects->method('restoreObject')->willReturnCallback(
			function (string $uuid) use (&$restored): ObjectEntity {
				$restored[] = $uuid;
				$object = new ObjectEntity();
				$object->setUuid($uuid);

				return $object;
			}
		);
		$this->db->expects($this->once())->method('beginTransaction');
		$this->db->expects($this->once())->method('commit');
		$this->db->expects($this->never())->method('rollBack');
		$this->operations->expects($this->once())->method('patchObject');

		$result = $this->relinker->restoreInOneTransaction(root: self::root(), plan: $plan);

		$this->assertSame(['root-1', 'dep-1', 'dep-2'], $restored, 'The root first, then each dependant; the gone one is skipped.');
		$this->assertCount(2, $result->dependants);
		$this->assertSame(1, $result->relinked);
		$this->assertSame($plan, $result->plan);
	}//end testRootDependantsAndRelinksAreWrittenInOneTransaction()

	public function testAFailedWriteRollsBackAndRethrows(): void {
		$plan = new CascadeRestorePlan(root: 'root-1', cascadeKnown: true, items: [self::item(CascadeRestoreService::CLASS_RELINK, 'survivor')]);
		$this->operations->method('patchObject')->willThrowException(new RuntimeException('validation failed'));
		$this->db->expects($this->once())->method('beginTransaction');
		$this->db->expects($this->never())->method('commit');
		$this->db->expects($this->once())->method('rollBack');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('validation failed');

		$this->relinker->restoreInOneTransaction(root: self::root(), plan: $plan);
	}//end testAFailedWriteRollsBackAndRethrows()

	public function testRelinkAllCountsOnlyTheRelinkItems(): void {
		$plan = new CascadeRestorePlan(
			root: 'root-1',
			cascadeKnown: true,
			items: [self::item(CascadeRestoreService::CLASS_RELINK, 'a'), self::item(CascadeRestoreService::CLASS_RELINK, 'b'), self::item(CascadeRestoreService::CLASS_RESTORE, 'c')]
		);
		$this->operations->expects($this->exactly(2))->method('patchObject');

		$this->assertSame(2, $this->relinker->relinkAll(plan: $plan));
	}//end testRelinkAllCountsOnlyTheRelinkItems()
}//end class
