<?php

/**
 * The linked task creator: the register and schema an object sits in, its title, and the task data built from a payload.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/integration-registry/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Integration\BuiltinProviders;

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
use PHPUnit\Framework\TestCase;
use RuntimeException;

class LinkedTaskCreatorTest extends TestCase {

	private ObjectCalendarTasksInterface $tasks;

	private ObjectOperationsInterface $objects;

	private LinkedTaskCreator $creator;

	protected function setUp(): void {
		$register = new Register();
		$register->setId(11);
		$schema = new Schema();
		$schema->setId(22);

		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->method('find')->willReturn($register);
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturn($schema);

		$this->tasks   = $this->createMock(ObjectCalendarTasksInterface::class);
		$this->objects = $this->createMock(ObjectOperationsInterface::class);
		$this->creator = new LinkedTaskCreator(new TasksProviderServices($this->tasks, $registers, $schemas, $this->objects));
	}

	private function ref(): ObjectRef {
		return new ObjectRef(register: 'reg', schema: 5, id: 'obj-1');
	}

	public function testTaskIsCreatedAgainstTheResolvedIdsWithTheObjectNameAndDefaultedData(): void {
		$object = new ObjectEntity();
		$object->setName('Vergunning 12');
		$this->objects->method('find')->willReturn($object);
		$this->tasks->expects($this->once())->method('createObjectTask')->with(
			$this->callback(
				static fn (ObjectRef $ref): bool => $ref->register === 11 && $ref->schema === 22 && $ref->id === 'obj-1'
			),
			$this->callback(
				static fn (LinkedTaskDraft $draft): bool => $draft->objectTitle === 'Vergunning 12'
					&& $draft->data === ['summary' => '', 'description' => '', 'priority' => 0, 'status' => 'NEEDS-ACTION']
			)
		)->willReturn(['uid' => 't-1']);

		$this->assertSame(['uid' => 't-1'], $this->creator->create($this->ref(), []));
	}

	public function testPayloadFieldsAreCastAndDueIsOnlyKeptWhenGiven(): void {
		$this->objects->method('find')->willReturn(null);
		$this->tasks->expects($this->once())->method('createObjectTask')->with(
			$this->anything(),
			$this->callback(
				static fn (LinkedTaskDraft $draft): bool => $draft->data === [
					'summary'     => 'Call back',
					'description' => '42',
					'priority'    => 3,
					'status'      => 'COMPLETED',
					'due'         => '2026-12-31T10:00:00Z',
				]
			)
		)->willReturn(['uid' => 't-2']);

		$this->creator->create(
			$this->ref(),
			['summary' => 'Call back', 'description' => 42, 'priority' => '3', 'status' => 'COMPLETED', 'due' => '2026-12-31T10:00:00Z']
		);
	}

	public function testTitleFallsBackToTheObjectIdWhenTheObjectIsGone(): void {
		$this->objects->method('find')->willReturn(null);
		$this->tasks->expects($this->once())->method('createObjectTask')->with(
			$this->anything(),
			$this->callback(static fn (LinkedTaskDraft $draft): bool => $draft->objectTitle === 'obj-1')
		)->willReturn(['uid' => 't-3']);

		$this->creator->create($this->ref(), ['summary' => 'x']);
	}

	public function testANullTaskFromTheServiceIsAnError(): void {
		$this->objects->method('find')->willReturn(null);
		$this->tasks->method('createObjectTask')->willReturn(null);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('createObjectTask returned null');

		$this->creator->create($this->ref(), []);
	}
}
