<?php

/**
 * OpenRegister AuditTrailMapperIntegrityActionTest
 *
 * The audit trail records what referential integrity did to an object: the
 * row it builds, the scope it takes from the entry, and that it is stamped
 * before it is inserted.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrail\AuditTrailMapperServices;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\Audit\IntegrityAuditEntry;
use OCP\IDBConnection;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Db\AuditTrailMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Core\Audit\IntegrityAuditEntry::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrailMapper::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\AuditTrailMapperServices::class)]
final class AuditTrailMapperIntegrityActionTest extends TestCase {

	/**
	 * The row carries the entry's action, object, change and actor, and a fresh uuid and moment.
	 *
	 * @return void
	 */
	public function testTheRowCarriesTheEntry(): void {
		$row = AuditTrailMapper::integrityRow(
			entry: new IntegrityAuditEntry(action: 'referential_integrity.set_null', objectUuid: 'obj-1', changed: ['property' => 'ref'], userId: 'admin')
		);

		self::assertSame('referential_integrity.set_null', $row->getAction());
		self::assertSame('obj-1', $row->getObjectUuid());
		self::assertSame(['property' => 'ref'], $row->getChanged());
		self::assertSame('admin', $row->getUser());
		self::assertNotEmpty($row->getUuid());
		self::assertNotNull($row->getCreated());
		self::assertNull($row->getSchema());
		self::assertNull($row->getRegister());
	}//end testTheRowCarriesTheEntry()

	/**
	 * A schema and register the entry names scope the row, as integers.
	 *
	 * @return void
	 */
	public function testTheRowIsScopedToTheNamedSchemaAndRegister(): void {
		$entry = (new IntegrityAuditEntry(action: 'a', objectUuid: 'o', changed: [], userId: 'u'))->within(schemaId: '5', registerId: '9');

		$row = AuditTrailMapper::integrityRow(entry: $entry);

		self::assertSame(5, $row->getSchema());
		self::assertSame(9, $row->getRegister());
	}//end testTheRowIsScopedToTheNamedSchemaAndRegister()

	/**
	 * The row is stamped from the entry's object, then inserted, and returned.
	 *
	 * @return void
	 */
	public function testTheRowIsStampedFromTheObjectThenInserted(): void {
		$object = new ObjectEntity();
		$steps  = [];

		$mapper = $this->mapperWith(session: $this->createMock(IUserSession::class), request: $this->createMock(IRequest::class));
		$mapper->expects(self::once())->method('applyRetentionExpiry')->willReturnCallback(
			static function (AuditTrail $auditTrail, ?ObjectEntity $objectEntity) use (&$steps, $object): AuditTrail {
				self::assertSame($object, $objectEntity);
				$steps[] = 'stamp';
				return $auditTrail;
			}
		);
		$mapper->expects(self::once())->method('insert')->willReturnCallback(
			static function (AuditTrail $auditTrail) use (&$steps): AuditTrail {
				$steps[] = 'insert:' . $auditTrail->getObjectUuid();
				return $auditTrail;
			}
		);

		$row = $mapper->recordIntegrityAction(entry: (new IntegrityAuditEntry(action: 'a', objectUuid: 'obj-2', changed: [], userId: 'u'))->about($object));

		self::assertSame(['stamp', 'insert:obj-2'], $steps);
		self::assertSame('obj-2', $row->getObjectUuid());
	}//end testTheRowIsStampedFromTheObjectThenInserted()

	/**
	 * A failed insert is thrown to the caller, who decides whether it blocks.
	 *
	 * @return void
	 */
	public function testAFailedInsertIsThrown(): void {
		$mapper = $this->mapperWith(session: $this->createMock(IUserSession::class), request: $this->createMock(IRequest::class));
		$mapper->method('applyRetentionExpiry')->willReturnArgument(0);
		$mapper->method('insert')->willThrowException(new \RuntimeException('insert failed'));

		$this->expectExceptionMessage('insert failed');
		$mapper->recordIntegrityAction(entry: new IntegrityAuditEntry(action: 'a', objectUuid: 'o', changed: [], userId: 'u'));
	}//end testAFailedInsertIsThrown()

	/**
	 * A mapper over the given session and request, with the retention stamp and the insert stubbed.
	 *
	 * @param IUserSession $session The session.
	 * @param IRequest     $request The request.
	 *
	 * @return AuditTrailMapper&MockObject
	 */
	private function mapperWith(IUserSession $session, IRequest $request): AuditTrailMapper&MockObject {
		return $this->getMockBuilder(AuditTrailMapper::class)
			->setConstructorArgs(
				[
					$this->createMock(IDBConnection::class),
					new AuditTrailMapperServices($this->createMock(ContainerInterface::class), $this->createMock(LoggerInterface::class), $session, $request),
				]
			)
			->onlyMethods(['applyRetentionExpiry', 'insert'])
			->getMock();
	}//end mapperWith()

	/**
	 * Every integrity row carries the deleting user's display name, session, request and address.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md#requirement-audittrail-entries-for-all-referential-integrity-actions-must-include-the-initiating-user-context
	 * @spec openspec/specs/deletion-audit-trail/spec.md#scenario-api-consumer-context-via-jwt
	 */
	public function testEveryRowOfTheChainCarriesTheDeletersNameAndRequest(): void {
		$admin = $this->createMock(IUser::class);
		$admin->method('getUID')->willReturn('admin');
		$admin->method('getDisplayName')->willReturn('Anne Admin');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($admin);
		$request = $this->createMock(IRequest::class);
		$request->method('getId')->willReturn('req-456');
		$request->method('getRemoteAddress')->willReturn('203.0.113.7');

		$mapper = $this->mapperWith(session: $session, request: $request);
		$mapper->method('applyRetentionExpiry')->willReturnArgument(0);
		$mapper->method('insert')->willReturnArgument(0);

		$rows = [];
		foreach (['referential_integrity.cascade_delete', 'referential_integrity.set_null'] as $action) {
			$rows[] = $mapper->recordIntegrityAction(entry: new IntegrityAuditEntry(action: $action, objectUuid: 'order-1', changed: [], userId: 'admin'));
		}

		foreach ($rows as $row) {
			self::assertSame(['admin', 'Anne Admin', session_id(), 'req-456', '203.0.113.7'], [$row->getUser(), $row->getUserName(), $row->getSession(), $row->getRequest(), $row->getIpAddress()]);
		}
	}//end testEveryRowOfTheChainCarriesTheDeletersNameAndRequest()

	/**
	 * A row for a user who is not the session's carries that user's id as its name.
	 *
	 * @return void
	 */
	public function testAnotherUsersRowIsNamedByItsId(): void {
		$other = $this->createMock(IUser::class);
		$other->method('getUID')->willReturn('someone-else');
		$other->method('getDisplayName')->willReturn('Someone Else');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($other);

		$mapper = $this->mapperWith(session: $session, request: $this->createMock(IRequest::class));
		$mapper->method('applyRetentionExpiry')->willReturnArgument(0);
		$mapper->method('insert')->willReturnArgument(0);

		$row = $mapper->recordIntegrityAction(entry: new IntegrityAuditEntry(action: 'a', objectUuid: 'o', changed: [], userId: 'admin'));

		self::assertSame('admin', $row->getUserName());
	}//end testAnotherUsersRowIsNamedByItsId()
}//end class
