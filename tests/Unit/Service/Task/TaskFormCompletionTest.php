<?php

/**
 * Completing with a payload: the allowlist, the write, the order, the refusals.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/flow-task-forms/spec.md#requirement-a-completion-payload-is-validated-by-the-lifecycle-input-allowlist-and-by-nothing-else
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Task;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Flow\FlowRunContext;
use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Exception\HookStoppedException;
use OCA\OpenRegister\Exception\InvalidTransitionInputException;
use OCA\OpenRegister\Exception\LifecycleSubjectNotFoundException;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Exception\TaskAccessDeniedException;
use OCA\OpenRegister\Exception\TaskFormRefusedException;
use OCA\OpenRegister\Exception\TaskSubjectWriteRefusedException;
use OCA\OpenRegister\Exception\ValidationException;
use OCA\OpenRegister\Service\Lifecycle\TransitionEngine;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\Task\FormCompletionRequest;
use OCA\OpenRegister\Service\Task\TaskAct;
use OCA\OpenRegister\Service\Task\TaskAnswer;
use OCA\OpenRegister\Service\Task\TaskFormCompletion;
use OCA\OpenRegister\Service\Task\TaskFormInlineSave;
use OCA\OpenRegister\Service\Task\TaskAnswerPayload;
use OCA\OpenRegister\Service\Task\TaskFormSubjectWriter;
use OCA\OpenRegister\Service\Task\TaskFormResolver;
use OCA\OpenRegister\Service\Task\TaskService;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * The completion path with a form payload.
 */
#[CoversClass(\OCA\OpenRegister\Service\Task\TaskFormCompletion::class)]
#[CoversClass(\OCA\OpenRegister\Exception\TaskFormRefusedException::class)]
#[CoversClass(\OCA\OpenRegister\Exception\TaskSubjectWriteRefusedException::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Task::class)]
#[UsesClass(\OCA\OpenRegister\Exception\InvalidTransitionInputException::class)]
#[UsesClass(\OCA\OpenRegister\Exception\NotAuthorizedException::class)]
#[UsesClass(\OCA\OpenRegister\Exception\ValidationException::class)]
#[UsesClass(\OCA\OpenRegister\Exception\HookStoppedException::class)]
#[UsesClass(\OCA\OpenRegister\Exception\TaskAccessDeniedException::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\WriteCause::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\FormCompletionRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskAct::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskAnswer::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskAnswerPayload::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskFormInlineSave::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskFormObjectSave::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskFormSubjectWriter::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskFormSubmission::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskSubjectTransition::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\SaveActor::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\SavePolicy::class)]
#[UsesClass(\OCA\OpenRegister\Service\CauseFrame::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunFrame::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SaveActor::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SavePolicy::class)]
#[UsesClass(\OCA\OpenRegister\Exception\LifecycleSubjectNotFoundException::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Task\TaskSubjectTransitionRun::class)]
class TaskFormCompletionTest extends TestCase {

	private TaskService&MockObject $tasks;

	private TaskFormResolver&MockObject $forms;

	private TransitionEngine&MockObject $engine;

	private ObjectService&MockObject $objects;

	private TaskFormCompletion $completion;

	/**
	 * The order in which collaborators were called, by name.
	 *
	 * @var array<int, string>
	 */
	private array $calls = [];

	protected function setUp(): void {
		$this->tasks = $this->createMock(TaskService::class);
		$this->forms = $this->createMock(TaskFormResolver::class);
		$this->engine = $this->createMock(TransitionEngine::class);
		$this->objects = $this->createMock(ObjectService::class);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$this->runContext = new FlowRunContext();
		$this->completion = new TaskFormCompletion(
			tasks: $this->tasks,
			forms: $this->forms,
			writer: new TaskFormSubjectWriter(
				engine: $this->engine,
				inline: new TaskFormInlineSave(objects: $this->objects, userSession: $session, runContext: $this->runContext)
			)
		);
	}//end setUp()

	/**
	 * An open task anchored to subject `obj-1`.
	 */
	/**
	 * The ambient run scope the object-lock guard reads.
	 *
	 * @var FlowRunContext
	 */
	private FlowRunContext $runContext;

