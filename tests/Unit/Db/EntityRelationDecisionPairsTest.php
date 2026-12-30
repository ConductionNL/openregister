<?php

/**
 * Unit tests for the pair bundles of EntityRelationDecisionWriter.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\EntityRelationDecisionNotices;
use OCA\OpenRegister\Db\EntityRelationDecisionStore;
use OCA\OpenRegister\Db\EntityRelationMapper;
use OCA\OpenRegister\Kernel\Contracts\Core\RetainedAuditRowInterface;
use OCA\OpenRegister\Kernel\Contracts\EntityEvents\RecordEventsInterface;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Every service given to a pair is reachable on it under its own name.
 */
#[CoversClass(\OCA\OpenRegister\Db\EntityRelationDecisionNotices::class)]
#[CoversClass(\OCA\OpenRegister\Db\EntityRelationDecisionStore::class)]
class EntityRelationDecisionPairsTest extends TestCase {

	/**
	 * The store pair holds the mapper and the connection it was given.
	 *
	 * @return void
	 */
	public function testTheStoreHoldsTheMapperAndTheConnection(): void {
		$mapper = $this->createMock(originalClassName: EntityRelationMapper::class);
		$db     = $this->createMock(originalClassName: IDBConnection::class);

		$store = new EntityRelationDecisionStore(mapper: $mapper, db: $db);

		$this->assertSame(expected: $mapper, actual: $store->mapper);
		$this->assertSame(expected: $db, actual: $store->db);
	}//end testTheStoreHoldsTheMapperAndTheConnection()

	/**
	 * The notices pair holds the audit-row port and the event recorder it was given.
	 *
	 * @return void
	 */
	public function testTheNoticesHoldTheAuditPortAndTheEvents(): void {
		$audit  = $this->createMock(originalClassName: RetainedAuditRowInterface::class);
		$events = $this->createMock(originalClassName: RecordEventsInterface::class);

		$notices = new EntityRelationDecisionNotices(auditTrailMapper: $audit, entityEvents: $events);

		$this->assertSame(expected: $audit, actual: $notices->auditTrailMapper);
		$this->assertSame(expected: $events, actual: $notices->entityEvents);
	}//end testTheNoticesHoldTheAuditPortAndTheEvents()
}//end class
