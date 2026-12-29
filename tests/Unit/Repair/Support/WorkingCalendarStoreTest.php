<?php

/**
 * WorkingCalendarStore finds the stored working calendars without a time zone
 * and writes a zone onto one in place, outside RBAC and multitenancy.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Repair\Support;

use OCA\OpenRegister\Contract\RegisterSchemaSlugs;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Repair\Support\WorkingCalendarStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(WorkingCalendarStore::class)]
#[UsesClass(RegisterSchemaSlugs::class)]
#[UsesClass(ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget::class)]
#[UsesClass(ObjectSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SaveActor::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SavePolicy::class)]
class WorkingCalendarStoreTest extends TestCase {

	private ObjectOperationsInterface&MockObject $objects;

	protected function setUp(): void {
		$this->objects = $this->createMock(ObjectOperationsInterface::class);
	}//end setUp()

	private function calendar(string $uuid, array $data): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid($uuid);
		$entity->setObject($data);

		return $entity;
	}//end calendar()

	public function testWithoutZoneKeepsOnlyCalendarsWithAMissingOrBlankZone(): void {
		$this->objects->expects($this->once())->method('searchObjectsBySlug')
			->with(new RegisterSchemaSlugs(register: 'flow-timers', schema: 'working-calendar'), [], false, false)
			->willReturn([
				$this->calendar('c-1', ['slug' => 'missing']),
				$this->calendar('c-2', ['slug' => 'set', 'timezone' => 'Europe/Amsterdam']),
				$this->calendar('c-3', ['slug' => 'blank', 'timezone' => '  ']),
				'not an entity',
				$this->calendar('c-4', ['slug' => 'null', 'timezone' => null]),
			]);

		$uuids = array_map(static fn (ObjectEntity $c): string => (string) $c->getUuid(), (new WorkingCalendarStore($this->objects))->withoutZone());

		$this->assertSame(['c-1', 'c-3', 'c-4'], $uuids);
	}//end testWithoutZoneKeepsOnlyCalendarsWithAMissingOrBlankZone()

	public function testWithoutZoneIsEmptyWhenTheSearchReturnsACount(): void {
		$this->objects->method('searchObjectsBySlug')->willReturn(0);

		$this->assertSame([], (new WorkingCalendarStore($this->objects))->withoutZone());
	}//end testWithoutZoneIsEmptyWhenTheSearchReturnsACount()

	public function testWithoutZoneLetsAMissingRegisterFailureThrough(): void {
		$this->objects->method('searchObjectsBySlug')->willThrowException(new RuntimeException('no register'));

		$this->expectException(RuntimeException::class);
		(new WorkingCalendarStore($this->objects))->withoutZone();
	}//end testWithoutZoneLetsAMissingRegisterFailureThrough()

	public function testWriteZoneSavesTheCalendarInPlaceWithTheZoneOutsideRbac(): void {
		$saved = [];
		$this->objects->expects($this->once())->method('saveObject')->willReturnCallback(
			function (array|ObjectEntity $object, ObjectSaveOptions $options, bool $_rbac, bool $_multitenancy) use (&$saved): ObjectEntity {
				$saved = [$object, $options, $_rbac, $_multitenancy];
				return new ObjectEntity();
			}
		);

		(new WorkingCalendarStore($this->objects))->writeZone($this->calendar('c-9', ['slug' => 'gemeente']), 'Europe/Amsterdam');

		$this->assertSame('gemeente', $saved[0]['slug']);
		$this->assertSame('Europe/Amsterdam', $saved[0]['timezone']);
		$this->assertSame('c-9', $saved[1]->uuid);
		$this->assertSame('flow-timers', $saved[1]->target->register);
		$this->assertSame('working-calendar', $saved[1]->target->schema);
		$this->assertFalse($saved[2]);
		$this->assertFalse($saved[3]);
	}//end testWriteZoneSavesTheCalendarInPlaceWithTheZoneOutsideRbac()
}//end class