	private function task(): Task {
		$task = new Task();
		$task->setId(7);
		$task->setUuid('t-7');
		$task->setState(Task::STATE_ACTIVE);
		$task->setAssignee('alice');
		$task->setObjectUuid('obj-1');

		return $task;
	}//end task()

	/**
	 * A resolved native form: `reason` required, `note` optional, with or without an action.
	 *
	 * @return array{form: array<string, mixed>, requireChecklist: bool}
	 */
	private function nativeForm(?string $action = null, bool $requireChecklist = false): array {
		return [
			'form' => [
				'kind' => 'fields',
				'state' => TaskFormResolver::STATE_READY,
				'error' => null,
				'schema' => ['id' => 5, 'uuid' => null, 'slug' => 'case', 'title' => 'Case'],
				'action' => $action,
				'fields' => [
					['field' => 'reason', 'required' => true, 'order' => 0, 'renderable' => true, 'reason' => null],
					['field' => 'note', 'required' => false, 'order' => 1, 'renderable' => true, 'reason' => null],
				],
			],
			'requireChecklist' => $requireChecklist,
		];
	}//end nativeForm()

	/**
	 * The task service authorizes and returns the open task, and records each call's order.
	 */
	private function openTask(Task $task): void {
		$this->tasks->method('authorizedOpenTask')->with(new TaskAct(verb: 'complete', actor: 'alice'), 't-7')->willReturnCallback(
			function () use ($task): Task {
				$this->calls[] = 'authorize';

				return $task;
			}
		);
		$this->tasks->method('completeWithAnswer')->willReturnCallback(
			function () use ($task): Task {
				$this->calls[] = 'complete';

				return $task;
			}
		);
	}//end openTask()

	/**
	 * A step with no form completes with an outcome alone, and no field validation is applied.
	 */
	public function testAFormlessTaskCompletesWithoutAnyFieldValidation(): void {
		$this->openTask($this->task());
		$this->forms->method('describe')->willReturn(['form' => null, 'requireChecklist' => false]);
		$this->engine->expects($this->never())->method('resolveTransitionInputs');
		$this->engine->expects($this->never())->method('transition');
		$this->objects->expects($this->never())->method('saveObject');
		$this->tasks->expects($this->once())->method('completeWithAnswer')->with('t-7', new TaskAnswer(outcome: 'approved', comment: 'fine'), 'alice');

		$this->completion->complete(request: new FormCompletionRequest(uuid: 't-7', answer: new TaskAnswer(outcome: 'approved', comment: 'fine'), data: []), actor: 'alice');
	}//end testAFormlessTaskCompletesWithoutAnyFieldValidation()

	/**
	 * A step declaring no fields accepts no field values: the allowlist runs with an
	 * empty declaration and refuses the key, the task is not completed, the attempt is audited.
	 */
	public function testAFormlessTaskRefusesAnyFieldValue(): void {
		$this->openTask($this->task());
		$this->forms->method('describe')->willReturn(['form' => null, 'requireChecklist' => false]);
		$this->engine->expects($this->once())->method('resolveTransitionInputs')
			->with([], ['reason' => 'x'], 'complete')
			->willThrowException(new InvalidTransitionInputException('Transition "complete" does not accept input field(s): "reason".', ['reason']));
		$this->tasks->expects($this->never())->method('completeWithAnswer');
		$this->tasks->expects($this->once())->method('recordRefusedCompletion')->with(
			$this->anything(),
			$this->callback(static fn (TaskAct $attempt): bool => str_contains((string)$attempt->reason, 'reason') && $attempt->actor === 'alice')
		);

		try {
			$this->completion->complete(request: new FormCompletionRequest(uuid: 't-7', answer: new TaskAnswer(outcome: 'approved', comment: null), data: ['reason' => 'x']), actor: 'alice');
			$this->fail('Expected a refusal.');
		} catch (TaskFormRefusedException $refused) {
			$this->assertSame(TaskFormRefusedException::KIND_UNDECLARED, $refused->getKind());
			$this->assertSame(['reason'], $refused->getFields());
		}
	}//end testAFormlessTaskRefusesAnyFieldValue()

