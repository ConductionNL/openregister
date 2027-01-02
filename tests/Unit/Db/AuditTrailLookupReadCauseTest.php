<?php

/**
 * AuditTrailLookupReadCauseTest — a read made inside a lookup is stored with cause `lookup`.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\AuditTrail\AuditTrailMapperServices;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\WriteCause;
use OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

/**
 * The stored `read` row of a guard's read made for a person, against the migrated table.
 *
 * @spec openspec/specs/enhanced-audit-trail/spec.md#requirement-a-read-made-on-a-persons-behalf-names-its-cause-as-a-lookup
 */
final class AuditTrailLookupReadCauseTest extends TestCase {

	/**
	 * The migrated audit table.
	 *
	 * @var MigratedSqliteDatabase
	 */
	private MigratedSqliteDatabase $database;

	/**
	 * The mapper under test, signed in as alice.
	 *
	 * @var AuditTrailMapper
	 */
	private AuditTrailMapper $mapper;

	/**
	 * A mapper over the migrated table with alice signed in.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->database = new MigratedSqliteDatabase($this, ['openregister_audit_trails']);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$user->method('getDisplayName')->willReturn('Alice');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new \RuntimeException('not registered'));
		$request = $this->createMock(IRequest::class);
		$request->method('getId')->willReturn('req-1');

		$this->mapper = new AuditTrailMapper(
			$this->database->idbConnection(),
			new AuditTrailMapperServices($container, new NullLogger(), $session, $request)
		);
	}//end setUp()

	/**
	 * A guard's read of object A inside a lookup: a `read` row for A, cause `lookup`, alice as actor.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md#scenario-a-guard-reads-an-object-for-a-person
	 *
	 * @return void
	 */
	public function testAGuardsReadInsideALookupIsStoredWithCauseLookupAndTheUser(): void {
		(new WriteCause())->asLookup(operation: fn () => $this->mapper->recordRead(object: self::object(uuid: 'case-a')));

		$rows = $this->rows();
		self::assertCount(1, $rows);
		self::assertSame(['read', 'case-a', 'lookup', 'alice'], [$rows[0]['action'], $rows[0]['object_uuid'], $rows[0]['cause'], $rows[0]['user']]);
	}//end testAGuardsReadInsideALookupIsStoredWithCauseLookupAndTheUser()

	/**
	 * The same read outside a lookup is the person's own read.
	 *
	 * @return void
	 */
	public function testTheSameReadOutsideALookupIsThePersonsOwn(): void {
		$this->mapper->recordRead(object: self::object(uuid: 'case-a'));

		self::assertSame(WriteCause::PERSON, $this->rows()[0]['cause']);
	}//end testTheSameReadOutsideALookupIsThePersonsOwn()

	/**
	 * The stored rows, oldest first.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function rows(): array {
		return $this->database->connection()->fetchAllAssociative('SELECT * FROM openregister_audit_trails ORDER BY id');
	}//end rows()

	/**
	 * An object of register 1, schema 2.
	 *
	 * @param string $uuid The object's uuid.
	 *
	 * @return ObjectEntity
	 */
	private static function object(string $uuid): ObjectEntity {
		$object = new ObjectEntity();
		$object->setId(7);
		$object->setUuid($uuid);
		$object->setRegister('1');
		$object->setSchema('2');
		$object->setObject(['title' => 'A']);

		return $object;
	}//end object()
}//end class
