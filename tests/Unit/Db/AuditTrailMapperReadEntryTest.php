<?php

/**
 * A read entry names the reader and the object, never the object's data.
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
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-sensitive-data-reads-must-be-audited
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\AuditTrail\AuditedChange;
use OCA\OpenRegister\Db\AuditTrail\AuditedChangeDetails;
use OCA\OpenRegister\Db\AuditTrail\AuditTrailMapperServices;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCP\IDBConnection;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Builds the entry a read of an object with personal data writes, and checks
 * that none of the object's values travel into it.
 */
class AuditTrailMapperReadEntryTest extends TestCase {

	/**
	 * Personal values the object holds; none of them may reach the entry.
	 */
	private const PERSONAL = [
		'name' => 'Jan Jansen',
		'bsn' => '999993653',
		'address' => 'Dorpsstraat 1, Utrecht',
	];

	/**
	 * The mapper with `clerk-1` signed in.
	 *
	 * @return AuditTrailMapper
	 */
	private function mapper(): AuditTrailMapper {
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willThrowException(new \RuntimeException('not registered'));

		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getId')->willReturn('req-1');
		$request->method('getRemoteAddress')->willReturn('127.0.0.1');

		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('clerk-1');
		$user->method('getDisplayName')->willReturn('Clerk One');

		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return new AuditTrailMapper(
			db: $this->createMock(originalClassName: IDBConnection::class),
			services: new AuditTrailMapperServices(
				container: $container,
				logger: $this->createMock(originalClassName: LoggerInterface::class),
				userSession: $session,
				request: $request
			)
		);
	}//end mapper()

	/**
	 * The object a resident's record is stored as.
	 *
	 * @param array<string, string> $data The object's values.
	 *
	 * @return ObjectEntity
	 */
	private static function resident(array $data = self::PERSONAL): ObjectEntity {
		$object = new ObjectEntity();
		$object->setId(123);
		$object->setUuid('resident-123');
		$object->setRegister('1');
		$object->setSchema('2');
		$object->setObject($data);
		$object->setVersion('1.0.0');
		return $object;
	}//end resident()

	/**
	 * A read is logged with action `read`, the reader and the object's UUID.
	 *
	 * @return void
	 */
	public function testAReadEntryNamesTheReaderAndTheObject(): void {
		$entry = $this->mapper()->buildEntry(change: new AuditedChange(
			old: self::resident(),
			new: self::resident(),
			action: 'read',
			details: new AuditedChangeDetails()
		));

		$this->assertSame(expected: 'read', actual: $entry->getAction());
		$this->assertSame(expected: 'clerk-1', actual: $entry->getUser());
		$this->assertSame(expected: 'resident-123', actual: $entry->getObjectUuid());
		$this->assertSame(expected: [], actual: $entry->getChanged() ?? [], message: 'a read carries no changed fields');
	}//end testAReadEntryNamesTheReaderAndTheObject()

	/**
	 * None of the object's values appear anywhere in the serialised entry.
	 *
	 * @return void
	 */
	public function testAReadEntryCarriesNoObjectData(): void {
		// The old state is empty, so an entry that diffed would carry every value.
		$entry = $this->mapper()->buildEntry(change: new AuditedChange(
			old: self::resident(data: []),
			new: self::resident(),
			action: 'read',
			details: new AuditedChangeDetails()
		));

		$serialised = (string) json_encode($entry->jsonSerialize(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
		foreach (self::PERSONAL as $field => $value) {
			$this->assertStringNotContainsString(needle: $value, haystack: $serialised, message: "the read entry must not hold the object's $field");
		}
	}//end testAReadEntryCarriesNoObjectData()
}//end class