	/**
	 * A missing required field is named, with the kind derived from the declaration.
	 */
	public function testAMissingRequiredFieldIsNamedAsMissing(): void {
		$this->openTask($this->task());
		$this->forms->method('describe')->willReturn($this->nativeForm());
		$this->engine->method('resolveTransitionInputs')
			->with([['field' => 'reason', 'required' => true], ['field' => 'note', 'required' => false]], ['note' => 'n'], 'complete')
			->willThrowException(new InvalidTransitionInputException('Transition "complete" is missing required input field(s): "reason".', ['reason']));
		$this->objects->expects($this->never())->method('saveObject');
		$this->tasks->expects($this->never())->method('completeWithAnswer');

		try {
			$this->completion->complete(request: new FormCompletionRequest(uuid: 't-7', answer: new TaskAnswer(outcome: 'approved', comment: null), data: ['note' => 'n']), actor: 'alice');
			$this->fail('Expected a refusal.');
		} catch (TaskFormRefusedException $refused) {
			$this->assertSame(TaskFormRefusedException::KIND_MISSING, $refused->getKind());
			$this->assertSame(['reason'], $refused->getFields());
		}
	}//end testAMissingRequiredFieldIsNamedAsMissing()

	/**
	 * An undeclared key against a declaring form is named as undeclared.
	 */
	public function testAnUndeclaredKeyIsNamedAsUndeclared(): void {
		$this->openTask($this->task());
		$this->forms->method('describe')->willReturn($this->nativeForm());
		$this->engine->method('resolveTransitionInputs')
			->willThrowException(new InvalidTransitionInputException('Transition "complete" does not accept input field(s): "extra".', ['extra']));
		// The subject object stays as it was: no transition, no save, and the task is not completed.
		$this->engine->expects($this->never())->method('transition');
		$this->objects->expects($this->never())->method('saveObject');
		$this->tasks->expects($this->never())->method('completeWithAnswer');

		try {
			$this->completion->complete(request: new FormCompletionRequest(uuid: 't-7', answer: new TaskAnswer(outcome: 'approved', comment: null), data: ['reason' => 'r', 'extra' => 1]), actor: 'alice');
			$this->fail('Expected a refusal.');
		} catch (TaskFormRefusedException $refused) {
			$this->assertSame(TaskFormRefusedException::KIND_UNDECLARED, $refused->getKind());
			$this->assertSame(['extra'], $refused->getFields());
		}
	}//end testAnUndeclaredKeyIsNamedAsUndeclared()

	/**
	 * The inline path: accepted values merge into the subject through the ordinary
	 * object write, as the acting user, BEFORE the task completes.
	 */
	public function testAnInlineFormWritesTheSubjectBeforeCompleting(): void {
		$this->openTask($this->task());
		$this->forms->method('describe')->willReturn($this->nativeForm());
		$this->engine->method('resolveTransitionInputs')->willReturn(['reason' => 'late']);
		$subject = new ObjectEntity();
		$subject->setUuid('obj-1');
		$subject->setRegister('1');
		$subject->setSchema('5');
		$subject->setObject(['name' => 'Case 7', 'reason' => null]);
		$this->objects->method('find')->with('obj-1')->willReturn($subject);
		$this->objects->expects($this->once())->method('saveObject')->willReturnCallback(
			function (array|ObjectEntity $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true) use ($subject): ObjectEntity {
				$register = $options->target->register;
				$schema = $options->target->schema;
				$uuid = $options->uuid;
				$currentUser = $options->actor->currentUser;
				$this->calls[] = 'save';
				// getObject() carries the entity's own id alongside the record,
				// so assert the record's content rather than the exact array.
				$this->assertSame('Case 7', $object['name']);
				$this->assertSame('late', $object['reason']);
				$this->assertSame('1', $register);
				$this->assertSame('5', $schema);
				$this->assertSame('obj-1', $uuid);
				$this->assertSame('alice', $currentUser?->getUID());

				return $subject;
			}
		);
		$this->engine->expects($this->never())->method('transition');

		$this->completion->complete(request: new FormCompletionRequest(uuid: 't-7', answer: new TaskAnswer(outcome: 'approved', comment: null), data: ['reason' => 'late']), actor: 'alice');

		$this->assertSame(['authorize', 'save', 'complete'], $this->calls);
	}//end testAnInlineFormWritesTheSubjectBeforeCompleting()

