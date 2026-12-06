<?php

/**
 * Tests for TaskAssigneeMatch and the task guard reading a typed assignee.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Task\Authorization
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Task\Authorization;

use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Exception\TaskAccessDeniedException;
use OCA\OpenRegister\Service\Flow\Principal\IPrincipalResolver;
use OCA\OpenRegister\Service\Flow\Principal\PrincipalResolverRegistry;
use OCA\OpenRegister\Service\Task\Authorization\FailClosedGroups;
use OCA\OpenRegister\Service\Task\Authorization\TaskAssigneeMatch;
use OCA\OpenRegister\Service\Task\TaskAct;
use OCA\OpenRegister\Service\Task\TaskAuthorizationService;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IGroupManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A group as the direct assignee admits its members, as the inbox already lists it for them.
 *
 * @covers \OCA\OpenRegister\Service\Task\Authorization\TaskAssigneeMatch
 * @covers \OCA\OpenRegister\Service\Task\TaskAuthorizationService
 * @uses   \OCA\OpenRegister\Service\Task\Authorization\FailClosedGroups
 * @uses   \OCA\OpenRegister\Service\Task\Authorization\TaskVerbAttempt
 * @uses   \OCA\OpenRegister\Service\Task\TaskAct
 * @uses   \OCA\OpenRegister\Exception\TaskAccessDeniedException
 * @uses   \OCA\OpenRegister\Db\Task
 * @uses   \OCA\OpenRegister\Service\Flow\Principal\PrincipalReference
 * @uses   \OCA\OpenRegister\Service\Flow\Principal\PrincipalResolverRegistry
 */
class TaskAssigneeMatchTest extends TestCase {

	/**
	 * A backend where eva is in `vergunningen` and nobody is an administrator.
	 *
	 * @return IGroupManager The mock.
	 */
	private function backend(): IGroupManager {
		$manager = $this->createMock(originalClassName: IGroupManager::class);
		$manager->method('isAdmin')->willReturn(value: false);
		$manager->method('isInGroup')->willReturnCallback(
			callback: 
			static fn (string $uid, string $group): bool => ($uid === 'eva' && $group === 'vergunningen')
		);

		return $manager;
	}//end backend()

	/**
	 * A task assigned to the given stored value, requested by rita.
	 *
	 * @param string $assignee The stored assignee.
	 * @param string $type     The performer type.
	 *
	 * @return Task The task.
	 */
	private function taskFor(string $assignee, string $type = Task::PERFORMER_GROUP): Task {
		$task = new Task();
		$task->setUuid('t-group');
		$task->setState(Task::STATE_ACTIVE);
		$task->setPerformerType($type);
		$task->setAssignee($assignee);
		$task->setRequester('rita');

		return $task;
	}//end taskFor()

	/**
	 * The three stored shapes match the caller; anything else does not.
	 *
	 * @return void
	 */
	public function testTheThreeStoredShapesAndNothingElse(): void {
		$match = new TaskAssigneeMatch(groups: new FailClosedGroups(groupManager: $this->backend()));

		$this->assertTrue(condition: $match->matches(assignee: 'eva', uid: 'eva'));
		$this->assertTrue(condition: $match->matches(assignee: ' user:eva ', uid: 'eva'));
		$this->assertTrue(condition: $match->matches(assignee: 'group:vergunningen', uid: 'eva'));

		$this->assertFalse(condition: $match->matches(assignee: 'group:vergunningen', uid: 'bram'), message: 'not a member');
		$this->assertFalse(condition: $match->matches(assignee: 'group:handhaving', uid: 'eva'), message: 'another group');
		$this->assertFalse(condition: $match->matches(assignee: 'agent:intake-bot', uid: 'eva'), message: 'an agent is never a person');
		$this->assertFalse(condition: $match->matches(assignee: 'vergunningen', uid: 'eva'), message: 'a bare string is a uid here');
		$this->assertFalse(condition: $match->matches(assignee: 'group:', uid: 'eva'));
		$this->assertFalse(condition: $match->matches(assignee: null, uid: 'eva'));
		$this->assertFalse(condition: $match->matches(assignee: '', uid: 'eva'));
	}//end testTheThreeStoredShapesAndNothingElse()

	/**
	 * Without a group backend a group assignee admits nobody.
	 *
	 * @return void
	 */
	public function testNoBackendAdmitsNoGroupMember(): void {
		$match = new TaskAssigneeMatch(groups: new FailClosedGroups(groupManager: null));

		$this->assertFalse(condition: $match->matches(assignee: 'group:vergunningen', uid: 'eva'));
		$this->assertTrue(condition: $match->matches(assignee: 'eva', uid: 'eva'));
	}//end testNoBackendAdmitsNoGroupMember()

