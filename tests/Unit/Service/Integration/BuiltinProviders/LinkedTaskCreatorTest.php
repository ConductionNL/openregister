<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A task linked to an object: the schema is resolved inside the object's
 * register, the task is titled after the object, and its data is read from the
 * payload with safe defaults.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Integration\BuiltinProviders;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\LinkedTaskDraft;
use OCA\OpenRegister\Kernel\Contracts\ObjectCalendarTasksInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Service\Integration\BuiltinProviders\LinkedTaskCreator;
use OCA\OpenRegister\Service\Integration\BuiltinProviders\TasksProviderServices;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(LinkedTaskCreator::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ObjectRef::class)]
#[UsesClass(\OCA\OpenRegister\Service\Integration\BuiltinProviders\TasksProviderServices::class)]
final class LinkedTaskCreatorTest extends TestCase {

	/** @var ObjectCalendarTasksInterface&MockObject */
	private ObjectCalendarTasksInterface $tasks;

	/** @var RegisterMapperInterface&MockObject */
	private RegisterMapperInterface $registers;

	/** @var SchemaMapperInterface&MockObject */
	private SchemaMapperInterface $schemas;

	/** @var ObjectOperationsInterface&MockObject */
	private ObjectOperationsInterface $objects;

	/** @var array<int, array{0: ObjectRef, 1: LinkedTaskDraft}> What createObjectTask received. */
	private array $created = [];

	/** @var Register The register the reference resolves to. */
	private Register $register;

	/** @var Schema The schema a numeric reference resolves to. */
	private Schema $schema;

	protected function setUp(): void {
		$this->tasks     = $this->createMock(ObjectCalendarTasksInterface::class);
		$this->registers = $this->createMock(RegisterMapperInterface::class);
		$this->schemas   = $this->createMock(SchemaMapperInterface::class);
		$this->objects   = $this->createMock(ObjectOperationsInterface::class);

		$this->register = new Register();
		$this->register->setId(4);
		$this->register->setSchemas([]);
		$this->schema = new Schema();
		$this->schema->setId(9);

		$this->registers->method('find')->willReturn($this->register);
		$this->schemas->method('find')->willReturn($this->schema);
	}

	/**
	 * Let createObjectTask answer `$task` and remember what it was asked.
	 *
	 * @param array<string, mixed>|null $task The answer.
	 *
	 * @return void
	 */
	private function taskAnswers(?array $task): void {
		$this->tasks->method('createObjectTask')->willReturnCallback(
			function (ObjectRef $ref, LinkedTaskDraft $draft) use ($task): ?array {
				$this->created[] = [$ref, $draft];
				return $task;
			}
		);
	}

	private function creator(): LinkedTaskCreator {
		return new LinkedTaskCreator(
			services: new TasksProviderServices(
				taskService: $this->tasks,
				registerMapper: $this->registers,
				schemaMapper: $this->schemas,
				objectService: $this->objects
			)
		);
	}

	public function testTheTaskIsLinkedByTheResolvedIdsAndTitledAfterTheObject(): void {
		$this->taskAnswers(['id' => 'task-1']);
		$object = new ObjectEntity();
		$object->setName('Permit 42');
		$this->objects->method('find')->willReturn($object);

		$task = $this->creator()->create(new ObjectRef(register: 'permits', schema: '9', id: 'obj-1'), ['summary' => 'Check']);

		$this->assertSame(['id' => 'task-1'], $task);
		[$ref, $draft] = $this->created[0];
		$this->assertSame(4, $ref->register);
		$this->assertSame(9, $ref->schema);
		$this->assertSame('obj-1', $ref->id);
		$this->assertSame('Permit 42', $draft->objectTitle);
	}

	public function testAnObjectThatIsNotFoundIsTitledByItsId(): void {
		$this->taskAnswers(['id' => 'task-1']);
		$this->objects->method('find')->willReturn(null);

		$this->creator()->create(new ObjectRef(register: 4, schema: 9, id: 'obj-1'), []);

		$this->assertSame('obj-1', $this->created[0][1]->objectTitle);
	}

	public function testThePayloadIsReadWithDefaults(): void {
		$this->taskAnswers([]);

		$this->creator()->create(new ObjectRef(register: 4, schema: 9, id: 'obj-1'), ['ignored' => 'x']);

		$this->assertSame(
			['summary' => '', 'description' => '', 'priority' => 0, 'status' => 'NEEDS-ACTION'],
			$this->created[0][1]->data
		);
	}

	public function testThePayloadIsCastAndADueDateIsKept(): void {
		$this->taskAnswers([]);

		$this->creator()->create(
			new ObjectRef(register: 4, schema: 9, id: 'obj-1'),
			['summary' => 'Check', 'description' => 'Read it', 'priority' => '5', 'status' => 'COMPLETED', 'due' => '2027-01-31', 'extra' => 1]
		);

		$this->assertSame(
			['summary' => 'Check', 'description' => 'Read it', 'priority' => 5, 'status' => 'COMPLETED', 'due' => '2027-01-31'],
			$this->created[0][1]->data
		);
	}

	public function testASchemaSlugIsLookedUpInsideTheRegisterFirst(): void {
		$this->taskAnswers([]);
		$this->register->setSchemas([9, 11]);
		$local = new Schema();
		$local->setId(11);
		$this->schemas->expects($this->once())->method('findBySlugInIds')->with('permit', [9, 11])->willReturn($local);

		$this->creator()->create(new ObjectRef(register: 4, schema: 'permit', id: 'obj-1'), []);

		$this->assertSame(11, $this->created[0][0]->schema);
	}

	public function testNoTaskIsAnError(): void {
		$this->taskAnswers(null);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('createObjectTask returned null');
		$this->creator()->create(new ObjectRef(register: 4, schema: 9, id: 'obj-1'), []);
	}
}
