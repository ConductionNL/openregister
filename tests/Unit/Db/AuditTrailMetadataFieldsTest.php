<?php

/**
 * Every audit row of an object write carries who, where, when and which version.
 *
 * Pins the metadata a reviewer needs to reconstruct a change from the trail
 * alone: the acting user and their display name, the PHP session id, the
 * Nextcloud request id, the client address, a server-side timestamp and the
 * version the change produced.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use DateTime;
use OCA\OpenRegister\Db\AuditTrail\AuditedChange;
use OCA\OpenRegister\Db\AuditTrail\AuditTrailMapperServices;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\AuditSessionDigest;
use OCP\IConfig;
use OCP\IDBConnection;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The metadata fields of an update's audit row.
 */
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
final class AuditTrailMetadataFieldsTest extends TestCase {

	/**
	 * A mapper whose session user is behandelaar-1 (Jan de Vries), on request req-42 from 192.0.2.10.
	 *
	 * @return AuditTrailMapper
	 */
	private function mapper(): AuditTrailMapper {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('behandelaar-1');
		$user->method('getDisplayName')->willReturn('Jan de Vries');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$config = $this->createMock(originalClassName: IConfig::class);
		$config->method('getSystemValueString')->willReturnMap(valueMap: [['secret', '', 'instance-secret']]);
		$digest    = new AuditSessionDigest(config: $config);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($digest): object {
				if ($id === AuditSessionDigest::class) {
					return $digest;
				}

				throw new RuntimeException(message: 'not registered');
			}
		);
		$request = $this->createMock(IRequest::class);
		$request->method('getId')->willReturn('req-42');
		$request->method('getRemoteAddress')->willReturn('192.0.2.10');

		return new AuditTrailMapper(
			$this->createMock(IDBConnection::class),
			new AuditTrailMapperServices($container, $this->createMock(LoggerInterface::class), $session, $request)
		);
	}//end mapper()

	/**
	 * One state of the object, at the given version and title.
	 *
	 * @param string $version The object's version.
	 * @param string $title   The object's title.
	 *
	 * @return ObjectEntity
	 */
	private static function state(string $version, string $title): ObjectEntity {
		$object = new ObjectEntity();
		$object->setId(7);
		$object->setUuid('5b0e1c2d-3f4a-4b5c-8d6e-7f8091a2b3c4');
		$object->setRegister('1');
		$object->setSchema('2');
		$object->setVersion($version);
		$object->setObject(['title' => $title]);

		return $object;
	}//end state()

	/**
	 * An update's row names the user and display name, the session (as a keyed hash), the request, the client address,
	 * a server-side timestamp taken at the write, and the version the update produced.
	 *
	 * @spec openspec/specs/content-versioning/spec.md#scenario-metadata-fields-on-every-audit-trail-entry
	 *
	 * @return void
	 */
	public function testAnUpdateRowCarriesEveryMetadataField(): void {
		$previousSession = session_id();
		session_id(id: 'sess-behandelaar-1');

		try {
			$before = new DateTime();
			$row    = $this->mapper()->buildEntry(
				change: new AuditedChange(old: self::state('1.0.0', 'Geluidsoverlast'), new: self::state('1.0.1', 'Geluidsoverlast Dorpsstraat'))
			);
			$after  = new DateTime();
		} finally {
			session_id(id: $previousSession);
		}

		$this->assertSame(expected: 'update', actual: $row->getAction());
		$this->assertSame(expected: 'behandelaar-1', actual: $row->getUser());
		$this->assertSame(expected: 'Jan de Vries', actual: $row->getUserName());
		// The session is stored as a keyed hash, never as the raw id (audit-session-hash).
		$this->assertSame(
			expected: 'h1:'.hash_hmac(algo: 'sha256', data: 'sess-behandelaar-1', key: 'openregister-audit-session|instance-secret'),
			actual: $row->getSession()
		);
		$this->assertSame(expected: 'req-42', actual: $row->getRequest());
		$this->assertSame(expected: '192.0.2.10', actual: $row->getIpAddress());
		$this->assertSame(expected: '1.0.1', actual: $row->getVersion(), message: 'the version the update produced, not the one it replaced');
		$this->assertSame(expected: 1, actual: (int)$row->getRegister());
		$this->assertSame(expected: 2, actual: (int)$row->getSchema());
		$this->assertInstanceOf(expected: DateTime::class, actual: $row->getCreated());
		$this->assertGreaterThanOrEqual(expected: $before->getTimestamp(), actual: $row->getCreated()->getTimestamp());
		$this->assertLessThanOrEqual(expected: $after->getTimestamp(), actual: $row->getCreated()->getTimestamp());
	}//end testAnUpdateRowCarriesEveryMetadataField()
}//end class
