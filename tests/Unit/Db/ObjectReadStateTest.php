<?php

/**
 * An object's read state declares its column types and serialises its fields,
 * dates as ISO 8601 and an unset sub-seen map as an empty array.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use DateTime;
use OCA\OpenRegister\Db\ObjectReadState;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[UsesClass(\OCA\OpenRegister\Db\TypedFieldsJson::class)]
#[CoversClass(\OCA\OpenRegister\Db\ObjectReadState::class)]
class ObjectReadStateTest extends TestCase {

	public function testTheColumnTypesAreDeclared(): void {
		$types = (new ObjectReadState())->getFieldTypes();

		$this->assertSame('string', $types['userId']);
		$this->assertSame('string', $types['objectUuid']);
		$this->assertSame('string', $types['register']);
		$this->assertSame('string', $types['schema']);
		$this->assertSame('datetime', $types['lastSeenAt']);
		$this->assertSame('json', $types['subSeen']);
		$this->assertSame('datetime', $types['created']);
	}//end testTheColumnTypesAreDeclared()

	public function testAFilledStateSerialisesEveryFieldWithDatesInIso8601(): void {
		$state = new ObjectReadState();
		$state->setUserId('alice');
		$state->setObjectUuid('7b0c2f1e-0000-4000-8000-000000000001');
		$state->setRegister('5');
		$state->setSchema('12');
		$state->setLastSeenAt(new DateTime('2026-12-30T08:15:00+00:00'));
		$state->setSubSeen(['notes' => '2026-12-29T10:00:00+00:00']);
		$state->setCreated(new DateTime('2026-12-01T09:00:00+00:00'));

		$json = $state->jsonSerialize();

		$this->assertSame('alice', $json['userId']);
		$this->assertSame('7b0c2f1e-0000-4000-8000-000000000001', $json['objectUuid']);
		$this->assertSame('5', $json['register']);
		$this->assertSame('12', $json['schema']);
		$this->assertSame('2026-12-30T08:15:00+00:00', $json['lastSeenAt']);
		$this->assertSame(['notes' => '2026-12-29T10:00:00+00:00'], $json['subSeen']);
		$this->assertSame('2026-12-01T09:00:00+00:00', $json['created']);
	}//end testAFilledStateSerialisesEveryFieldWithDatesInIso8601()

	public function testAnEmptyStateSerialisesNullsAndAnEmptySubSeenMap(): void {
		$json = (new ObjectReadState())->jsonSerialize();

		$this->assertSame([], $json['subSeen']);
		$this->assertNull($json['userId']);
		$this->assertNull($json['lastSeenAt']);
		$this->assertNull($json['created']);
		$this->assertSame(
			['id', 'userId', 'objectUuid', 'register', 'schema', 'lastSeenAt', 'subSeen', 'created'],
			array_keys($json)
		);
	}//end testAnEmptyStateSerialisesNullsAndAnEmptySubSeenMap()
}//end class
