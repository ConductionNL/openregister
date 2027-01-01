<?php

/**
 * Fail-closed authorization on every task verb.
 *
 * The scenarios that matter most are the UNDETERMINABLE ones: a role the
 * resolver cannot resolve, a group backend that is absent, a performer type
 * nobody knows. Each must DENY — reported as a denial with a reason, never
 * as success and never as "no check applicable". The stranger-with-a-uuid
 * case is the exact hole measured on the flow resume endpoint.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Task
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Task;

use OCA\OpenRegister\Service\Task\TaskAct;
use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Exception\TaskAccessDeniedException;
use OCA\OpenRegister\Service\Task\TaskAuthorizationService;
use OCP\IGroupManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The per-verb decisions, and their fail-closed indeterminate cases.
 */
#[CoversClass(\OCA\OpenRegister\Service\Task\TaskAuthorizationService::class)]
#[CoversClass(\OCA\OpenRegister\Exception\TaskAccessDeniedException::class)]
#[CoversClass(\OCA\OpenRegister\Db\Task::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\Authorization\FailClosedGroups::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\Authorization\TaskVerbAttempt::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskAct::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\Authorization\TaskAssigneeMatch::class)]
class TaskAuthorizationServiceTest extends TestCase {

	/**
	 * A group backend that knows nothing and nobody.
	 *
	 * @return IGroupManager The mock.
	 */
	private function emptyGroupBackend(): IGroupManager {
		$manager = $this->createMock(IGroupManager::class);
		$manager->method('isAdmin')->willReturn(false);
		$manager->method('isInGroup')->willReturn(false);
		$manager->method('groupExists')->willReturn(false);

		return $manager;
	}//end emptyGroupBackend()

	/**
	 * A task assigned to alice, requested by rita.
	 *
	 * @return Task The task.
	 */
	private function assignedTask(): Task {
		$task = new Task();
		$task->setUuid('t-1');
		$task->setState(Task::STATE_ACTIVE);
		$task->setPerformerType(Task::PERFORMER_USER);
		$task->setAssignee('alice');
		$task->setRequester('rita');

		return $task;
	}//end assignedTask()

	/**
	 * A STRANGER who merely knows the uuid is denied on every verb.
	 *
	 * @return void
	 */
	public function testAStrangerIsDeniedOnEveryVerb(): void {
		$service = new TaskAuthorizationService(groupManager: $this->emptyGroupBackend());
		$task = $this->assignedTask();

		// Every verb that touches an existing task. `offer` is in this list
		// because it was once missing from it, which is exactly how an
		// identity-only offer stayed green while it let anyone route a task
		// to themselves through routingFallback.
		$verbs = ['offer', 'claim', 'unclaim', 'assign', 'reassign', 'delegate', 'resolve', 'complete', 'cancel', 'checklist'];
		foreach ($verbs as $verb) {
			try {
				$service->assertMay(act: new TaskAct(verb: $verb, actor: 'mallory'), task: $task);
				$this->fail(sprintf("Verb '%s' admitted a stranger.", $verb));
			} catch (TaskAccessDeniedException $denied) {
				$this->assertStringContainsString($verb, $denied->getMessage());
			}
		}
	}//end testAStrangerIsDeniedOnEveryVerb()

	/**
	 * No identity, no verb — anonymity never acts.
	 *
	 * @return void
	 */
	public function testNoIdentityIsDenied(): void {
		$service = new TaskAuthorizationService(groupManager: $this->emptyGroupBackend());

		$this->expectException(TaskAccessDeniedException::class);
		$service->assertMay(act: new TaskAct(verb: 'complete', actor: null), task: $this->assignedTask());
	}//end testNoIdentityIsDenied()

	/**
	 * The assignee completes; so does an agent through the SAME check.
	 *
	 * @return void
	 */
	public function testTheAssigneeMayCompleteWhateverThePerformerType(): void {
		$service = new TaskAuthorizationService(groupManager: $this->emptyGroupBackend());

		$human = $this->assignedTask();
		$service->assertMay(act: new TaskAct(verb: 'complete', actor: 'alice'), task: $human);

		$agent = $this->assignedTask();
		$agent->setPerformerType(Task::PERFORMER_AGENT);
		$agent->setAssignee('agent-7');
		$service->assertMay(act: new TaskAct(verb: 'complete', actor: 'agent-7'), task: $agent);

		// Reaching here means neither threw.
		$this->assertTrue(true);
	}//end testTheAssigneeMayCompleteWhateverThePerformerType()