	/**
	 * An answer field is kept on the task as its responses and never reaches the subject,
	 * so a performer without a write right on the subject can still give it.
	 *
	 * @return void
	 */
	public function testAnAnswerFieldIsKeptOnTheTaskNotTheSubject(): void {
		$this->tasks->method('authorizedOpenTask')->willReturn($this->task());
		$form = $this->nativeForm();
		$form['form']['fields'][] = [
			'field' => 'returnToStep', 'required' => false, 'order' => 2, 'renderable' => true, 'reason' => null, 'answer' => true,
		];
		$this->forms->method('describe')->willReturn($form);
		$this->engine->method('resolveTransitionInputs')->willReturn(['returnToStep' => 1]);
		$this->objects->expects($this->never())->method('find');
		$this->objects->expects($this->never())->method('saveObject');
		$expected = new TaskAnswer(outcome: 'returned', comment: 'redo', payload: new TaskAnswerPayload(responses: ['returnToStep' => 1]));
		$this->tasks->expects($this->once())->method('completeWithAnswer')->with('t-7', $expected, 'alice')->willReturn($this->task());

		$this->completion->complete(
			request: new FormCompletionRequest(uuid: 't-7', answer: new TaskAnswer(outcome: 'returned', comment: 'redo'), data: ['returnToStep' => 1]),
			actor: 'alice'
		);
	}//end testAnAnswerFieldIsKeptOnTheTaskNotTheSubject()

	/**
	 * Nothing accepted, nothing written: an all-optional form left empty skips the write.
	 */
	public function testAnEmptyAcceptedPayloadWritesNothing(): void {
		$this->openTask($this->task());
		$this->forms->method('describe')->willReturn($this->nativeForm());
		$this->engine->method('resolveTransitionInputs')->willReturn([]);
		$this->objects->expects($this->never())->method('find');
		$this->objects->expects($this->never())->method('saveObject');

		$this->completion->complete(request: new FormCompletionRequest(uuid: 't-7', answer: new TaskAnswer(outcome: 'approved', comment: null), data: []), actor: 'alice');

		$this->assertSame(['authorize', 'complete'], $this->calls);
	}//end testAnEmptyAcceptedPayloadWritesNothing()

	/**
	 * The action path: ONE engine call carries allowlist, merge and lifecycle flip, then the task completes.
	 */
	public function testAnActionFormTransitionsTheSubjectBeforeCompleting(): void {
		$this->openTask($this->task());
		$this->forms->method('describe')->willReturn($this->nativeForm(action: 'reject'));
		$this->engine->expects($this->once())->method('transition')->with('obj-1', 'reject', ['reason' => 'late'])->willReturnCallback(
			function (): ObjectEntity {
				$this->calls[] = 'transition';

				return new ObjectEntity();
			}
		);
		$this->engine->expects($this->never())->method('resolveTransitionInputs');
		$this->objects->expects($this->never())->method('saveObject');

		$this->completion->complete(request: new FormCompletionRequest(uuid: 't-7', answer: new TaskAnswer(outcome: 'rejected', comment: 'late'), data: ['reason' => 'late']), actor: 'alice');

		$this->assertSame(['authorize', 'transition', 'complete'], $this->calls);
	}//end testAnActionFormTransitionsTheSubjectBeforeCompleting()

	/**
	 * A value the schema refuses is refused by the save path: 422, task not completed, attempt audited.
	 */
	public function testASchemaRefusalLeavesTheTaskOpen(): void {
		$this->openTask($this->task());
		$this->forms->method('describe')->willReturn($this->nativeForm(action: 'reject'));
		$this->engine->method('transition')->willThrowException(new HookStoppedException('reason must be one of: late, incomplete'));
		$this->tasks->expects($this->never())->method('completeWithAnswer');
		$this->tasks->expects($this->once())->method('recordRefusedCompletion');

		$this->expectException(TaskSubjectWriteRefusedException::class);
		$this->expectExceptionMessage('reason must be one of');
		$this->completion->complete(request: new FormCompletionRequest(uuid: 't-7', answer: new TaskAnswer(outcome: 'rejected', comment: 'x'), data: ['reason' => 'other']), actor: 'alice');
	}//end testASchemaRefusalLeavesTheTaskOpen()

