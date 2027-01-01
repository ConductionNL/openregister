<?php

/**
 * A write refused for a stale version leaves an audit row that names both versions and the actor.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers and mock builders use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use DateTime;
use OCA\OpenRegister\Controller\Support\ConflictTrail;
use OCA\OpenRegister\Controller\Support\ObjectVersionGuard;
use OCA\OpenRegister\Controller\Support\SentWrite;
use OCA\OpenRegister\Controller\Support\VersionClaim;
use OCA\OpenRegister\Db\AuditTrail\AuditTrailMapperServices;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

/**
 * Runs the version guard against the real audit trail mapper on SQLite and reads the stored row back.
 *
 * @spec openspec/specs/objects-crud/spec.md
 */
final class ConflictTrailRefusalRowTest extends TestCase {

	private const CURRENT = '2026-05-01T12:00:00+00:00';

	private const EXPECTED = '2026-04-01T00:00:00+00:00';

	private MigratedSqliteDatabase $database;

	protected function setUp(): void {
		$this->database = new MigratedSqliteDatabase($this, ['openregister_audit_trails']);
	}//end setUp()

	/**
	 * Scenario "the refusal is on the audit trail": the row is a `refused` entry on the object,
	 * names the expected and the current version, and is attributed to the signed-in caller.
	 *
	 * @return void
	 */
	public function testARefusedWriteLeavesARowNamingBothVersionsAndTheActor(): void {
		$response = $this->guard(uid: 'alice')->refusal($this->stored(), new SentWrite(['title' => 'x']));
		$this->assertSame(409, $response?->getStatus());

		$rows = $this->database->connection()->fetchAllAssociative(
			'SELECT action, object_uuid, user, user_name, changed FROM openregister_audit_trails'
		);
		$this->assertCount(1, $rows);
		$this->assertSame('refused', $rows[0]['action']);
		$this->assertSame('obj-1', $rows[0]['object_uuid']);
		$this->assertSame('alice', $rows[0]['user']);
		$this->assertSame('Alice A.', $rows[0]['user_name']);

		$changed = json_decode((string)$rows[0]['changed'], true);
		$this->assertSame('version-conflict', $changed['reason']);
		$this->assertSame(self::EXPECTED, $changed['expectedUpdated']);
		$this->assertSame(self::CURRENT, $changed['currentUpdated']);
	}//end testARefusedWriteLeavesARowNamingBothVersionsAndTheActor()

	/**
	 * A write whose claim matches the stored version writes no refusal row.
	 *
	 * @return void
	 */
	public function testAMatchingClaimLeavesNoRow(): void {
		$this->assertNull($this->guard(uid: 'alice', claimed: self::CURRENT)->refusal($this->stored(), new SentWrite(['title' => 'x'])));
		$this->assertSame([], $this->database->connection()->fetchAllAssociative('SELECT id FROM openregister_audit_trails'));
	}//end testAMatchingClaimLeavesNoRow()

	/**
	 * The guard for a caller who claims a version, wired to the real mapper.
	 *
	 * @param string $uid     The signed-in user.
	 * @param string $claimed The version the caller claims to have read.
	 *
	 * @return ObjectVersionGuard
	 */
	private function guard(string $uid, string $claimed = self::EXPECTED): ObjectVersionGuard {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key): ?string => ($key === '_expectedUpdated') ? $claimed : null
		);
		$request->method('getHeader')->willReturn('');
		$request->method('getRemoteAddress')->willReturn('10.1.2.3');

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$user->method('getDisplayName')->willReturn(ucfirst($uid) . ' ' . strtoupper($uid[0]) . '.');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$mapper = new AuditTrailMapper(
			$this->database->idbConnection(),
			new AuditTrailMapperServices($this->createMock(ContainerInterface::class), new NullLogger(), $session, $request)
		);

		return new ObjectVersionGuard(
			new VersionClaim($request),
			$this->createMock(ContainerInterface::class),
			new ConflictTrail($mapper, new NullLogger()),
			new NullLogger()
		);
	}//end guard()

	/**
	 * The stored object, last changed at CURRENT.
	 *
	 * @return ObjectEntity
	 */
	private function stored(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setId(7);
		$object->setUuid('obj-1');
		$object->setRegister('1');
		$object->setSchema('2');
		$object->setUpdated(new DateTime(self::CURRENT));
		return $object;
	}//end stored()
}//end class
