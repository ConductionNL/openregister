<?php

/**
 * NotesProvider writes and TasksProvider reads go to their services with the object's id.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Integration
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

namespace OCA\OpenRegister\Tests\Unit\Service\Integration;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers take positional args by convention.

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Exception\NoVtodoCalendarException;
use OCA\OpenRegister\Kernel\Contracts\LinkedTaskDraft;
use OCA\OpenRegister\Kernel\Contracts\NoteServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteDraft;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteEdit;
use OCA\OpenRegister\Service\Integration\BuiltinProviders\NotesProvider;
use OCA\OpenRegister\Service\Integration\BuiltinProviders\TasksProvider;
use OCA\OpenRegister\Service\Integration\BuiltinProviders\TasksProviderServices;
use OCA\OpenRegister\Service\TaskService;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(NotesProvider::class)]
#[CoversClass(TasksProvider::class)]
#[CoversClass(\OCA\OpenRegister\Service\Integration\BuiltinProviders\LinkedTaskCreation::class)]
#[UsesClass(TasksProviderServices::class)]
#[UsesClass(NoteDraft::class)]
#[UsesClass(NoteEdit::class)]
#[UsesClass(ObjectRef::class)]
#[UsesClass(LinkedTaskDraft::class)]
#[UsesClass(NoVtodoCalendarException::class)]
#[UsesClass(Register::class)]
#[UsesClass(Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\RegisterSchema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\SchemaRefInRegister::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\WriteCause::class)]
#[UsesClass(\OCA\OpenRegister\Service\CauseFrame::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\ObjectFindOptions::class)]
class BuiltinProvidersNotesTasksCoverageTest extends TestCase {

	private function ref(): ObjectRef {
		return new ObjectRef(register: '3', schema: '9', id: 'uuid-1');
	}

	public function testANoteIsCreatedForTheObjectWithItsMessage(): void {
		$notes = $this->createMock(NoteServiceInterface::class);
		$notes->expects($this->once())->method('createNote')
			->with($this->callback(static fn (NoteDraft $draft): bool => $draft->objectUuid === 'uuid-1' && $draft->message === 'Hallo'))
			->willReturn(['id' => 5]);

		$this->assertSame(['id' => 5], (new NotesProvider($notes, $this->createMock(IL10N::class)))->create($this->ref(), ['message' => 'Hallo']));
	}

	public function testANoteIsCheckedAgainstTheObjectBeforeItIsEdited(): void {
		$calls = [];
		$notes = $this->createMock(NoteServiceInterface::class);
		$notes->method('requireNoteOf')->willReturnCallback(static function (string $objectUuid, int $noteId) use (&$calls): void {
			$calls[] = "require:$objectUuid:$noteId";
		});
		$notes->expects($this->once())->method('editNote')->willReturnCallback(static function (int $noteId, NoteEdit $edit) use (&$calls): array {
			$calls[] = "edit:$noteId:{$edit->message}";
			return ['id' => $noteId];
		});

		$result = (new NotesProvider($notes, $this->createMock(IL10N::class)))->update($this->ref(), '12', []);

		$this->assertSame(['id' => 12], $result);
		$this->assertSame(['require:uuid-1:12', 'edit:12:'], $calls);
	}

	public function testANoteIsCheckedAgainstTheObjectBeforeItIsDeleted(): void {
		$calls = [];
		$notes = $this->createMock(NoteServiceInterface::class);
		$notes->method('requireNoteOf')->willReturnCallback(static function (string $objectUuid, int $noteId) use (&$calls): void {
			$calls[] = "require:$objectUuid:$noteId";
		});
		$notes->expects($this->once())->method('deleteNote')->willReturnCallback(static function (int $noteId) use (&$calls): void {
			$calls[] = "delete:$noteId";
		});

		(new NotesProvider($notes, $this->createMock(IL10N::class)))->delete($this->ref(), '13');

		$this->assertSame(['require:uuid-1:13', 'delete:13'], $calls);
	}

	private function tasks(TaskService $taskService, ?RegisterMapperInterface $registers = null, ?SchemaMapperInterface $schemas = null): TasksProvider {
		return new TasksProvider(
			new TasksProviderServices(
				$taskService,
				($registers ?? $this->createMock(RegisterMapperInterface::class)),
				($schemas ?? $this->createMock(SchemaMapperInterface::class)),
				$this->createMock(ObjectOperationsInterface::class),
			),
			$this->createMock(IL10N::class),
		);
	}

	public function testTheObjectsTasksAreListed(): void {
		$taskService = $this->createMock(TaskService::class);
		$taskService->expects($this->once())->method('getTasksForObject')->with('uuid-1')->willReturn([['id' => 't1']]);

		$this->assertSame([['id' => 't1']], $this->tasks($taskService)->list($this->ref()));
	}

	public function testAUserWithoutATaskCalendarListsNoTasks(): void {
		$taskService = $this->createMock(TaskService::class);
		$taskService->method('getTasksForObject')->willThrowException(new NoVtodoCalendarException('anja'));

		$this->assertSame([], $this->tasks($taskService)->list($this->ref()));
	}

	public function testATaskTheServiceDoesNotCreateIsAnError(): void {
		$register = new Register();
		$register->setId(3);
		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->method('find')->willReturn($register);
		$schema = new Schema();
		$schema->setId(9);
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturn($schema);

		$taskService = $this->createMock(TaskService::class);
		$taskService->expects($this->once())->method('createObjectTask')
			->with(
				$this->callback(static fn (ObjectRef $ref): bool => $ref->id === 'uuid-1'),
				$this->callback(static fn (LinkedTaskDraft $draft): bool => $draft->objectTitle === 'uuid-1' && $draft->data['summary'] === 'Bellen')
			)
			->willReturn(null);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('TaskService::createObjectTask returned null');
		$this->tasks($taskService, $registers, $schemas)->create($this->ref(), ['summary' => 'Bellen']);
	}
}
