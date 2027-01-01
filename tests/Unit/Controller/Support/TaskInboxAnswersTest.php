<?php

/**
 * Unit test for TaskInboxAnswers.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\TaskInboxAnswers;
use OCA\OpenRegister\Controller\Support\TasksControllerServices;
use OCA\OpenRegister\Controller\Support\TasksDomain;
use OCA\OpenRegister\Controller\Support\TasksPlatform;
use OCA\OpenRegister\Db\TaskInboxCriteria;
use OCA\OpenRegister\Kernel\Contracts\ObjectCalendarTasksInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Task\TaskInboxPage;
use OCA\OpenRegister\Service\Task\TaskInboxServiceInterface;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The caller's task inbox page: session, page window, scope and states.
 */
#[CoversClass(\OCA\OpenRegister\Controller\Support\TaskInboxAnswers::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\TasksControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\TasksDomain::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\TasksPlatform::class)]
class TaskInboxAnswersTest extends TestCase {
	/**
	 * @var array<int, array{0: TaskInboxCriteria, 1: TaskInboxPage}> What the inbox was asked.
	 */
	private array $asked = [];

	/**
	 * @param array<string, mixed>            $params The request parameters.
	 * @param string|null                     $uid    The signed-in user, or null.
	 * @param TaskInboxServiceInterface|false $inbox  The inbox, false for none, or null for a recording one.
	 *
	 * @return TaskInboxAnswers The answers under test.
	 */
	private function answers(array $params, ?string $uid = 'alice', TaskInboxServiceInterface|false|null $inbox = null): TaskInboxAnswers {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(static fn (string $name, $default = null) => ($params[$name] ?? $default));

		$session = $this->createMock(IUserSession::class);
		$user    = null;
		if ($uid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
		}
		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('getUserGroupIds')->willReturn(['finance']);

		if ($inbox === null) {
			$inbox = $this->createMock(TaskInboxServiceInterface::class);
			$inbox->method('inbox')->willReturnCallback(
				function (TaskInboxCriteria $criteria, ?TaskInboxPage $page): array {
					$this->asked[] = [$criteria, $page];
					return ['results' => [['id' => 't-1']], 'total' => 1];
				}
			);
		}
		if ($inbox === false) {
			$inbox = null;
		}

		$services = new TasksControllerServices(
			domain: new TasksDomain(
				taskService: $this->createMock(ObjectCalendarTasksInterface::class),
				objectService: $this->createMock(ObjectOperationsInterface::class),
				inbox: $inbox
			),
			platform: new TasksPlatform(userSession: $session, groupManager: $groups)
		);

		return new TaskInboxAnswers($request, $services);
	}

	public function testWithoutASignedInUserThereIsNoSession(): void {
		$answer = $this->answers([], null)->page();

		$this->assertSame(401, $answer->getStatus());
		$this->assertSame(['error' => 'No session'], $answer->getData());
	}

	public function testABlankUserIdIsNoSession(): void {
		$this->assertSame(401, $this->answers([], '  ')->page()->getStatus());
	}

	public function testWithoutAnInboxThereIsNoSession(): void {
		$this->assertSame(401, $this->answers([], 'alice', false)->page()->getStatus());
	}

	public function testTheDefaultPageIsFiftyFromTheStartForEveryScopeAndState(): void {
		$answer = $this->answers([])->page();

		$this->assertSame(200, $answer->getStatus());
		$this->assertSame(['results' => [['id' => 't-1']], 'total' => 1], $answer->getData());
		[$criteria, $page] = $this->asked[0];
		$this->assertSame(50, $page->limit);
		$this->assertSame(0, $page->offset);
		$this->assertSame('alice', $criteria->uid);
		$this->assertSame(['finance'], $criteria->groupIds);
		$this->assertSame(TaskInboxCriteria::SCOPE_ALL, $criteria->scope);
		$this->assertSame([], $criteria->states);
	}

	public function testThePageWindowIsReadFromEitherSpellingAndCappedAtTwoHundred(): void {
		$this->answers(['_limit' => '500', 'offset' => '40'])->page();
		$this->answers(['limit' => '20', '_offset' => '10', 'offset' => '99'])->page();

		$this->assertSame([200, 40], [$this->asked[0][1]->limit, $this->asked[0][1]->offset]);
		$this->assertSame([20, 10], [$this->asked[1][1]->limit, $this->asked[1][1]->offset]);
	}

	public function testTheRequestedStatesAreNormalisedAndDeduplicated(): void {
		$this->answers(['state' => ' open, todo ,in_progress,,', 'scope' => 'mine'])->page();

		$criteria = $this->asked[0][0];
		$this->assertSame(['enabled', 'active'], $criteria->states);
		$this->assertSame('mine', $criteria->scope);
	}

	public function testTheOlderStatusParameterIsReadToo(): void {
		$this->answers(['status' => 'active'])->page();

		$this->assertSame(['active'], $this->asked[0][0]->states);
	}

	public function testAnUnknownStateIsABadRequest(): void {
		$answer = $this->answers(['state' => 'open,sleeping'])->page();

		$this->assertSame(400, $answer->getStatus());
		$this->assertStringContainsString('sleeping', $answer->getData()['error']);
		$this->assertSame([], $this->asked);
	}

	public function testAFailingInboxIsAServerError(): void {
		$inbox = $this->createMock(TaskInboxServiceInterface::class);
		$inbox->method('inbox')->willThrowException(new RuntimeException('database gone'));

		$answer = $this->answers([], 'alice', $inbox)->page();

		$this->assertSame(500, $answer->getStatus());
		$this->assertSame(['error' => 'database gone'], $answer->getData());
	}
}