	/**
	 * The inline path's save can be refused by the schema too, the same way.
	 */
	public function testAnInlineSaveRefusalLeavesTheTaskOpen(): void {
		$this->openTask($this->task());
		$this->forms->method('describe')->willReturn($this->nativeForm());
		$this->engine->method('resolveTransitionInputs')->willReturn(['reason' => 7]);
		$subject = new ObjectEntity();
		$subject->setUuid('obj-1');
		$this->objects->method('find')->willReturn($subject);
		$this->objects->method('saveObject')->willThrowException(new ValidationException('reason must be a string'));
		$this->tasks->expects($this->never())->method('completeWithAnswer');

		$this->expectException(TaskSubjectWriteRefusedException::class);
		$this->completion->complete(request: new FormCompletionRequest(uuid: 't-7', answer: new TaskAnswer(outcome: 'approved', comment: null), data: ['reason' => 7]), actor: 'alice');
	}//end testAnInlineSaveRefusalLeavesTheTaskOpen()

	/**
	 * The action's own refusal from the current state is the subject's refusal, not a malformed payload.
	 */
	public function testATransitionRefusedFromTheCurrentStateIs422NotMalformed(): void {
		$this->openTask($this->task());
		$this->forms->method('describe')->willReturn($this->nativeForm(action: 'reject'));
		$this->engine->method('transition')->willThrowException(new \RuntimeException('Transition "reject" is not allowed from current state "closed".'));

		$this->expectException(TaskSubjectWriteRefusedException::class);
		$this->completion->complete(request: new FormCompletionRequest(uuid: 't-7', answer: new TaskAnswer(outcome: 'rejected', comment: 'x'), data: ['reason' => 'late']), actor: 'alice');
	}//end testATransitionRefusedFromTheCurrentStateIs422NotMalformed()

	/**
	 * Being the assignee grants no write on the subject: the object write's denial stands, unaudited as a refusal.
	 */
	public function testTheObjectWritesAuthorizationMayRefuse(): void {
		$this->openTask($this->task());
		$this->forms->method('describe')->willReturn($this->nativeForm(action: 'reject'));
		$this->engine->method('transition')->willThrowException(new NotAuthorizedException('You do not have permission to transition object "obj-1".'));
		$this->tasks->expects($this->never())->method('completeWithAnswer');
		$this->tasks->expects($this->never())->method('recordRefusedCompletion');

		$this->expectException(TaskAccessDeniedException::class);
		$this->expectExceptionMessage('obj-1');
		$this->completion->complete(request: new FormCompletionRequest(uuid: 't-7', answer: new TaskAnswer(outcome: 'rejected', comment: 'x'), data: ['reason' => 'late']), actor: 'alice');
	}//end testTheObjectWritesAuthorizationMayRefuse()

	/**
	 * The engine reports an unreadable subject as "not found" for the object
	 * endpoints; the task path keeps answering that read denial as an access denial.
	 */
	public function testAnUnreadableSubjectStaysAnAccessDenial(): void {
		$this->openTask($this->task());
		$this->forms->method('describe')->willReturn($this->nativeForm(action: 'reject'));
		$this->engine->method('transition')->willThrowException(
			new LifecycleSubjectNotFoundException(
				message: 'Object "obj-1" not found.',
				previous: new NotAuthorizedException('Insufficient permissions to read objects of this schema')
			)
		);
		$this->tasks->expects($this->never())->method('completeWithAnswer');

		$this->expectException(TaskAccessDeniedException::class);
		$this->expectExceptionMessage('Insufficient permissions to read');
		$this->completion->complete(request: new FormCompletionRequest(uuid: 't-7', answer: new TaskAnswer(outcome: 'rejected', comment: 'x'), data: ['reason' => 'late']), actor: 'alice');
	}//end testAnUnreadableSubjectStaysAnAccessDenial()