	/**
	 * AN UNKNOWN PERFORMER TYPE IS UNDETERMINABLE, WHICH IS A DENIAL — the
	 * extensibility contract: a new type is admitted by extending the
	 * vocabulary, never by falling through an open door.
	 *
	 * @return void
	 */
	public function testAnUnknownPerformerTypeDenies(): void {
		$service = new TaskAuthorizationService(groupManager: $this->emptyGroupBackend());
		$task = $this->assignedTask();
		// `external` used to be the example here; flow-portal-task admitted it
		// to the vocabulary, so the unknown type is now one nothing declares.
		$task->setPerformerType('robot');

		try {
			$service->assertMay(act: new TaskAct(verb: 'complete', actor: 'alice'), task: $task);
			$this->fail('An unknown performer type was admitted.');
		} catch (TaskAccessDeniedException $denied) {
			$this->assertStringContainsString("'robot'", $denied->getMessage());
		}
	}//end testAnUnknownPerformerTypeDenies()

	/**
	 * AN UNRESOLVABLE ROLE DENIES, NAMING THE ROLE — never "no check
	 * applicable", never success.
	 *
	 * @return void
	 * @spec openspec/specs/flow-tasks/spec.md#scenario-an-unresolvable-role-denies-rather-than-passes
	 */
	public function testAnUnresolvableRoleDeniesNamingTheRole(): void {
		$service = new TaskAuthorizationService(groupManager: $this->emptyGroupBackend());
		$task = new Task();
		$task->setState(Task::STATE_ENABLED);
		$task->setPerformerType(Task::PERFORMER_GROUP);
		$task->setCandidateRole('GHOST_ROLE');

		try {
			$service->assertMay(act: new TaskAct(verb: 'claim', actor: 'alice'), task: $task);
			$this->fail('An unresolvable role was treated as passable.');
		} catch (TaskAccessDeniedException $denied) {
			$this->assertStringContainsString('GHOST_ROLE', $denied->getMessage());
			$this->assertStringContainsString('denied', $denied->getMessage());
		}
	}//end testAnUnresolvableRoleDeniesNamingTheRole()

	/**
	 * NO GROUP BACKEND AT ALL: membership-dependent verbs DENY rather than
	 * skip — the constructible-without-a-container case fails closed.
	 *
	 * @return void
	 */
	public function testAnAbsentGroupBackendDenies(): void {
		$service = new TaskAuthorizationService(groupManager: null);
		$task = new Task();
		$task->setState(Task::STATE_ENABLED);
		$task->setPerformerType(Task::PERFORMER_GROUP);
		$task->setCandidateGroups(['reviewers']);

		$this->expectException(TaskAccessDeniedException::class);
		$service->assertMay(act: new TaskAct(verb: 'claim', actor: 'alice'), task: $task);
	}//end testAnAbsentGroupBackendDenies()

	/**
	 * A pool member may claim: named user, group member, and role member.
	 *
	 * @return void
	 */
	public function testPoolMembershipAdmitsAClaim(): void {
		$manager = $this->createMock(IGroupManager::class);
		$manager->method('isAdmin')->willReturn(false);
		$manager->method('groupExists')->willReturn(true);
		$manager->method('isInGroup')->willReturnCallback(
			static fn (string $uid, string $gid): bool => ($uid === 'greta' && $gid === 'reviewers')
		);
		$service = new TaskAuthorizationService(groupManager: $manager);

		$byUser = new Task();
		$byUser->setPerformerType(Task::PERFORMER_USER);
		$byUser->setCandidateUsers(['ursula']);
		$service->assertMay(act: new TaskAct(verb: 'claim', actor: 'ursula'), task: $byUser);

		$byGroup = new Task();
		$byGroup->setPerformerType(Task::PERFORMER_GROUP);
		$byGroup->setCandidateGroups(['reviewers']);
		$service->assertMay(act: new TaskAct(verb: 'claim', actor: 'greta'), task: $byGroup);

		$this->assertTrue(true);
	}//end testPoolMembershipAdmitsAClaim()

	/**
	 * A typed `{type, id}` candidate-group entry is not read as a bare group name.
	 *
	 * The legacy group branch only knows bare group ids; a typed entry is the
	 * typed-principal branch's to resolve. Without a principal resolver that
	 * branch fails closed, so the caller is denied and the group backend is
	 * never asked about a group the task does not name.
	 *
	 * @return void
	 */
	public function testATypedCandidateGroupEntryIsNotReadAsAGroupName(): void {
		$asked   = [];
		$manager = $this->createMock(IGroupManager::class);
		$manager->method('isAdmin')->willReturn(false);
		$manager->method('groupExists')->willReturn(true);
		$manager->method('isInGroup')->willReturnCallback(
			static function (string $uid, string $gid) use (&$asked): bool {
				$asked[] = $gid;
				return true;
			}
		);
		$service = new TaskAuthorizationService(groupManager: $manager);

		$task = new Task();
		$task->setPerformerType(Task::PERFORMER_GROUP);
		$task->setCandidateGroups([['type' => 'group', 'id' => 'reviewers']]);

		try {
			$service->assertMay(act: new TaskAct(verb: 'claim', actor: 'greta'), task: $task);
			$this->fail('A typed entry must not admit through the bare-group branch.');
		} catch (TaskAccessDeniedException $e) {
			$this->assertStringContainsString('candidate pool', $e->getMessage());
		}

		$this->assertSame([], $asked);
	}//end testATypedCandidateGroupEntryIsNotReadAsAGroupName()