	/**
	 * A member of the assigned group may read the task and run the assignee's verbs on it.
	 *
	 * @return void
	 */
	public function testAGroupMemberReadsAndCompletes(): void {
		$service = new TaskAuthorizationService(groupManager: $this->backend());
		$task = $this->taskFor(assignee: 'group:vergunningen');

		$this->assertTrue(condition: $service->mayRead(task: $task, uid: 'eva'));

		foreach (['complete', 'resolve', 'checklist', 'edit'] as $verb) {
			$service->assertMay(act: new TaskAct(verb: $verb, actor: 'eva'), task: $task);
		}

		$this->addToAssertionCount(count: 4);
	}//end testAGroupMemberReadsAndCompletes()

	/**
	 * Somebody outside the group neither sees nor completes the task.
	 *
	 * @return void
	 */
	public function testANonMemberIsRefused(): void {
		$service = new TaskAuthorizationService(groupManager: $this->backend());
		$task = $this->taskFor(assignee: 'group:vergunningen');

		$this->assertFalse(condition: $service->mayRead(task: $task, uid: 'bram'));

		$this->expectException(exception: TaskAccessDeniedException::class);
		$service->assertMay(act: new TaskAct(verb: 'complete', actor: 'bram'), task: $task);
	}//end testANonMemberIsRefused()

	/**
	 * A `user:` reference admits that user to the assignee's verbs.
	 *
	 * @return void
	 */
	public function testAUserReferenceCompletes(): void {
		$service = new TaskAuthorizationService(groupManager: $this->backend());
		$task = $this->taskFor(assignee: 'user:bram', type: Task::PERFORMER_USER);

		$this->assertTrue(condition: $service->mayRead(task: $task, uid: 'bram'));
		$service->assertMay(act: new TaskAct(verb: 'complete', actor: 'bram'), task: $task);

		$this->expectException(exception: TaskAccessDeniedException::class);
		$service->assertMay(act: new TaskAct(verb: 'complete', actor: 'eva'), task: $task);
	}//end testAUserReferenceCompletes()

	/**
	 * A resolver answering one id of one type with one user.
	 *
	 * @param string $type The type.
	 * @param string $id   The id it knows.
	 * @param string $uid  The user it resolves to.
	 *
	 * @return IPrincipalResolver The resolver.
	 */
	private function resolver(string $type, string $id, string $uid): IPrincipalResolver {
		return new class($type, $id, $uid) implements IPrincipalResolver {
			/**
			 * Constructor.
			 *
			 * @param string $type The type.
			 * @param string $id   The id.
			 * @param string $uid  The user.
			 */
			public function __construct(private string $type, private string $id, private string $uid) {
			}//end __construct()

			/**
			 * The type.
			 *
			 * @return string The type.
			 */
			public function type(): string {
				return $this->type;
			}//end type()

			/**
			 * The users for an id.
			 *
			 * @param string $id The id.
			 *
			 * @return array<int, string> The users.
			 */
			public function resolve(string $id): array {
				if ($id === $this->id) {
					return [$this->uid];
				}

				return [];
			}//end resolve()
		};
	}//end resolver()

	/**
	 * A position assignee admits whoever holds it; an agent assignee admits no person.
	 *
	 * @return void
	 */
	public function testARegisteredTypeResolvesAndAnAgentNever(): void {
		$registry = new PrincipalResolverRegistry(
			dispatcher: $this->createMock(originalClassName: IEventDispatcher::class),
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);
		$registry->register(resolver: $this->resolver(type: 'position', id: 'voorzitter', uid: 'bob'));
		$registry->register(resolver: $this->resolver(type: 'agent', id: 'intake-bot', uid: 'bob'));
		$match = new TaskAssigneeMatch(groups: new FailClosedGroups(groupManager: $this->backend()), principals: $registry);

		$this->assertTrue(condition: $match->matches(assignee: 'position:voorzitter', uid: 'bob'));
		$this->assertFalse(condition: $match->matches(assignee: 'position:voorzitter', uid: 'eva'));
		$this->assertFalse(condition: $match->matches(assignee: 'position:penningmeester', uid: 'bob'));
		$this->assertFalse(condition: $match->matches(assignee: 'function:jurist', uid: 'bob'), message: 'unregistered type');
		$this->assertFalse(condition: $match->matches(assignee: 'agent:intake-bot', uid: 'bob'));

		$service = new TaskAuthorizationService(groupManager: $this->backend(), principals: $registry);
		$service->assertMay(act: new TaskAct(verb: 'complete', actor: 'bob'), task: $this->taskFor(assignee: 'position:voorzitter'));
	}//end testARegisteredTypeResolvesAndAnAgentNever()
}//end class
