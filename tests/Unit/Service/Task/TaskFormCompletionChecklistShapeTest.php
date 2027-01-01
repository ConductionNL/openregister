<?php

/**
 * Completing a task whose checklist holds an entry that is no item: the entry
 * is ignored by the mandatory-checklist precondition rather than failing it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/flow-task-forms/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Task;

use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Service\Flow\FlowRunContext;
use OCA\OpenRegister\Service\Lifecycle\TransitionEngine;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\Task\FormCompletionRequest;
use OCA\OpenRegister\Service\Task\TaskAnswer;
use OCA\OpenRegister\Service\Task\TaskFormCompletion;
use OCA\OpenRegister\Service\Task\TaskFormInlineSave;
use OCA\OpenRegister\Service\Task\TaskFormResolver;
use OCA\OpenRegister\Service\Task\TaskFormSubjectWriter;
use OCA\OpenRegister\Service\Task\TaskService;
use OCP\IUserSession;
use OCA\OpenRegister\Service\Task\TaskAct;
use OCA\OpenRegister\Service\Task\TaskAnswerPayload;
use OCA\OpenRegister\Service\Task\TaskFormSubmission;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(TaskFormCompletion::class)]
#[UsesClass(TaskFormSubmission::class)]
#[UsesClass(TaskFormSubjectWriter::class)]
#[UsesClass(TaskFormInlineSave::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskFormObjectSave::class)]
#[UsesClass(TaskAnswerPayload::class)]
#[UsesClass(TaskAnswer::class)]
#[UsesClass(TaskAct::class)]
#[UsesClass(FormCompletionRequest::class)]
#[UsesClass(Task::class)]
#[UsesClass(FlowRunContext::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\BulkBatchDefaults::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\BulkSaveOptions::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\ObjectFindTarget::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\ObjectSaveOptions::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\ObjectSelection::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\SaveActor::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\SavePolicy::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\SearchOptions::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class TaskFormCompletionChecklistShapeTest extends TestCase {

	public function testAChecklistEntryThatIsNoItemIsIgnored(): void {
		$task = new Task();
		$task->setUuid('t-7');
		$task->setState(Task::STATE_ACTIVE);
		$task->setChecklist(['loose note', ['id' => 'c1', 'label' => 'Identity verified', 'checked' => true]]);

		$tasks = $this->createMock(TaskService::class);
		$tasks->method('authorizedOpenTask')->willReturn($task);
		$tasks->expects($this->never())->method('recordRefusedCompletion');
		$tasks->expects($this->once())->method('completeWithAnswer')->willReturn($task);
		$forms = $this->createMock(TaskFormResolver::class);
		$forms->method('describe')->willReturn(['form' => null, 'requireChecklist' => true]);

		$completion = new TaskFormCompletion(
			tasks: $tasks,
			forms: $forms,
			writer: new TaskFormSubjectWriter(
				engine: $this->createMock(TransitionEngine::class),
				inline: new TaskFormInlineSave(objects: $this->createMock(ObjectService::class), userSession: $this->createMock(IUserSession::class), runContext: new FlowRunContext())
			)
		);

		$this->assertSame(
			$task,
			$completion->complete(request: new FormCompletionRequest(uuid: 't-7', answer: new TaskAnswer(outcome: 'approved', comment: null), data: []), actor: 'alice')
		);
	}//end testAChecklistEntryThatIsNoItemIsIgnored()
}//end class
