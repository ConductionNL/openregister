<?php

/**
 * POST /api/flow-tasks/counts: several inbox totals in one request.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\TaskController;
use OCA\OpenRegister\Db\TaskInboxCriteria;
use OCA\OpenRegister\Service\Task\TaskAuthorizationService;
use OCA\OpenRegister\Service\Task\TaskFormCompletion;
use OCA\OpenRegister\Service\Task\TaskFormResolver;
use OCA\OpenRegister\Service\Task\TaskInboxService;
use OCA\OpenRegister\Service\Task\TaskService;
use OCA\OpenRegister\Service\Task\TaskTemporalProjection;
use OCA\OpenRegister\Tests\Unit\Controller\Support\TaskControllerFactory;
use OCP\AppFramework\Http;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Each count is the inbox total of its query, for the session's identity only, without reading rows.
 *
 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-inbox-answers-what-is-waiting-for-me-in-one-query
 */
#[CoversClass(\OCA\OpenRegister\Controller\TaskController::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ActionParameters::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\TaskCompletion::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\TaskControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\TaskInboxRequest::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\TaskPlatform::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\TaskWork::class)]
#[UsesClass(\OCA\OpenRegister\Db\TaskInboxAnchor::class)]
#[UsesClass(\OCA\OpenRegister\Db\TaskInboxAudience::class)]
#[UsesClass(\OCA\OpenRegister\Db\TaskInboxCriteria::class)]
#[UsesClass(\OCA\OpenRegister\Db\TaskInboxDueWindow::class)]
#[UsesClass(\OCA\OpenRegister\Db\TaskInboxFilter::class)]
#[UsesClass(\OCA\OpenRegister\Db\TaskInboxOrder::class)]
#[UsesClass(\OCA\OpenRegister\Db\TaskInboxSelection::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskTemporalProjection::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class TaskControllerCountsTest extends TestCase {

	/**
	 * The inbox service, mocked.
	 *
	 * @var TaskInboxService&MockObject
	 */
	private TaskInboxService $inbox;

	/**
	 * The criteria each count() call was asked with, in order.
	 *
	 * @var array<int, TaskInboxCriteria>
	 */
	private array $asked = [];

	/**
	 * A controller whose request carries this `counts` body, for session user `alice`.
	 *
	 * @param mixed     $counts The `counts` parameter.
	 * @param bool|null $user   False for a request without a session.
	 *
	 * @return TaskController The controller.
	 */
	private function controller(mixed $counts, bool $user = true): TaskController {
		$this->inbox = $this->createMock(TaskInboxService::class);
		$this->inbox->expects($this->never())->method('inbox');
		$this->inbox->method('count')->willReturnCallback(
			function (TaskInboxCriteria $criteria): int {
				$this->asked[] = $criteria;
				return (10 * count($this->asked));
			}
		);

		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static function (string $key, mixed $default = null) use ($counts): mixed {
				if ($key === 'counts') {
					return $counts;
				}

				return $default;
			}
		);
		$request->method('getParams')->willReturn(['counts' => $counts]);

		$session = $this->createMock(IUserSession::class);
		if ($user === true) {
			$alice = $this->createMock(IUser::class);
			$alice->method('getUID')->willReturn('alice');
			$session->method('getUser')->willReturn($alice);
		}

		$groups = $this->createMock(IGroupManager::class);
		$groups->method('getUserGroupIds')->willReturn(['reviewers']);
		$groups->method('isAdmin')->willReturn(false);

		$forms = $this->createMock(TaskFormResolver::class);
		$forms->method('describe')->willReturn(['form' => null, 'requireChecklist' => false]);

		return TaskControllerFactory::create(
			appName: 'openregister',
			request: $request,
			tasks: $this->createMock(TaskService::class),
			inbox: $this->inbox,
			authorization: $this->createMock(TaskAuthorizationService::class),
			temporal: new TaskTemporalProjection(),
			userSession: $session,
			forms: $forms,
			completion: $this->createMock(TaskFormCompletion::class),
			logger: $this->createMock(LoggerInterface::class),
			groupManager: $groups
		);
	}//end controller()

	/**
	 * Each entry gets the total of its own query, in order, for the session's identity.
	 *
	 * @return void
	 */
	public function testEachEntryAnswersItsInboxTotalForTheSession(): void {
		$response = $this->controller(
			counts: [
				['scope' => 'assigned', 'isTerminal' => 'false', 'limit' => '1'],
				['scope' => 'pooled'],
				['scope' => 'all', 'overdue' => 'true'],
			]
		)->counts();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['results' => [['count' => 10], ['count' => 20], ['count' => 30]]], $response->getData());

		$this->assertCount(3, $this->asked);
		foreach ($this->asked as $criteria) {
			$this->assertSame('alice', $criteria->uid);
			$this->assertSame(['reviewers'], $criteria->groupIds);
			$this->assertFalse($criteria->isAdmin);
		}

		$this->assertSame(TaskInboxCriteria::SCOPE_ASSIGNED, $this->asked[0]->scope);
		$this->assertFalse($this->asked[0]->isTerminal);
		$this->assertSame('pooled', $this->asked[1]->scope);
		$this->assertNotNull($this->asked[2]->overdueAt);
	}//end testEachEntryAnswersItsInboxTotalForTheSession()

	/**
	 * An identity in the body is not read: the audience is the session's.
	 *
	 * @return void
	 */
	public function testTheBodyCannotNameAnotherAudience(): void {
		$this->controller(counts: [['scope' => 'all', 'uid' => 'bob', 'groupIds' => ['admin'], 'isAdmin' => 'true']])->counts();

		$this->assertSame('alice', $this->asked[0]->uid);
		$this->assertSame(['reviewers'], $this->asked[0]->groupIds);
		$this->assertFalse($this->asked[0]->isAdmin);
	}//end testTheBodyCannotNameAnotherAudience()

	/**
	 * Identical entries are counted once and both answered.
	 *
	 * @return void
	 */
	public function testIdenticalEntriesAreCountedOnce(): void {
		$response = $this->controller(counts: [['scope' => 'pooled'], ['scope' => 'pooled']])->counts();

		$this->assertCount(1, $this->asked);
		$this->assertSame(['results' => [['count' => 10], ['count' => 10]]], $response->getData());
	}//end testIdenticalEntriesAreCountedOnce()

	/**
	 * An entry that does not parse answers null with its reason; the others are still counted.
	 *
	 * @return void
	 */
	public function testAnEntryThatDoesNotParseAnswersNullWithItsReason(): void {
		$counts  = [['scope' => 'all', 'dueAfter' => 'not-a-date'], 'pooled', ['scope' => 'pooled']];
		$results = $this->controller(counts: $counts)->counts()->getData()['results'];

		$this->assertNull($results[0]['count']);
		$this->assertStringContainsString('dueAfter', $results[0]['error']);
		$this->assertNull($results[1]['count']);
		$this->assertSame(['count' => 10], $results[2]);
	}//end testAnEntryThatDoesNotParseAnswersNullWithItsReason()

	/**
	 * A text parameter sent as a list answers null with the type error, and the other entries still count.
	 *
	 * @return void
	 */
	public function testAParameterOfTheWrongTypeAnswersNullWithItsReason(): void {
		$results = $this->controller(counts: [['scope' => ['pooled']], ['scope' => 'pooled']])->counts()->getData()['results'];

		$this->assertNull($results[0]['count']);
		$this->assertStringContainsString('scope', $results[0]['error']);
		$this->assertSame(['count' => 10], $results[1]);
	}//end testAParameterOfTheWrongTypeAnswersNullWithItsReason()

	/**
	 * No entries answer no results; a body that is not a short list is 400; no session is 401.
	 *
	 * @return void
	 */
	public function testTheBodyShapeAndTheSessionAreChecked(): void {
		$this->assertSame(['results' => []], $this->controller(counts: null)->counts()->getData());
		$this->assertSame(['results' => []], $this->controller(counts: [])->counts()->getData());
		$this->assertSame(Http::STATUS_BAD_REQUEST, $this->controller(counts: 'pooled')->counts()->getStatus());
		$this->assertSame(Http::STATUS_BAD_REQUEST, $this->controller(counts: ['a' => ['scope' => 'pooled']])->counts()->getStatus());
		$this->assertSame(Http::STATUS_BAD_REQUEST, $this->controller(counts: array_fill(0, 51, ['scope' => 'pooled']))->counts()->getStatus());
		$this->assertSame(Http::STATUS_UNAUTHORIZED, $this->controller(counts: [['scope' => 'pooled']], user: false)->counts()->getStatus());
		$this->assertSame([], $this->asked);
	}//end testTheBodyShapeAndTheSessionAreChecked()

	/**
	 * Each unparseable due bound is named; with both, the lower bound is the one reported. Fifty entries is still a list.
	 *
	 * @return void
	 */
	public function testEachDueBoundIsCheckedLowerFirstAndFiftyEntriesAreAllowed(): void {
		$counts  = [
			['scope' => 'all', 'dueBefore' => 'not-a-date'],
			['scope' => 'all', 'dueAfter' => 'nope', 'dueBefore' => 'nope'],
		];
		$results = $this->controller(counts: $counts)->counts()->getData()['results'];

		$this->assertSame(['count' => null, 'error' => 'dueBefore is not a valid instant'], $results[0]);
		$this->assertSame(['count' => null, 'error' => 'dueAfter is not a valid instant'], $results[1]);

		$response = $this->controller(counts: array_fill(0, 50, ['scope' => 'pooled']))->counts();
		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertCount(50, $response->getData()['results']);
	}//end testEachDueBoundIsCheckedLowerFirstAndFiftyEntriesAreAllowed()
}//end class
