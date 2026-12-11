<?php

/**
 * The task carriers FormCompletionRequest, SequenceClosure, SequenceProvenance, TaskFormSubmission and TaskSubjectTransition hold exactly what they were built with.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Task
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Task;

use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Db\TaskSequence;
use OCA\OpenRegister\Service\Task\FormCompletionRequest;
use OCA\OpenRegister\Service\Task\SequenceClosure;
use OCA\OpenRegister\Service\Task\SequenceProvenance;
use OCA\OpenRegister\Service\Task\TaskAnswer;
use OCA\OpenRegister\Service\Task\TaskFormSubmission;
use OCA\OpenRegister\Service\Task\TaskSubjectTransition;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The task carriers FormCompletionRequest, SequenceClosure, SequenceProvenance, TaskFormSubmission and TaskSubjectTransition hold exactly what they were built with.
 */
#[CoversClass(FormCompletionRequest::class)]
#[CoversClass(SequenceClosure::class)]
#[CoversClass(SequenceProvenance::class)]
#[CoversClass(TaskFormSubmission::class)]
#[CoversClass(TaskSubjectTransition::class)]
#[UsesClass(TaskAnswer::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskAnswerPayload::class)]
final class TaskCarrierValueObjectsTest extends TestCase {
	public function testFormCompletionRequestDefaultsToNoData(): void {
		$answer  = new TaskAnswer(outcome: 'approved');
		$request = new FormCompletionRequest(uuid: 't-1', answer: $answer);

		self::assertSame('t-1', $request->uuid);
		self::assertSame($answer, $request->answer);
		self::assertSame([], $request->data);
		self::assertSame(['a' => 1], (new FormCompletionRequest('t-1', $answer, ['a' => 1]))->data);
	}

	public function testSequenceClosureCarriesEveryPart(): void {
		$sequence = $this->createMock(TaskSequence::class);

		$closure = new SequenceClosure(sequence: $sequence, status: 'closed', outcome: 'rejected', reason: 'veto');

		self::assertSame($sequence, $closure->sequence);
		self::assertSame('closed', $closure->status);
		self::assertSame('rejected', $closure->outcome);
		self::assertSame('veto', $closure->reason);
	}

	public function testSequenceProvenanceDefaultsToNull(): void {
		$none = new SequenceProvenance();
		self::assertNull($none->runUuid);
		self::assertNull($none->nodeId);

		$full = new SequenceProvenance(runUuid: 'run-1', nodeId: 'node-2');
		self::assertSame('run-1', $full->runUuid);
		self::assertSame('node-2', $full->nodeId);
	}

	public function testTaskFormSubmissionCarriesTaskDataAndActor(): void {
		$task = $this->createMock(Task::class);

		$submission = new TaskFormSubmission(task: $task, data: ['x' => 'y'], actor: null);

		self::assertSame($task, $submission->task);
		self::assertSame(['x' => 'y'], $submission->data);
		self::assertNull($submission->actor);
	}

	public function testTaskSubjectTransitionCarriesObjectAndAction(): void {
		$transition = new TaskSubjectTransition(objectUuid: 'o-1', action: 'close');

		self::assertSame('o-1', $transition->objectUuid);
		self::assertSame('close', $transition->action);
	}
}
