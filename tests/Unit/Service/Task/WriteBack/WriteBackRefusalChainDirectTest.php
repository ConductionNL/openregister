<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct calls of public lib/Service methods no test called by name:
 * WriteBackRefusal::refuse (audited, projection reconciled, actor told),
 * WriteBackRefusalAudit::record (an unsaved task is not audited, a failing
 * insert is swallowed) and WriteBackRefusalNotice::tell (no actor, no
 * notice; a failing notifier is swallowed), MachineCredentialService
 * ::serviceAccounts (sorted uids), ViewerReachResolver::accessOf and
 * ::currentUid, CascadeDeleteOrigin::auditContext.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Task\WriteBack;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Db\TaskAudit;
use OCA\OpenRegister\Db\TaskAuditMapperInterface;
use OCA\OpenRegister\Notifications\Service\Notification\TaskNotificationRulesInterface;
use OCA\OpenRegister\Notifications\Service\Notification\TaskTransitionNotifierInterface;
use OCA\OpenRegister\Notifications\Service\Notification\TransitionNotice;
use OCA\OpenRegister\Service\Authorization\MachineCredentialService;
use OCA\OpenRegister\Service\Object\CascadeDeleteOrigin;
use OCA\OpenRegister\Service\Rbac\CallerContext;
use OCA\OpenRegister\Service\Rbac\ViewerReach;
use OCA\OpenRegister\Service\Rbac\ViewerReachResolver;
use OCA\OpenRegister\Service\Task\TaskProjectionService;
use OCA\OpenRegister\Service\Task\WriteBack\WriteBackAttempt;
use OCA\OpenRegister\Service\Task\WriteBack\WriteBackRefusal;
use OCA\OpenRegister\Service\Task\WriteBack\WriteBackRefusalAudit;
use OCA\OpenRegister\Service\Task\WriteBack\WriteBackRefusalNotice;
use OCP\AppFramework\Db\Entity;
use OCP\IConfig;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use OCP\Security\ISecureRandom;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

class WriteBackRefusalChainDirectTest extends TestCase
{
    /** @var list<TaskAudit> */
    private array $audits = [];

    /** @var list<TransitionNotice> */
    private array $notices = [];

    /** @var bool Whether the audit mapper and notifier throw. */
    private bool $failing = false;

    private function refusal(int $reconciles): WriteBackRefusal
    {
        $mapper = $this->createMock(TaskAuditMapperInterface::class);
        $mapper->method('insert')->willReturnCallback(
            function (Entity $audit): TaskAudit {
                if ($this->failing === true) {
                    throw new RuntimeException('db down');
                }
                $this->audits[] = $audit;
                return $audit;
            }
        );
        $notifier = $this->createMock(TaskTransitionNotifierInterface::class);
        $notifier->method('notifyTransition')->willReturnCallback(
            function (Task $task, TransitionNotice $notice): void {
                if ($this->failing === true) {
                    throw new RuntimeException('mail down');
                }
                $this->notices[] = $notice;
            }
        );
        $projections = $this->createMock(TaskProjectionService::class);
        $projections->expects($this->exactly($reconciles))->method('reconcileTask')->willReturn(true);

        return new WriteBackRefusal(
            new WriteBackRefusalAudit($mapper, new NullLogger()),
            $projections,
            new WriteBackRefusalNotice($notifier, new NullLogger()),
            new NullLogger()
        );
    }

    private function attempt(?int $taskId, ?string $actor): WriteBackAttempt
    {
        $task = new Task();
        $task->setUuid('task-1');
        if ($taskId !== null) {
            $task->setId($taskId);
        }
        return new WriteBackAttempt('task-1', $task, 'complete', $actor);
    }

    public function testRefuseAuditsReconcilesAndTellsTheActor(): void
    {
        $this->refusal(1)->refuse($this->attempt(12, 'anna'), 'not assigned');

        $this->assertCount(1, $this->audits);
        $audit = $this->audits[0];
        $this->assertSame(
            [12, 'complete', 'anna', 'Calendar write-back refused: not assigned', false],
            [$audit->getTaskId(), $audit->getAction(), $audit->getActor(), $audit->getReason(), $audit->getAuthorized()]
        );
        $this->assertCount(1, $this->notices);
        $this->assertSame(['writeBackActor' => 'anna', 'writeBackReason' => 'not assigned'], $this->notices[0]->extra);
        $this->assertSame(TaskNotificationRulesInterface::ACTION_WRITE_BACK_REFUSED, $this->notices[0]->context['action']);
    }

    public function testAnUnsavedTaskOrAnonymousActorSkipsAuditAndNotice(): void
    {
        $refusal = $this->refusal(2);
        $refusal->refuse($this->attempt(null, ' '), 'x');
        $refusal->refuseRecorded($this->attempt(12, null), 'y');

        $this->assertSame([], $this->audits);
        $this->assertSame([], $this->notices);
    }

    public function testFailingAuditAndNoticeDoNotBreakTheRefusal(): void
    {
        $this->failing = true;
        $this->refusal(1)->refuse($this->attempt(12, 'anna'), 'x');

        $this->assertSame([], $this->audits);
        $this->assertSame([], $this->notices);
    }

    public function testServiceAccountsAreSortedUids(): void
    {
        $config = $this->createMock(IConfig::class);
        $config->method('getUsersForUserValue')
            ->with('openregister', MachineCredentialService::MARKER, '1')
            ->willReturn(['svc-zaken', 'svc-brp', 12]);
        $service = new MachineCredentialService(
            $this->createMock(IUserManager::class),
            $this->createMock(IGroupManager::class),
            $config,
            $this->createMock(ISecureRandom::class)
        );

        $this->assertSame(['12', 'svc-brp', 'svc-zaken'], $service->serviceAccounts());
    }

    public function testViewerAccessAndCurrentUid(): void
    {
        $user = $this->createMock(IUser::class);
        $user->method('getUID')->willReturn('anna');
        $session = $this->createMock(IUserSession::class);
        $session->method('getUser')->willReturnOnConsecutiveCalls($user, null);
        $resolver = new ViewerReachResolver(new CallerContext($session, $this->createMock(IGroupManager::class)), new NullLogger());

        $this->assertSame('anna', $resolver->currentUid());
        $this->assertSame('', $resolver->currentUid());

        $reach = new ViewerReach('anna', [], false);
        $this->assertSame('owner', $resolver->accessOf(['owner' => 'anna'], $reach));
        $this->assertSame('read', $resolver->accessOf(['owner' => 'piet', 'isPublic' => true], $reach));
        $this->assertNull($resolver->accessOf(['owner' => 'piet'], $reach));
        $this->assertNull($resolver->accessOf(['owner' => ''], new ViewerReach('', [], false)));
    }

    public function testCascadeAuditContext(): void
    {
        $origin = new CascadeDeleteOrigin('anna', 'zaak-1', 'zaak');

        $this->assertSame(
            [
                'triggerObject' => 'zaak-1',
                'triggerSchema' => 'zaak',
                'action_type'   => 'referential_integrity.cascade_delete',
                'property'      => 'documenten',
            ],
            $origin->auditContext(['property' => 'documenten'])
        );
        $this->assertNull($origin->auditContext([])['property']);
    }
}