	/**
	 * A subject that is genuinely gone is the subject's refusal, as before.
	 */
	public function testAMissingSubjectIsAWriteRefusal(): void {
		$this->openTask($this->task());
		$this->forms->method('describe')->willReturn($this->nativeForm(action: 'reject'));
		$this->engine->method('transition')->willThrowException(
			new LifecycleSubjectNotFoundException(message: 'Object "obj-1" not found.')
		);

		$this->expectException(TaskSubjectWriteRefusedException::class);
		$this->completion->complete(request: new FormCompletionRequest(uuid: 't-7', answer: new TaskAnswer(outcome: 'rejected', comment: 'x'), data: ['reason' => 'late']), actor: 'alice');
	}//end testAMissingSubjectIsAWriteRefusal()

	/**
	 * The task verb's authorization is settled FIRST: a denial reaches no resolver and no write.
	 */
	public function testTheTaskVerbIsAuthorizedBeforeAnythingElse(): void {
		$this->tasks->method('authorizedOpenTask')->willThrowException(new TaskAccessDeniedException('not the assignee'));
		$this->forms->expects($this->never())->method('describe');
		$this->engine->expects($this->never())->method('transition');

		$this->expectException(TaskAccessDeniedException::class);
		$this->completion->complete(request: new FormCompletionRequest(uuid: 't-7', answer: new TaskAnswer(outcome: 'approved', comment: null), data: ['reason' => 'late']), actor: 'mallory');
	}//end testTheTaskVerbIsAuthorizedBeforeAnythingElse()

	/**
	 * An unresolvable form completes nothing: no empty form is completable.
	 */
	public function testAnUnresolvableFormRefusesTheCompletion(): void {
		$this->openTask($this->task());
		$this->forms->method('describe')->willReturn(
			[
				'form' => ['kind' => null, 'state' => TaskFormResolver::STATE_UNRESOLVABLE, 'error' => 'Version 7 of flow flow-1 cannot be resolved'],
				'requireChecklist' => false,
			]
		);
		$this->tasks->expects($this->never())->method('completeWithAnswer');

		try {
			$this->completion->complete(request: new FormCompletionRequest(uuid: 't-7', answer: new TaskAnswer(outcome: 'approved', comment: null), data: []), actor: 'alice');
			$this->fail('Expected a refusal.');
		} catch (TaskFormRefusedException $refused) {
			$this->assertSame(TaskFormRefusedException::KIND_UNRESOLVABLE, $refused->getKind());
			$this->assertStringContainsString('Version 7 of flow flow-1', $refused->getMessage());
		}
	}//end testAnUnresolvableFormRefusesTheCompletion()

	/**
	 * An unchecked mandatory checklist item refuses the completion naming the item,
	 * before any write; the checklist never enters the field payload.
	 */
	public function testAnUncheckedMandatoryItemRefusesNamingIt(): void {
		$task = $this->task();
		$task->setChecklist(
			[
				['id' => 'c1', 'label' => 'Identity verified', 'checked' => true],
				['id' => 'c2', 'label' => 'Documents scanned', 'checked' => false],
			]
		);
		$this->openTask($task);
		$this->forms->method('describe')->willReturn($this->nativeForm(action: 'reject', requireChecklist: true));
		$this->engine->expects($this->never())->method('transition');
		$this->tasks->expects($this->never())->method('completeWithAnswer');

		try {
			$this->completion->complete(request: new FormCompletionRequest(uuid: 't-7', answer: new TaskAnswer(outcome: 'rejected', comment: 'x'), data: ['reason' => 'late']), actor: 'alice');
			$this->fail('Expected a refusal.');
		} catch (TaskFormRefusedException $refused) {
			$this->assertSame(TaskFormRefusedException::KIND_CHECKLIST, $refused->getKind());
			$this->assertSame(['c2'], $refused->getFields());
		}
	}//end testAnUncheckedMandatoryItemRefusesNamingIt()

