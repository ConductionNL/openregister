<?php

/**
 * Tests for AuditEntryWriter: Core's audit entries become sealed audit trail rows.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Audit;

use DateTimeImmutable;
use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditEntry;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditFlowHop;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditActor;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditChange;
use OCA\OpenRegister\Kernel\Contracts\Core\PlacedAuditEntry;
use OCA\OpenRegister\Service\Audit\AuditEntryWriter;
use OCP\DB\Exception as DBException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Audit\AuditEntryWriter::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Core\AuditEntry::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Core\PlacedAuditEntry::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Core\AuditActor::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Core\AuditChange::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Core\AuditFlowHop::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class AuditEntryWriterTest extends TestCase {

	/**
	 * Each entry becomes one row with the same fields, inserted in order in one call.
	 *
	 * @return void
	 */
	public function testEachEntryBecomesARow(): void {
		$rows   = [];
		$mapper = $this->createMock(AuditTrailMapperInterface::class);
		$mapper->expects($this->once())->method('insertAuditTrails')->willReturnCallback(
			function (array $entries) use (&$rows): array {
				$rows = $entries;
				return $entries;
			}
		);
		$created = new DateTimeImmutable('2026-11-18 10:00:00');

		(new AuditEntryWriter(mapper: $mapper))->writeAuditEntries(
			entries: [
				new AuditEntry(
					uuid: 'u-1',
					change: new AuditChange(action: 'organisation.status', changed: ['status' => ['old' => 'a', 'new' => 'b']], created: $created, objectUuid: 'org-1'),
					actor: new AuditActor(user: 'admin', userName: 'Admin'),
				),
				new AuditEntry(uuid: 'u-2', change: new AuditChange(action: 'settings.changed', changed: [], created: $created), actor: new AuditActor(user: 'system', userName: 'System')),
			]
		);

		$this->assertCount(2, $rows);
		$this->assertInstanceOf(AuditTrail::class, $rows[0]);
		$this->assertSame('u-1', $rows[0]->getUuid());
		$this->assertSame('organisation.status', $rows[0]->getAction());
		$this->assertSame('admin', $rows[0]->getUser());
		$this->assertSame('Admin', $rows[0]->getUserName());
		$this->assertSame(['status' => ['old' => 'a', 'new' => 'b']], $rows[0]->getChanged());
		$this->assertSame('2026-11-18 10:00:00', $rows[0]->getCreated()->format('Y-m-d H:i:s'));
		$this->assertSame('org-1', $rows[0]->getObjectUuid());
		$this->assertSame('u-2', $rows[1]->getUuid());
		$this->assertNull($rows[1]->getObjectUuid());
	}//end testEachEntryBecomesARow()

	/**
	 * A flow's run, node and step are filed on the row only when the entry names them.
	 *
	 * @return void
	 */
	public function testAFlowAttributionIsFiledOnlyWhenGiven(): void {
		$rows   = [];
		$mapper = $this->createMock(AuditTrailMapperInterface::class);
		$mapper->method('insertAuditTrails')->willReturnCallback(
			static function (array $entries) use (&$rows): array {
				$rows = $entries;
				return $entries;
			}
		);

		(new AuditEntryWriter(mapper: $mapper))->writeAuditEntries(
			entries: [
				new AuditEntry(uuid: 'u-1', change: new AuditChange(action: 'flow.hop', changed: [], created: new DateTimeImmutable()), actor: new AuditActor(user: 'alice', userName: 'alice'), flowHop: new AuditFlowHop(run: 'run-1', node: 'node-a', step: 3)),
				new AuditEntry(uuid: 'u-2', change: new AuditChange(action: 'a', changed: [], created: new DateTimeImmutable()), actor: new AuditActor(user: 'system', userName: 'System')),
			]
		);

		$this->assertSame(['run-1', 'node-a', 3], [$rows[0]->getFlowRun(), $rows[0]->getFlowNode(), $rows[0]->getFlowStep()]);
		$this->assertSame([null, null, null], [$rows[1]->getFlowRun(), $rows[1]->getFlowNode(), $rows[1]->getFlowStep()]);
	}//end testAFlowAttributionIsFiledOnlyWhenGiven()

	/**
	 * A database failure reaches the caller.
	 *
	 * @return void
	 */
	public function testAnOrganisationIsStampedOnlyWhenGiven(): void {
		$rows   = [];
		$mapper = $this->createMock(AuditTrailMapperInterface::class);
		$mapper->method('insertAuditTrails')->willReturnCallback(
			static function (array $entries) use (&$rows): array {
				$rows = $entries;
				return $entries;
			}
		);

		(new AuditEntryWriter(mapper: $mapper))->writeAuditEntries(
			entries: [
				new AuditEntry(uuid: 'u-1', change: new AuditChange(action: 'query.run', changed: [], created: new DateTimeImmutable()), actor: new AuditActor(user: 'alice', userName: 'Alice', organisationId: 'org-7')),
				new AuditEntry(uuid: 'u-2', change: new AuditChange(action: 'query.run', changed: [], created: new DateTimeImmutable()), actor: new AuditActor(user: 'alice', userName: 'Alice')),
			]
		);

		$this->assertSame('org-7', $rows[0]->getOrganisationId());
		$this->assertNull($rows[1]->getOrganisationId());
	}//end testAnOrganisationIsStampedOnlyWhenGiven()

	public function testAFailedWriteIsThrown(): void {
		$mapper = $this->createMock(AuditTrailMapperInterface::class);
		$mapper->method('insertAuditTrails')->willThrowException(new DBException('down'));

		$this->expectException(DBException::class);
		(new AuditEntryWriter(mapper: $mapper))->writeAuditEntries(
			entries: [new AuditEntry(uuid: 'u-1', change: new AuditChange(action: 'a', changed: [], created: new DateTimeImmutable()), actor: new AuditActor(user: 'system', userName: 'System'))]
		);
	}//end testAFailedWriteIsThrown()

	/**
	 * A system line is one row by user 'system' with a fresh uuid, dated now.
	 *
	 * @return void
	 */
	public function testASystemLineIsOneSystemRow(): void {
		$rows   = [];
		$mapper = $this->createMock(AuditTrailMapperInterface::class);
		$mapper->expects($this->once())->method('insertAuditTrails')->willReturnCallback(
			function (array $entries) use (&$rows): array {
				$rows = $entries;
				return $entries;
			}
		);
		$before = new DateTimeImmutable('-1 second');

		(new AuditEntryWriter(mapper: $mapper))->recordSystemLine(action: 'bag.load', userName: 'BAG load', changed: ['created' => 3]);

		$this->assertCount(1, $rows);
		$this->assertSame('bag.load', $rows[0]->getAction());
		$this->assertSame('system', $rows[0]->getUser());
		$this->assertSame('BAG load', $rows[0]->getUserName());
		$this->assertSame(['created' => 3], $rows[0]->getChanged());
		$this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-/', (string) $rows[0]->getUuid());
		$this->assertGreaterThanOrEqual($before->getTimestamp(), $rows[0]->getCreated()->getTimestamp());
		$this->assertNull($rows[0]->getObjectUuid());
	}//end testASystemLineIsOneSystemRow()
	/**
	 * A placed entry is filed under its register and schema; a missing one stays empty.
	 *
	 * @return void
	 */
	public function testAPlacedEntryIsFiledUnderItsRegisterAndSchema(): void {
		$rows   = [];
		$mapper = $this->createMock(AuditTrailMapperInterface::class);
		$mapper->expects($this->once())->method('insertAuditTrails')->willReturnCallback(
			function (array $entries) use (&$rows): array {
				$rows = $entries;
				return $entries;
			}
		);
		$entry = new AuditEntry(uuid: 'u-1', change: new AuditChange(action: 'a', changed: ['property' => 'bsn'], created: new DateTimeImmutable(), objectUuid: 'o-1'), actor: new AuditActor(user: 'alice', userName: 'alice'));

		(new AuditEntryWriter(mapper: $mapper))->writeAuditEntries(
			entries: [new PlacedAuditEntry(entry: $entry, register: 14, schema: 24), new PlacedAuditEntry(entry: $entry, schema: 24)]
		);

		$this->assertSame(14, $rows[0]->getRegister());
		$this->assertSame(24, $rows[0]->getSchema());
		$this->assertSame('o-1', $rows[0]->getObjectUuid());
		$this->assertSame(['property' => 'bsn'], $rows[0]->getChanged());
		$this->assertNull($rows[1]->getRegister());
		$this->assertSame(24, $rows[1]->getSchema());
	}//end testAPlacedEntryIsFiledUnderItsRegisterAndSchema()

	/**
	 * An object line is on the object, by the user, now, given the object's retention expiry before it is inserted.
	 *
	 * @return void
	 */
	public function testAnObjectLineIsOnTheObjectWithItsRetentionExpiry(): void {
		$object = new ObjectEntity();
		$object->setId(31);
		$object->setUuid('app-uuid');
		$object->setRegister('4');
		$object->setSchema('9');

		$calls  = [];
		$mapper = $this->createMock(AuditTrailMapperInterface::class);
		$mapper->expects($this->once())->method('applyRetentionExpiry')->with($this->isInstanceOf(AuditTrail::class), $this->identicalTo($object))
			->willReturnCallback(
				function (AuditTrail $row) use (&$calls): AuditTrail {
					$calls[] = 'retention';
					return $row;
				}
			);
		$written = [];
		$mapper->expects($this->once())->method('insert')->willReturnCallback(
			function (AuditTrail $row) use (&$calls, &$written): AuditTrail {
				$calls[]   = 'insert';
				$written[] = $row;
				return $row;
			}
		);

		(new AuditEntryWriter(mapper: $mapper))->recordObjectLine(
			object: $object,
			action: 'schedule.run_as_changed',
			user: 'anna',
			changed: ['schedule' => 'nightly', 'from' => 'bert', 'to' => 'anna']
		);

		$this->assertSame(['retention', 'insert'], $calls);
		$this->assertCount(1, $written);
		$row = $written[0];
		$this->assertSame('schedule.run_as_changed', $row->getAction());
		$this->assertSame('anna', $row->getUser());
		$this->assertSame(31, $row->getObject());
		$this->assertSame('app-uuid', $row->getObjectUuid());
		$this->assertSame(4, $row->getRegister());
		$this->assertSame(9, $row->getSchema());
		$this->assertSame(['schedule' => 'nightly', 'from' => 'bert', 'to' => 'anna'], $row->getChanged());
		$this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', (string)$row->getUuid());
		$this->assertNotNull($row->getCreated());
	}//end testAnObjectLineIsOnTheObjectWithItsRetentionExpiry()
}//end class
