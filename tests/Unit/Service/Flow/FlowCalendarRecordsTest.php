<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use ArrayObject;
use JsonSerializable;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Flow\FlowCalendarRecords;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The records a calendar trigger places on enabling: one register and schema,
 * read without RBAC or multitenancy, keyed by uuid, records without a uuid left out.
 *
 * @spec openspec/changes/archive/2026-12-05-flow-calendar-and-webhook-triggers/tasks.md#1-calendar-trigger
 */
#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowCalendarRecords::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
class FlowCalendarRecordsTest extends TestCase {

	/**
	 * The arguments findAll() was called with.
	 *
	 * @var ArrayObject<int, array<string, mixed>>
	 */
	private ArrayObject $calls;

	/**
	 * Reset the recorded calls.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->calls = new ArrayObject();
	}//end setUp()

	/**
	 * The records over an object service that answers the given objects.
	 *
	 * @param array<int, mixed> $objects What findAll() answers.
	 *
	 * @return FlowCalendarRecords
	 */
	private function recordsOver(array $objects): FlowCalendarRecords {
		$calls   = $this->calls;
		$service = $this->createMock(type: ObjectOperationsInterface::class);
		$service->method('findAll')->willReturnCallback(
			static function (array $config=[], bool $_rbac=true, bool $_multitenancy=true) use ($calls, $objects): array {
				$calls->append(['config' => $config, 'rbac' => $_rbac, 'multitenancy' => $_multitenancy]);

				return $objects;
			}
		);

		$container = $this->createMock(type: ContainerInterface::class);
		$container->method('get')->with(ObjectOperationsInterface::class)->willReturn($service);

		return new FlowCalendarRecords(container: $container);
	}//end recordsOver()

	/**
	 * The read is filtered on the register and schema, capped at the limit, and skips RBAC and multitenancy.
	 *
	 * @return void
	 */
	public function testItReadsOneRegisterAndSchemaWithoutRbacOrMultitenancy(): void {
		$this->recordsOver(objects: [])->recordsOf(register: 'zaken', schema: '7');

		$this->assertCount(expectedCount: 1, haystack: $this->calls);
		$this->assertSame(
			expected: [
				'config'       => ['filters' => ['register' => 'zaken', 'schema' => '7'], 'limit' => FlowCalendarRecords::LIMIT],
				'rbac'         => false,
				'multitenancy' => false,
			],
			actual: $this->calls[0]
		);
		$this->assertSame(expected: 10000, actual: FlowCalendarRecords::LIMIT);
	}//end testItReadsOneRegisterAndSchemaWithoutRbacOrMultitenancy()

	/**
	 * An object entity answers its own uuid and its data, which the entity opens with its id.
	 *
	 * @return void
	 */
	public function testAnEntityIsKeyedByItsUuidWithItsData(): void {
		$entity = new ObjectEntity();
		$entity->setUuid('a1');
		$entity->setObject(['due' => '2027-01-05']);

		$this->assertSame(
			expected: ['a1' => ['id' => 'a1', 'due' => '2027-01-05']],
			actual: $this->recordsOver(objects: [$entity])->recordsOf(register: 'r', schema: 's')
		);
	}//end testAnEntityIsKeyedByItsUuidWithItsData()

	/**
	 * A rendered array takes its uuid from @self.id, then id, then uuid, and keeps the whole array as data.
	 *
	 * @return void
	 */
	public function testARenderedArrayTakesItsUuidFromSelfThenIdThenUuid(): void {
		$fromSelf = ['@self' => ['id' => 's1'], 'id' => 'ignored', 'title' => 'A'];
		$fromId   = ['id' => 'i1', 'uuid' => 'ignored', 'title' => 'B'];
		$fromUuid = ['uuid' => 'u1', 'title' => 'C'];

		$this->assertSame(
			expected: ['s1' => $fromSelf, 'i1' => $fromId, 'u1' => $fromUuid],
			actual: $this->recordsOver(objects: [$fromSelf, $fromId, $fromUuid])->recordsOf(register: 'r', schema: 's')
		);
	}//end testARenderedArrayTakesItsUuidFromSelfThenIdThenUuid()

	/**
	 * A JsonSerializable object is read through its serialised form.
	 *
	 * @return void
	 */
	public function testASerialisableObjectIsReadThroughItsSerialisedForm(): void {
		$serialisable = new class implements JsonSerializable {
			/**
			 * The rendered record.
			 *
			 * @return array<string, mixed>
			 */
			public function jsonSerialize(): array {
				return ['@self' => ['id' => 'j1'], 'title' => 'D'];
			}//end jsonSerialize()
		};

		$this->assertSame(
			expected: ['j1' => ['@self' => ['id' => 'j1'], 'title' => 'D']],
			actual: $this->recordsOver(objects: [$serialisable])->recordsOf(register: 'r', schema: 's')
		);
	}//end testASerialisableObjectIsReadThroughItsSerialisedForm()

	/**
	 * A record without a uuid, an entity without one and anything that is not a record are left out.
	 *
	 * @return void
	 */
	public function testRecordsWithoutAUuidAreLeftOut(): void {
		$noUuid = new ObjectEntity();
		$noUuid->setObject(['title' => 'nameless']);

		$this->assertSame(
			expected: ['k1' => ['id' => 'k1']],
			actual: $this->recordsOver(objects: [['title' => 'no id'], $noUuid, 'not a record', 42, ['id' => 'k1']])
				->recordsOf(register: 'r', schema: 's')
		);
	}//end testRecordsWithoutAUuidAreLeftOut()

	/**
	 * A later record with the same uuid replaces the earlier one.
	 *
	 * @return void
	 */
	public function testALaterRecordWithTheSameUuidWins(): void {
		$this->assertSame(
			expected: ['d1' => ['id' => 'd1', 'v' => 2]],
			actual: $this->recordsOver(objects: [['id' => 'd1', 'v' => 1], ['id' => 'd1', 'v' => 2]])
				->recordsOf(register: 'r', schema: 's')
		);
	}//end testALaterRecordWithTheSameUuidWins()
}//end class