	/**
	 * With every item checked the precondition is satisfied and the write proceeds.
	 */
	public function testACompleteChecklistSatisfiesThePrecondition(): void {
		$task = $this->task();
		$task->setChecklist([['id' => 'c1', 'label' => 'Identity verified', 'checked' => true]]);
		$this->openTask($task);
		$this->forms->method('describe')->willReturn(['form' => null, 'requireChecklist' => true]);
		$this->tasks->expects($this->once())->method('completeWithAnswer');

		$this->completion->complete(request: new FormCompletionRequest(uuid: 't-7', answer: new TaskAnswer(outcome: 'approved', comment: null), data: []), actor: 'alice');
	}//end testACompleteChecklistSatisfiesThePrecondition()

	/**
	 * A field form on a task with no subject has nowhere to write: refused, named.
	 */
	public function testAFieldFormWithoutASubjectIsRefused(): void {
		$task = $this->task();
		$task->setObjectUuid(null);
		$this->openTask($task);
		$this->forms->method('describe')->willReturn($this->nativeForm());

		try {
			$this->completion->complete(request: new FormCompletionRequest(uuid: 't-7', answer: new TaskAnswer(outcome: 'approved', comment: null), data: ['reason' => 'r']), actor: 'alice');
			$this->fail('Expected a refusal.');
		} catch (TaskFormRefusedException $refused) {
			$this->assertSame(TaskFormRefusedException::KIND_NO_SUBJECT, $refused->getKind());
		}
	}//end testAFieldFormWithoutASubjectIsRefused()

	/**
	 * An external form writes no object field by this capability; the completion records the outcome.
	 */
	public function testAnExternalFormWritesNoObjectField(): void {
		$this->openTask($this->task());
		$this->forms->method('describe')->willReturn(
			['form' => ['kind' => 'external', 'state' => TaskFormResolver::STATE_READY, 'formId' => 9], 'requireChecklist' => false]
		);
		$this->engine->expects($this->never())->method('transition');
		$this->objects->expects($this->never())->method('saveObject');
		$this->tasks->expects($this->once())->method('completeWithAnswer')->with('t-7', new TaskAnswer(outcome: 'submitted', resultText: 'submission 41'), 'alice');

		$this->completion->complete(request: new FormCompletionRequest(uuid: 't-7', answer: new TaskAnswer(outcome: 'submitted', resultText: 'submission 41'), data: []), actor: 'alice');
	}//end testAnExternalFormWritesNoObjectField()
	/**
	 * 🔴 THE FORM WRITE IS THE RUN'S WRITE, EVEN THOUGH A PERSON MADE THE REQUEST.
	 *
	 * The object-lock guard reads the acting run from an ambient context, so a
	 * flow that locks its case at one step is not turned away by its own lock at
	 * the next. That context is set while the ENGINE walks the graph and not
	 * while a person answers over HTTP — so a run that locked its case and then
	 * asked a form on it could never be answered: the completion came back 500
	 * with "Object is locked by flow run …", naming the very run trying to
	 * write. Measured live by the flow-subjects Newman collection.
	 *
	 * @return void
	 */
	public function testTheFormWriteActsAsTheRunThatRaisedTheTask(): void {
		$task = $this->task();
		$task->setRunUuid('run-9');
		$this->openTask($task);
		$this->forms->method('describe')->willReturn($this->nativeForm());
		$this->engine->method('resolveTransitionInputs')->willReturn(['reason' => 'late']);

		$subject = new ObjectEntity();
		$subject->setUuid('obj-1');
		$subject->setRegister('1');
		$subject->setSchema('5');
		$subject->setObject(['name' => 'Case 7', 'reason' => null]);
		$this->objects->method('find')->with('obj-1')->willReturn($subject);

		$seen = null;
		$this->objects->method('saveObject')->willReturnCallback(
            function (array|ObjectEntity $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true) use ($subject, &$seen): ObjectEntity {
				$seen = $this->runContext->currentRunUuid();

				return $subject;
			}
		);

		$this->completion->complete(request: new FormCompletionRequest(uuid: 't-7', answer: new TaskAnswer(outcome: 'approved', comment: null), data: ['reason' => 'late']), actor: 'alice');

		$this->assertSame('run-9', $seen, 'the write must act as the run that raised the task');
		$this->assertNull(
			$this->runContext->currentRunUuid(),
			'and the scope must be left again, so the rest of the request is not a run'
		);
	}//end testTheFormWriteActsAsTheRunThatRaisedTheTask()
}//end class
