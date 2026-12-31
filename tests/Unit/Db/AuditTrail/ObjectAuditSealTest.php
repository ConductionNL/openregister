<?php

/**
 * ObjectAuditSealTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\AuditTrail
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\AuditTrail;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use InvalidArgumentException;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrail\AuditedChange;
use OCA\OpenRegister\Db\AuditTrail\ObjectAuditSeal;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Sealing an object writes one audit line for it under a given uuid, with the extra fields merged into its changes;
 * the chain hashes of a line are read back by that uuid, or null when the line cannot be read.
 */
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\AuditedChange::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\AuditedChangeDetails::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[CoversClass(\OCA\OpenRegister\Db\AuditTrail\ObjectAuditSeal::class)]
class ObjectAuditSealTest extends TestCase {

	public function testAnObjectIsSealedAsOneLineWithTheExtraFieldsAndUuid(): void {
		$object   = new ObjectEntity();
		$row      = new AuditTrail();
		$row->setChanged(['title' => ['old' => 'a', 'new' => 'b']]);
		$inserted = [];

		$trails = $this->createMock(AuditTrailMapperInterface::class);
		$trails->expects($this->once())->method('buildEntry')->willReturnCallback(
			function (AuditedChange $change) use ($object, $row): AuditTrail {
				$this->assertSame($object, $change->old);
				$this->assertSame($object, $change->new);
				$this->assertSame('archive.seal', $change->action);
				return $row;
			}
		);
		$trails->expects($this->once())->method('insertAuditTrails')->willReturnCallback(
			static function (array $entries) use (&$inserted): array {
				$inserted = $entries;
				return [];
			}
		);

		(new ObjectAuditSeal(auditTrails: $trails))->sealObjectLine(
			object: $object,
			action: 'archive.seal',
			fields: ['sealedBy' => 'archivist', 'title' => 'overridden'],
			uuid: 'a0b1c2d3-0000-4000-8000-000000000001'
		);

		$this->assertSame([$row], $inserted);
		$this->assertSame('a0b1c2d3-0000-4000-8000-000000000001', $row->getUuid());
		$this->assertSame(['title' => 'overridden', 'sealedBy' => 'archivist'], $row->getChanged());
	}//end testAnObjectIsSealedAsOneLineWithTheExtraFieldsAndUuid()

	public function testOnlyAStoredObjectEntityCanBeSealed(): void {
		$trails = $this->createMock(AuditTrailMapperInterface::class);
		$trails->expects($this->never())->method('insertAuditTrails');

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Only a stored object entity can be sealed into the audit trail.');

		(new ObjectAuditSeal(auditTrails: $trails))->sealObjectLine(
			object: $this->createMock(ObjectEntityInterface::class),
			action: 'archive.seal',
			fields: [],
			uuid: 'x'
		);
	}//end testOnlyAStoredObjectEntityCanBeSealed()

	public function testTheChainHashesOfALineAreReadByItsUuid(): void {
		$row = new AuditTrail();
		$row->setHash('h2');
		$row->setPreviousHash('h1');

		$trails = $this->createMock(AuditTrailMapperInterface::class);
		$trails->expects($this->once())->method('findTrail')->willReturnCallback(
			function (ListQuery $query) use ($row): array {
				$this->assertSame(1, $query->limit);
				$this->assertSame(['uuid' => 'line-1'], $query->filters);
				return [$row];
			}
		);

		$this->assertSame(['hash' => 'h2', 'previousHash' => 'h1'], (new ObjectAuditSeal(auditTrails: $trails))->chainHashesOf(uuid: 'line-1'));
	}//end testTheChainHashesOfALineAreReadByItsUuid()

	public function testAMissingOrUnreadableLineHasNoChainHashes(): void {
		$empty = $this->createMock(AuditTrailMapperInterface::class);
		$empty->method('findTrail')->willReturn([]);
		$failing = $this->createMock(AuditTrailMapperInterface::class);
		$failing->method('findTrail')->willThrowException(new RuntimeException('db down'));
		$scalar = $this->createMock(AuditTrailMapperInterface::class);
		$scalar->method('findTrail')->willReturn(['not a row']);

		$this->assertNull((new ObjectAuditSeal(auditTrails: $empty))->chainHashesOf(uuid: 'line-1'));
		$this->assertNull((new ObjectAuditSeal(auditTrails: $failing))->chainHashesOf(uuid: 'line-1'));
		$this->assertNull((new ObjectAuditSeal(auditTrails: $scalar))->chainHashesOf(uuid: 'line-1'));
	}//end testAMissingOrUnreadableLineHasNoChainHashes()
}//end class
