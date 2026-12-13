<?php

/**
 * Unit tests for the cascade restore value objects: the context items are judged against,
 * the store bundle the service acts through, and one item's verdict.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Deletion
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Deletion;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTimeImmutable;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Deletion\CascadeRestoreContext;
use OCA\OpenRegister\Service\Deletion\CascadeRestoreStore;
use OCA\OpenRegister\Service\Deletion\CascadeVerdict;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\Deletion\CascadeRestoreContext
 * @covers \OCA\OpenRegister\Service\Deletion\CascadeRestoreStore
 * @covers \OCA\OpenRegister\Service\Deletion\CascadeVerdict
 *
 * @uses \OCA\OpenRegister\Db\ObjectEntity
 * @uses \OCA\OpenRegister\Db\MagicMapper\StatisticsScope
 * @uses \OCA\OpenRegister\Kernel\Contracts\ListQuery
 */
final class CascadeRestoreValuesTest extends TestCase {

	/**
	 * The context answers an object the delete acted on that still exists, and null for a destroyed one.
	 *
	 * @return void
	 */
	public function testTheContextAnswersAFoundObjectAndNullForADestroyedOne(): void {
		$root  = new ObjectEntity();
		$child = new ObjectEntity();
		$now   = new DateTimeImmutable('2026-12-13T08:00:00Z');

		$context = new CascadeRestoreContext(root: $root, now: $now, found: ['child-1' => $child]);

		$this->assertSame($root, $context->root);
		$this->assertSame($now, $context->now);
		$this->assertSame($child, $context->objectOf(uuid: 'child-1'));
		$this->assertNull($context->objectOf(uuid: 'destroyed-1'));
	}//end testTheContextAnswersAFoundObjectAndNullForADestroyedOne()

	/**
	 * The store keeps the four collaborators it is given, each under its own name.
	 *
	 * @return void
	 */
	public function testTheStoreKeepsEachCollaboratorUnderItsOwnName(): void {
		$auditTrails = $this->createMock(AuditTrailMapperInterface::class);
		$objects     = $this->createMock(MagicMapperInterface::class);
		$operations  = $this->createMock(ObjectOperationsInterface::class);
		$db          = $this->createMock(IDBConnection::class);

		$store = new CascadeRestoreStore(auditTrails: $auditTrails, objects: $objects, operations: $operations, db: $db);

		$this->assertSame($auditTrails, $store->auditTrails);
		$this->assertSame($objects, $store->objects);
		$this->assertSame($operations, $store->operations);
		$this->assertSame($db, $store->db);
	}//end testTheStoreKeepsEachCollaboratorUnderItsOwnName()

	/**
	 * A verdict without a property or relink value carries nulls; a relink verdict carries both.
	 *
	 * @return void
	 */
	public function testAVerdictCarriesItsClassReasonAndOptionalRelink(): void {
		$plain = new CascadeVerdict(class: 'restorable', reason: 'deleted by this act');
		$this->assertSame('restorable', $plain->class);
		$this->assertSame('deleted by this act', $plain->reason);
		$this->assertNull($plain->property);
		$this->assertNull($plain->relinkTo);

		$relink = new CascadeVerdict(class: 'relink', reason: 'set to null by this act', property: 'owner', relinkTo: 'uuid-1');
		$this->assertSame('owner', $relink->property);
		$this->assertSame('uuid-1', $relink->relinkTo);
	}//end testAVerdictCarriesItsClassReasonAndOptionalRelink()
}//end class
