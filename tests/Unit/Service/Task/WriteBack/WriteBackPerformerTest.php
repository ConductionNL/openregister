<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * WriteBackPerformer runs an admitted calendar verb through the task
 * lifecycle and turns a refusal from it into a visible, rethrown refusal.
 *
 * @spec openspec/specs/flow-task-projections/spec.md#requirement-ticking-off-the-vtodo-completes-the-engine-task-through-authorization
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Task\WriteBack;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Db\TaskAudit;
use OCA\OpenRegister\Db\TaskAuditMapperInterface;
use OCA\OpenRegister\Exception\TaskAccessDeniedException;
use OCA\OpenRegister\Exception\TaskConflictException;
use OCA\OpenRegister\Exception\TaskValidationException;
use OCA\OpenRegister\Kernel\Contracts\Notifications\NotificationRulesInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\TaskActorRef;
use OCA\OpenRegister\Notifications\Service\Notification\TransitionNotice;
use OCA\OpenRegister\Service\Task\TaskAnswer;
use OCA\OpenRegister\Service\Task\TaskProjectionService;
use OCA\OpenRegister\Service\Task\TaskServiceInterface;
use OCA\OpenRegister\Service\Task\WriteBack\WriteBackAttempt;
use OCA\OpenRegister\Service\Task\WriteBack\WriteBackPerformer;
use OCA\OpenRegister\Service\Task\WriteBack\WriteBackRefusal;
use OCA\OpenRegister\Service\Task\WriteBack\WriteBackRefusalAudit;
use OCA\OpenRegister\Service\Task\WriteBack\WriteBackRefusalNotice;
use OCP\AppFramework\Db\Entity;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Throwable;

#[CoversClass(WriteBackPerformer::class)]
#[UsesClass(WriteBackAttempt::class)]
#[UsesClass(WriteBackRefusal::class)]
#[UsesClass(WriteBackRefusalAudit::class)]
#[UsesClass(WriteBackRefusalNotice::class)]
#[UsesClass(TaskAnswer::class)]
#[UsesClass(TaskActorRef::class)]
#[UsesClass(\OCA\OpenRegister\Db\Task::class)]
#[UsesClass(\OCA\OpenRegister\Exception\TaskAccessDeniedException::class)]
#[UsesClass(\OCA\OpenRegister\Exception\TaskConflictException::class)]
#[UsesClass(\OCA\OpenRegister\Exception\TaskValidationException::class)]
final class WriteBackPerformerTest extends TestCase
{
    /** @var TaskServiceInterface&MockObject The lifecycle the performer calls. */
    private TaskServiceInterface&MockObject $tasks;

    /** @var list<TaskAudit> */
    private array $audits = [];

    /** @var list<TransitionNotice> */
    private array $notices = [];

    /** @var int How often the projection was reconciled. */
    private int $reconciled = 0;

    /** @var WriteBackPerformer The unit under test. */
    private WriteBackPerformer $performer;

    protected function setUp(): void
    {
        $this->tasks = $this->createMock(TaskServiceInterface::class);

        $mapper = $this->createMock(TaskAuditMapperInterface::class);
        $mapper->method('insert')->willReturnCallback(
            function (Entity $audit): Entity {
                $this->audits[] = $audit;
                return $audit;
            }
        );
        $notifier = $this->createMock(NotificationRulesInterface::class);
        $notifier->method('notifyTransition')->willReturnCallback(
            function (Task $task, TransitionNotice $notice): void {
                $this->notices[] = $notice;
            }
        );
        $projections = $this->createMock(TaskProjectionService::class);
        $projections->method('reconcileTask')->willReturnCallback(
            function (): bool {
                $this->reconciled++;
                return true;
            }
        );

        $refusal = new WriteBackRefusal(
            new WriteBackRefusalAudit($mapper, new NullLogger()),
            $projections,
            new WriteBackRefusalNotice($notifier, new NullLogger()),
            new NullLogger()
        );

        $this->performer = new WriteBackPerformer($this->tasks, $refusal);
    }

    private function writeBackAttempt(string $verb): WriteBackAttempt
    {
        $task = new Task();
        $task->setUuid('task-1');
        $task->setId(12);

        return new WriteBackAttempt('task-1', $task, $verb, 'anna');
    }

    public function testCompleteGoesThroughTheLifecycleWithADoneAnswer(): void
    {
        $after = new Task();
        $this->tasks->expects($this->never())->method('cancel');
        $this->tasks->expects($this->once())->method('completeWithAnswer')
            ->with(
                'task-1',
                $this->callback(static fn (TaskAnswer $answer): bool => $answer->outcome === 'done'),
                'anna'
            )
            ->willReturn($after);

        $this->assertSame($after, $this->performer->performOrRefuse($this->writeBackAttempt('complete')));
        $this->assertSame([0, [], []], [$this->reconciled, $this->audits, $this->notices]);
    }

    public function testCancelGoesThroughTheLifecycleWithTheActorAndAReason(): void
    {
        $after = new Task();
        $this->tasks->expects($this->never())->method('completeWithAnswer');
        $this->tasks->expects($this->once())->method('cancel')
            ->with(
                $this->callback(static fn (TaskActorRef $ref): bool => $ref->uuid === 'task-1' && $ref->actor === 'anna'),
                'Cancelled from the calendar.'
            )
            ->willReturn($after);

        $this->assertSame($after, $this->performer->performOrRefuse($this->writeBackAttempt('cancel')));
        $this->assertSame(0, $this->reconciled);
    }

    public function testADenialIsRestoredAndToldButNotAuditedTwiceAndIsRethrown(): void
    {
        $denied = new TaskAccessDeniedException('not assigned');
        $this->tasks->method('completeWithAnswer')->willThrowException($denied);

        $this->assertSame($denied, $this->caught($this->writeBackAttempt('complete')));
        $this->assertSame(1, $this->reconciled);
        $this->assertSame([], $this->audits);
        $this->assertCount(1, $this->notices);
        $this->assertSame(['writeBackActor' => 'anna', 'writeBackReason' => 'not assigned'], $this->notices[0]->extra);
    }

    public function testAConflictIsAuditedRestoredToldAndRethrown(): void
    {
        $conflict = new TaskConflictException('already done');
        $this->tasks->method('cancel')->willThrowException($conflict);

        $this->assertSame($conflict, $this->caught($this->writeBackAttempt('cancel')));
        $this->assertSame(1, $this->reconciled);
        $this->assertCount(1, $this->audits);
        $audit = $this->audits[0];
        $this->assertSame(
            [12, 'cancel', 'anna', 'Calendar write-back refused: already done', false],
            [$audit->getTaskId(), $audit->getAction(), $audit->getActor(), $audit->getReason(), $audit->getAuthorized()]
        );
        $this->assertCount(1, $this->notices);
    }

    public function testAValidationRefusalIsAuditedAndRethrown(): void
    {
        $invalid = new TaskValidationException('no answer');
        $this->tasks->method('completeWithAnswer')->willThrowException($invalid);

        $this->assertSame($invalid, $this->caught($this->writeBackAttempt('complete')));
        $this->assertCount(1, $this->audits);
        $this->assertSame('Calendar write-back refused: no answer', $this->audits[0]->getReason());
        $this->assertSame(1, $this->reconciled);
    }

    private function caught(WriteBackAttempt $attempt): ?Throwable
    {
        try {
            $this->performer->performOrRefuse($attempt);
        } catch (Throwable $thrown) {
            return $thrown;
        }

        return null;
    }
}