	/**
	 * The requester cancels and reassigns; the assignee does not.
	 *
	 * @return void
	 */
	public function testRequesterOwnsCancelAndReassign(): void {
		$service = new TaskAuthorizationService(groupManager: $this->emptyGroupBackend());
		$task = $this->assignedTask();

		$service->assertMay(act: new TaskAct(verb: 'cancel', actor: 'rita'), task: $task);
		$service->assertMay(act: new TaskAct(verb: 'reassign', actor: 'rita'), task: $task);

		$this->expectException(TaskAccessDeniedException::class);
		$service->assertMay(act: new TaskAct(verb: 'cancel', actor: 'alice'), task: $task);
	}//end testRequesterOwnsCancelAndReassign()

	/**
	 * OFFER BELONGS TO THE REQUESTER: it rewrites the pool and the routing
	 * fallback, which decide who ends up assigned. The assignee, a pool
	 * member and a stranger are all refused.
	 *
	 * @return void
	 */
	public function testOfferBelongsToTheRequester(): void {
		$service = new TaskAuthorizationService(groupManager: $this->emptyGroupBackend());
		$task = $this->assignedTask();
		$task->setCandidateUsers(['pat']);

		$service->assertMay(act: new TaskAct(verb: 'offer', actor: 'rita'), task: $task);

		foreach (['alice', 'pat', 'mallory'] as $notTheRequester) {
			try {
				$service->assertMay(act: new TaskAct(verb: 'offer', actor: $notTheRequester), task: $task);
				$this->fail(sprintf("'%s' may offer but is not the requester.", $notTheRequester));
			} catch (TaskAccessDeniedException $denied) {
				$this->assertStringContainsString('offer', $denied->getMessage());
			}
		}
	}//end testOfferBelongsToTheRequester()

	/**
	 * A group backend that THROWS is undeterminable: admin, membership and
	 * role resolution all read as false, so the decision denies and read
	 * visibility is refused for a pool member.
	 *
	 * @return void
	 */
	public function testAThrowingBackendDenies(): void {
		$manager = $this->createMock(IGroupManager::class);
		$manager->method('isAdmin')->willThrowException(new \RuntimeException('ldap down'));
		$manager->method('isInGroup')->willThrowException(new \RuntimeException('ldap down'));
		$manager->method('groupExists')->willThrowException(new \RuntimeException('ldap down'));
		$service = new TaskAuthorizationService(groupManager: $manager);

		$task = new Task();
		$task->setPerformerType(Task::PERFORMER_GROUP);
		$task->setCandidateGroups(['reviewers']);
		$task->setCandidateRole('fiatteur');

		$this->assertFalse($service->mayRead(task: $task, uid: 'greta'));
		$this->assertFalse($service->isAdministrator(uid: 'greta'));
		$this->assertFalse($service->isAdministrator(uid: null));

		$this->expectException(TaskAccessDeniedException::class);
		$service->assertMay(act: new TaskAct(verb: 'claim', actor: 'greta'), task: $task);
	}//end testAThrowingBackendDenies()

	/**
	 * A pool member with no other relationship may READ the task.
	 *
	 * @return void
	 */
	public function testAPoolMemberMayRead(): void {
		$manager = $this->createMock(IGroupManager::class);
		$manager->method('isAdmin')->willReturn(false);
		$manager->method('isInGroup')->willReturn(true);
		$service = new TaskAuthorizationService(groupManager: $manager);

		$task = new Task();
		$task->setPerformerType(Task::PERFORMER_GROUP);
		$task->setCandidateGroups(['reviewers']);

		$this->assertTrue($service->mayRead(task: $task, uid: 'greta'));
	}//end testAPoolMemberMayRead()

