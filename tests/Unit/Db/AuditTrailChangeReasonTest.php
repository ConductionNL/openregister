<?php

/**
 * An update body's `_reason` ends up as `changed._reason` on the audit entry of that write.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/content-versioning/spec.md#requirement-version-metadata-must-capture-comprehensive-context
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrail\AuditedChange;
use OCA\OpenRegister\Db\AuditTrail\AuditTrailMapperServices;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\ChangeReason;
use OCP\IDBConnection;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * @covers \OCA\OpenRegister\Db\AuditTrailMapper
 * @uses   \OCA\OpenRegister\Service\ChangeReason
 */
class AuditTrailChangeReasonTest extends TestCase {

	/**
	 * A mapper with no database, no user and no optional collaborators.
	 *
	 * @return AuditTrailMapper The mapper.
	 */
	private function mapper(): AuditTrailMapper {
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willThrowException(new \RuntimeException(message: 'not registered'));
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getId')->willReturn('req-1');
		$request->method('getRemoteAddress')->willReturn('127.0.0.1');
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn(null);
		$services = new AuditTrailMapperServices(
			container: $container,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			userSession: $session,
			request: $request
		);

		return new AuditTrailMapper(db: $this->createMock(originalClassName: IDBConnection::class), services: $services);
	}//end mapper()

	/**
	 * An object with the given title.
	 *
	 * @param string $title The title.
	 *
	 * @return ObjectEntity The object.
	 */
	private static function object(string $title): ObjectEntity {
		$object = new ObjectEntity();
		$object->setId(7);
		$object->setUuid('u-7');
		$object->setRegister('1');
		$object->setSchema('2');
		$object->setObject(['title' => $title]);
		$object->setVersion('1.0.1');

		return $object;
	}//end object()

	/**
	 * The entry of an update that changes the title.
	 *
	 * @return AuditTrail The entry.
	 */
	private function update(): AuditTrail {
		$change = new AuditedChange(old: self::object(title: 'Overlast'), new: self::object(title: 'Geluidsoverlast'), action: 'update');

		return $this->mapper()->buildEntry(change: $change);
	}//end update()

	/**
	 * Scenario "Optional change reason": the reason is a `_reason` key next to the field changes.
	 *
	 * @return void
	 */
	public function testAnUpdateWithAReasonRecordsItInChanged(): void {
		$row = (new ChangeReason())->during(reason: 'Caller corrected the title', operation: fn (): AuditTrail => $this->update());

		$this->assertSame(expected: 'Caller corrected the title', actual: $row->getChanged()['_reason']);
		$this->assertArrayHasKey(key: 'title', array: $row->getChanged(), message: 'the field change is kept beside the reason');
	}//end testAnUpdateWithAReasonRecordsItInChanged()

	/**
	 * An update without a reason has no reason key.
	 *
	 * @return void
	 */
	public function testAnUpdateWithoutAReasonHasNoReasonKey(): void {
		$this->assertArrayNotHasKey(key: '_reason', array: $this->update()->getChanged());
	}//end testAnUpdateWithoutAReasonHasNoReasonKey()

	/**
	 * A delete entry never takes the reason.
	 *
	 * @return void
	 */
	public function testADeleteDoesNotTakeTheReason(): void {
		$delete = new AuditedChange(old: self::object(title: 'x'), new: null, action: 'delete');
		$row    = (new ChangeReason())->during(reason: 'cleanup', operation: fn (): AuditTrail => $this->mapper()->buildEntry(change: $delete));

		$this->assertArrayNotHasKey(key: '_reason', array: ($row->getChanged() ?? []));
	}//end testADeleteDoesNotTakeTheReason()
}//end class
