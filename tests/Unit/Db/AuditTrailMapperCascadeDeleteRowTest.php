<?php

/**
 * A cascade-tagged delete is stored as one audit row, written once.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 * @author   Conduction <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\AuditTrail\AuditTrailMapperServices;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

/**
 * The row a referential-integrity cascade delete leaves behind, read back from the migrated table.
 */
#[CoversClass(\OCA\OpenRegister\Db\AuditTrailMapper::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\AuditTrailMapperServices::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\AuditedChange::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\AuditedChangeDetails::class)]
class AuditTrailMapperCascadeDeleteRowTest extends TestCase {

	private const ROOT = '9c1f0e4b-1d2a-4b3c-8d4e-5f6a7b8c9d01';

	/**
	 * A delete with cascade context stores one row with the trigger and the whole context, unsealed and unchanged after the insert.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md#scenario-cascade-tagged-delete-writes-exactly-one-audit-statement
	 *
	 * @return void
	 */
	public function testACascadeTaggedDeleteIsOneRowWrittenOnce(): void {
		$database = new MigratedSqliteDatabase($this, ['openregister_audit_trails']);
		$mapper   = new AuditTrailMapper(
			db: $database->idbConnection(),
			services: new AuditTrailMapperServices(container: $this->createMock(ContainerInterface::class), logger: new NullLogger(), userSession: $this->createMock(IUserSession::class), request: $this->createMock(IRequest::class))
		);

		$object = new ObjectEntity();
		$object->setUuid('dependant-1');
		$object->setRegister('1');
		$object->setSchema('2');
		$object->setObject(['title' => 'Activity']);
		$object->setVersion('1.0.1');

		$context = ['triggerObject' => self::ROOT, 'triggerSchema' => 'person', 'action_type' => 'referential_integrity.cascade_delete', 'property' => 'owner'];
		$mapper->createAuditTrail(old: $object, new: null, action: 'delete', cascadeContext: $context);

		$qb   = $database->idbConnection()->getQueryBuilder();
		$rows = $qb->select('*')->from('openregister_audit_trails')->executeQuery()->fetchAll();

		$this->assertCount(1, $rows, 'one INSERT, one row');
		$this->assertSame('delete', $rows[0]['action']);
		$this->assertSame(self::ROOT, $rows[0]['trigger_object']);
		$this->assertNull($rows[0]['hash'], 'no UPDATE sealed the row: sealing is left to the sweep');

		$changed = json_decode((string) $rows[0]['changed'], true);
		$this->assertSame('referential_integrity', $changed['triggeredBy']);
		$this->assertSame($context, $changed['cascadeContext']);
	}
}//end class