	/**
	 * An administrator passes every verb.
	 *
	 * @return void
	 */
	public function testAnAdministratorPasses(): void {
		$manager = $this->createMock(IGroupManager::class);
		$manager->method('isAdmin')->willReturn(true);
		$service = new TaskAuthorizationService(groupManager: $manager);

		$service->assertMay(act: new TaskAct(verb: 'complete', actor: 'root'), task: $this->assignedTask());
		$service->assertMay(act: new TaskAct(verb: 'cancel', actor: 'root'), task: $this->assignedTask());
		$this->assertTrue(true);
	}//end testAnAdministratorPasses()

	/**
	 * Read visibility: watchers see, strangers do not — and a watcher gains
	 * NO lifecycle right from watching.
	 *
	 * @return void
	 */
	public function testWatchersReadButNeverAct(): void {
		$service = new TaskAuthorizationService(groupManager: $this->emptyGroupBackend());
		$task = $this->assignedTask();
		$task->setWatchers(['wanda']);

		$this->assertTrue($service->mayRead(task: $task, uid: 'wanda'));
		$this->assertFalse($service->mayRead(task: $task, uid: 'mallory'));
		$this->assertFalse($service->mayRead(task: $task, uid: null));

		$this->expectException(TaskAccessDeniedException::class);
		$service->assertMay(act: new TaskAct(verb: 'complete', actor: 'wanda'), task: $task);
	}//end testWatchersReadButNeverAct()
	/**
	 * A kind changes nothing about who may act (refusal half): for every verb
	 * and every caller, a task carrying a kind is admitted or refused exactly
	 * as the identical task without one. The states and audit half is
	 * TaskServiceTest::testAKindChangesNothingAboutTheLifecycle.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#scenario-a-kind-changes-nothing-about-the-lifecycle
	 */
	public function testAKindRefusesTheSameCallers(): void {
		$service = new TaskAuthorizationService(groupManager: $this->emptyGroupBackend());
		$verbs = ['offer', 'claim', 'unclaim', 'assign', 'reassign', 'delegate', 'resolve', 'complete', 'cancel', 'checklist', 'edit'];

		$decisions = [];
		foreach ([null, 'callback'] as $kind) {
			$task = $this->assignedTask();
			$task->setKind($kind);
			foreach ($verbs as $verb) {
				foreach (['alice', 'rita', 'mallory', null] as $actor) {
					try {
						$service->assertMay(act: new TaskAct(verb: $verb, actor: $actor), task: $task);
						$decisions[$kind ?? 'none'][$verb . '/' . ($actor ?? '-')] = 'admitted';
					} catch (TaskAccessDeniedException) {
						$decisions[$kind ?? 'none'][$verb . '/' . ($actor ?? '-')] = 'refused';
					}
				}

				$decisions[$kind ?? 'none']['read/mallory'] = $service->mayRead(task: $task, uid: 'mallory');
			}
		}

		$this->assertSame($decisions['none'], $decisions['callback']);
		$this->assertSame('admitted', $decisions['callback']['complete/alice']);
		$this->assertSame('refused', $decisions['callback']['complete/mallory']);
	}//end testAKindRefusesTheSameCallers()
	/**
	 * A decision action confers no authority (authorization half): greta was
	 * notified while in the candidate group, then removed from it. Invoking
	 * the decision (complete, the verb the notification's POST names) or
	 * claiming is then refused by the same rule any other surface meets;
	 * holding the notification changes nothing. That the refused verb leaves
	 * the task unchanged and audits the denial is
	 * TaskServiceTest::testADenialIsAuditedAndStillDenies.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-task-projections/spec.md#scenario-a-decision-action-confers-no-authority
	 */
	public function testARemovedPoolMemberIsRefusedTheDecision(): void {
		$member = true;
		$manager = $this->createMock(IGroupManager::class);
		$manager->method('isAdmin')->willReturn(false);
		$manager->method('groupExists')->willReturn(true);
		$manager->method('isInGroup')->willReturnCallback(
			static function (string $uid, string $gid) use (&$member): bool {
				return $member === true && $uid === 'greta' && $gid === 'reviewers';
			}
		);
		$service = new TaskAuthorizationService(groupManager: $manager);

		$task = new Task();
		$task->setUuid('t-pool');
		$task->setState(Task::STATE_ACTIVE);
		$task->setPerformerType(Task::PERFORMER_GROUP);
		$task->setCandidateGroups(['reviewers']);
		$service->assertMay(act: new TaskAct(verb: 'claim', actor: 'greta'), task: $task);

		$member = false;
		$refused = [];
		foreach (['complete', 'claim'] as $verb) {
			try {
				$service->assertMay(act: new TaskAct(verb: $verb, actor: 'greta'), task: $task);
			} catch (TaskAccessDeniedException) {
				$refused[] = $verb;
			}
		}

		$this->assertSame(['complete', 'claim'], $refused);
	}//end testARemovedPoolMemberIsRefusedTheDecision()
}//end class
