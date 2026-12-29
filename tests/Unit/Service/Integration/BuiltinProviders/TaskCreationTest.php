<?php

/**
 * Unit test for TaskCreation: schema resolved in the register, LINK label
 * fallback, task field defaults and the null-answer refusal.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Integration\BuiltinProviders
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Integration\BuiltinProviders;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers take positional args by convention.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\LinkedTaskDraft;
use OCA\OpenRegister\Kernel\Contracts\ObjectCalendarTasksInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Service\Integration\BuiltinProviders\TaskCreation;
use OCA\OpenRegister\Service\Integration\BuiltinProviders\TasksProviderServices;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Pins what TaskCreation::create() hands to the task service.
 */
class TaskCreationTest extends TestCase {

	/**
	 * The ref and draft the task service was called with.
	 *
	 * @var array<string, mixed>
	 */
	private array $seen = [];

	/**
	 * A TaskCreation over mocked services.
	 *
	 * @param array<string,mixed>|null $answer     What createObjectTask answers.
	 * @param ObjectEntity|null        $objectFound What the object lookup answers.
	 *
	 * @return TaskCreation
	 */
	private function creation(?array $answer, ?ObjectEntity $objectFound): TaskCreation {
		$register = new Register();
		$register->setId(11);
		$schema = new Schema();
		$schema->setId(22);

		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->method('find')->willReturn($register);
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturn($schema);
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('find')->willReturn($objectFound);

		$tasks = $this->createMock(ObjectCalendarTasksInterface::class);
		$tasks->method('createObjectTask')->willReturnCallback(
			function (ObjectRef $ref, LinkedTaskDraft $draft) use ($answer): ?array {
				$this->seen = ['ref' => $ref, 'draft' => $draft];
				return $answer;
			}
		);

		return new TaskCreation(new TasksProviderServices($tasks, $registers, $schemas, $objects));
	}

	/**
	 * An object entity with a name.
	 *
	 * @param string|null $name The name.
	 *
	 * @return ObjectEntity
	 */
	private function object(?string $name): ObjectEntity {
		$object = new ObjectEntity();
		$object->setName($name);

		return $object;
	}

	public function testTheTaskIsCreatedWithTheResolvedRegisterAndSchemaIds(): void {
		$result = $this->creation(answer: ['id' => 't'], objectFound: $this->object('Zaak 1'))
			->create(new ObjectRef(register: 'reg', schema: '5', id: 'uuid-1'), ['summary' => 'Call']);

		$this->assertSame(['id' => 't'], $result);
		$this->assertSame(11, $this->seen['ref']->register);
		$this->assertSame(22, $this->seen['ref']->schema);
		$this->assertSame('uuid-1', $this->seen['ref']->id);
	}

	public function testTheLinkLabelIsTheObjectName(): void {
		$this->creation(answer: [], objectFound: $this->object('Zaak 1'))
			->create(new ObjectRef(register: 'reg', schema: '5', id: 'uuid-1'), []);

		$this->assertSame('Zaak 1', $this->seen['draft']->objectTitle);
	}

	public function testTheLinkLabelFallsBackToTheObjectIdWhenTheObjectIsNotFound(): void {
		$this->creation(answer: [], objectFound: null)
			->create(new ObjectRef(register: 'reg', schema: '5', id: 'uuid-1'), []);

		$this->assertSame('uuid-1', $this->seen['draft']->objectTitle);
	}

	public function testTheLinkLabelFallsBackToTheObjectIdWhenTheObjectHasNoName(): void {
		$this->creation(answer: [], objectFound: $this->object(null))
			->create(new ObjectRef(register: 'reg', schema: '5', id: 'uuid-1'), []);

		$this->assertSame('uuid-1', $this->seen['draft']->objectTitle);
	}

	public function testTheTaskFieldsTakeTheirDefaultsAndLeaveDueOut(): void {
		$this->creation(answer: [], objectFound: null)
			->create(new ObjectRef(register: 'reg', schema: '5', id: 'uuid-1'), []);

		$this->assertSame(
			['summary' => '', 'description' => '', 'priority' => 0, 'status' => 'NEEDS-ACTION'],
			$this->seen['draft']->data
		);
	}

	public function testGivenFieldsAreKeptAndDueIsIncludedWhenSet(): void {
		$this->creation(answer: [], objectFound: null)->create(
			new ObjectRef(register: 'reg', schema: '5', id: 'uuid-1'),
			['summary' => 'Call', 'description' => 'Ring them', 'priority' => '3', 'status' => 'COMPLETED', 'due' => '2026-12-31']
		);

		$this->assertSame(
			['summary' => 'Call', 'description' => 'Ring them', 'priority' => 3, 'status' => 'COMPLETED', 'due' => '2026-12-31'],
			$this->seen['draft']->data
		);
	}

	public function testANullFromTheTaskServiceThrows(): void {
		$this->expectException(RuntimeException::class);
		$this->creation(answer: null, objectFound: null)
			->create(new ObjectRef(register: 'reg', schema: '5', id: 'uuid-1'), []);
	}
}//end class
