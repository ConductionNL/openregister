<?php

/**
 * A reader's history of an object is not narrowed to the address the route names.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Audit;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions and mock builders.

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Audit\HistoryEntryRedactor;
use OCA\OpenRegister\Service\Audit\ObjectHistoryForReaders;
use OCA\OpenRegister\Service\Audit\ObjectHistoryPurpose;
use OCA\OpenRegister\Service\Audit\ObjectHistoryServices;
use OCA\OpenRegister\Service\Audit\PurposeGuard;
use OCA\OpenRegister\Service\Audit\ReadEventVisibility;
use OCA\OpenRegister\Service\Object\ObjectReadAccessInterface;
use OCA\OpenRegister\Tests\Support\AuditTrailListing;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;

#[CoversClass(\OCA\OpenRegister\Service\Audit\ObjectHistoryForReaders::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ObjectRef::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\ObjectHistoryServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\ObjectHistoryPurpose::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\ReadableObject::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail::class)]
final class ObjectHistoryAfterAMoveTest extends TestCase {

	/**
	 * The route's register and schema go, the caller's own filters stay.
	 *
	 * @return void
	 */
	public function testTheRouteAddressDoesNotNarrowTheHistory(): void {
		$seen = null;
		$audit = $this->createMock(AuditTrailMapper::class);
		$audit->method('findTrail')->willReturnCallback(AuditTrailListing::positional(
			static function (?int $limit, ?int $offset, array $filters) use (&$seen): array {
				$seen = $filters;
				return [];
			}
		));

		$this->history(audit: $audit)->page(
			ref: new ObjectRef(register: '5', schema: '7', id: 'u-1'),
			params: ['filters' => ['register' => '5', 'schema' => '7', 'action' => 'update']]
		);

		$this->assertSame(['action' => 'update', 'object_uuid' => 'u-1'], $seen);
	}//end testTheRouteAddressDoesNotNarrowTheHistory()

	/**
	 * The scoped list's reader path checks the object without its `read` audit entry; the history tab keeps its own check.
	 *
	 * @return void
	 */
	public function testReaderEntriesChecksAccessWithoutLoggingARead(): void {
		$object = new ObjectEntity();
		$object->setUuid('u-1');
		$object->setRegister('5');
		$object->setSchema('7');

		$schema = new Schema();
		$schema->setId(7);
		$access = $this->createMock(ObjectReadAccessInterface::class);
		$access->expects($this->once())->method('readableUnlogged')->with('5', '7', 'u-1')->willReturn($object);
		$access->expects($this->never())->method('readable');
		$access->expects($this->never())->method('readableOrAmbiguous');
		$access->method('schemaOf')->willReturn($schema);

		$register = new Register();
		$register->setId(5);
		$registers = $this->createMock(RegisterMapper::class);
		$registers->method('find')->willReturn($register);

		$redactor = $this->createMock(HistoryEntryRedactor::class);
		$redactor->method('redact')->willReturn([['id' => 1]]);

		$history = new ObjectHistoryForReaders(
			$access,
			new ObjectHistoryServices($this->createMock(AuditTrailMapper::class), $redactor, new ObjectHistoryPurpose($registers, $this->createMock(PurposeGuard::class))),
			$this->createMock(ReadEventVisibility::class)
		);

		$this->assertSame([['id' => 1]], $history->readerEntries(located: $object, rows: [new AuditTrail()]));
	}//end testReaderEntriesChecksAccessWithoutLoggingARead()

	/**
	 * The reader path over one readable object.
	 *
	 * @param AuditTrailMapper $audit The audit trail.
	 *
	 * @return ObjectHistoryForReaders
	 */
	private function history(AuditTrailMapper $audit): ObjectHistoryForReaders {
		$object = new ObjectEntity();
		$object->setUuid('u-1');
		$object->setRegister('5');
		$object->setSchema('7');

		$schema = new Schema();
		$schema->setId(7);
		$access = $this->createMock(ObjectReadAccessInterface::class);
		$access->method('readableOrAmbiguous')->willReturn($object);
		$access->method('readableUnlogged')->willReturn($object);
		$access->method('schemaOf')->willReturn($schema);

		$register = new Register();
		$register->setId(5);
		$registers = $this->createMock(RegisterMapper::class);
		$registers->method('find')->willReturn($register);

		$redactor = $this->createMock(HistoryEntryRedactor::class);
		$redactor->method('redact')->willReturn([]);

		return new ObjectHistoryForReaders(
			$access,
			new ObjectHistoryServices(
				$audit,
				$redactor,
				new ObjectHistoryPurpose($registers, $this->createMock(PurposeGuard::class))
			),
			$this->createMock(ReadEventVisibility::class)
		);
	}//end history()
}//end class
