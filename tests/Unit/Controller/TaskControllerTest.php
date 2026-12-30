<?php

/**
 * The task REST surface's HTTP translation — and the contract test for
 * every /api/flow-tasks endpoint (hydra gate-25).
 *
 * The translation is where two review findings lived: a 403 or a 409 for a
 * caller with no relationship to the task confirms the uuid exists (and the
 * 409 named its state), and a caught Throwable echoed the exception text,
 * which for a database failure carries SQL and bound parameters. So the
 * assertions here are about what the WIRE says: 404 for the invisible, 403
 * only for a caller who may read, 409 with the state only then, and a
 * generic 500 whose detail went to the log instead of the response.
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

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Tests\Unit\Controller\Support\TaskControllerFactory;
use OCA\OpenRegister\Controller\TaskController;
use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Db\TaskInboxCriteria;
use OCA\OpenRegister\Exception\TaskAccessDeniedException;
use OCA\OpenRegister\Exception\TaskConflictException;
use OCA\OpenRegister\Exception\TaskFormRefusedException;
use OCA\OpenRegister\Exception\TaskMandateRefusedException;
use OCA\OpenRegister\Exception\TaskSubjectWriteRefusedException;
use OCA\OpenRegister\Exception\TaskValidationException;
use OCA\OpenRegister\Service\Task\FormCompletionRequest;
use OCA\OpenRegister\Service\Task\TaskAnswer;
use OCA\OpenRegister\Service\Task\TaskAuthorizationService;
use OCA\OpenRegister\Service\Task\TaskFormCompletion;
use OCA\OpenRegister\Service\Task\TaskFormResolver;
use OCA\OpenRegister\Service\Task\TaskInboxService;
use OCA\OpenRegister\Service\Task\TaskService;
use OCA\OpenRegister\Service\Task\TaskTemporalProjection;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use OCA\OpenRegister\Service\Task\TaskInboxPage;
use OCA\OpenRegister\Kernel\Contracts\Value\TaskActorRef;
use OCA\OpenRegister\Kernel\Contracts\Value\ChecklistTick;

/**
 * HTTP status and body translation for every task route.
 */
#[CoversClass(\OCA\OpenRegister\Controller\TaskController::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\TaskWork::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\TaskCompletion::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\TaskPlatform::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\TaskControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ActionParameters::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\TaskCompletionCommand::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\TaskInboxRequest::class)]
#[UsesClass(\OCA\OpenRegister\Db\TaskInboxAnchor::class)]
#[UsesClass(\OCA\OpenRegister\Db\TaskInboxAudience::class)]
#[UsesClass(\OCA\OpenRegister\Db\TaskInboxDueWindow::class)]
#[UsesClass(\OCA\OpenRegister\Db\TaskInboxFilter::class)]
#[UsesClass(\OCA\OpenRegister\Db\TaskInboxOrder::class)]
#[UsesClass(\OCA\OpenRegister\Db\TaskInboxSelection::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ChecklistTick::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\TaskActorRef::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\FormCompletionRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskAnswer::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskAnswerPayload::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskInboxPage::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\TaskDelegation::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\TaskResolution::class)]
#[CoversClass(\OCA\OpenRegister\Db\TaskInboxCriteria::class)]
#[CoversClass(\OCA\OpenRegister\Db\Task::class)]
#[CoversClass(\OCA\OpenRegister\Service\Task\TaskTemporalProjection::class)]
#[CoversClass(\OCA\OpenRegister\Exception\TaskValidationException::class)]
#[CoversClass(\OCA\OpenRegister\Exception\TaskAccessDeniedException::class)]
#[CoversClass(\OCA\OpenRegister\Exception\TaskConflictException::class)]
#[CoversClass(\OCA\OpenRegister\Exception\TaskFormRefusedException::class)]
#[CoversClass(\OCA\OpenRegister\Exception\TaskSubjectWriteRefusedException::class)]
#[CoversClass(\OCA\OpenRegister\Exception\TaskMandateRefusedException::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Exception\TaskSubjectNotFoundException::class)]
class TaskControllerTest extends TestCase {

	/**
	 * The lifecycle service, mocked.
	 *
	 * @var TaskService&MockObject
	 */
	private TaskService&MockObject $tasks;

	/**
	 * The inbox service, mocked.
	 *
	 * @var TaskInboxService&MockObject
	 */
	private TaskInboxService&MockObject $inbox;

	/**
	 * Read visibility, mocked.
	 *
	 * @var TaskAuthorizationService&MockObject
	 */
	private TaskAuthorizationService&MockObject $authorization;

	/**
	 * The log, mocked.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	private TaskFormResolver&MockObject $forms;

	private TaskFormCompletion&MockObject $completion;

	/**
	 * The controller under test.
	 *
	 * @var TaskController
	 */
	private TaskController $controller;

	/**
	 * The request parameters the controller under test reads.
	 *
	 * @var array<string, mixed>
	 */
	private array $params = ['title' => 'x', 'uuid' => 't-1', '_route' => 'r'];

	/**
	 * A controller with a session for `alice` and every collaborator mocked.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->tasks = $this->createMock(TaskService::class);
		$this->inbox = $this->createMock(TaskInboxService::class);
		$this->authorization = $this->createMock(TaskAuthorizationService::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->forms = $this->createMock(TaskFormResolver::class);
		$this->forms->method('describe')->willReturn(['form' => null, 'requireChecklist' => false]);
		$this->completion = $this->createMock(TaskFormCompletion::class);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$request = $this->createMock(IRequest::class);
		$request->method('getParams')->willReturnCallback(fn (): array => $this->params);

		$groups = $this->createMock(IGroupManager::class);
		$groups->method('getUserGroupIds')->willReturn(['reviewers']);
		$groups->method('isAdmin')->willReturn(false);

		// The inbox row is whatever the service returns, plus a marker.
		$this->inbox->method('row')->willReturnCallback(
			static fn (Task $task): array => ['uuid' => $task->getUuid(), 'row' => true]
		);
		$this->inbox->method('enrich')->willReturnCallback(
			static fn (Task $task): array => ['uuid' => $task->getUuid(), 'row' => true]
		);

		$this->controller = TaskControllerFactory::create(
			appName: 'openregister',
			request: $request,
			tasks: $this->tasks,
			inbox: $this->inbox,
			authorization: $this->authorization,
			temporal: new TaskTemporalProjection(),
			userSession: $session,
			forms: $this->forms,
			completion: $this->completion,
			logger: $this->logger,
			groupManager: $groups
		);
	}//end setUp()

	/**
	 * GET /api/flow-tasks with these query parameters.
	 *
	 * @param array<string, mixed> $params The query parameters.
	 *
	 * @return JSONResponse The inbox answer.
	 */
	private function listInbox(array $params): JSONResponse {
		$this->params = $params;

		return $this->controller->index();
	}//end listInbox()

	/**
	 * A task as the service returns it.
	 *
	 * @return Task The task.
	 */
	private function task(): Task {
		$task = new Task();
		$task->setUuid('t-1');
		$task->setState(Task::STATE_ACTIVE);

		return $task;
	}//end task()

	/**
	 * GET /api/flow-tasks: the inbox page, built from the session's identity.
	 *
	 * @return void
	 */
	public function testIndexReturnsTheInboxPageForTheSession(): void {
		$this->inbox->expects($this->once())->method('inbox')->willReturnCallback(
			function (TaskInboxCriteria $criteria, TaskInboxPage $page): array {
				$limit = $page->limit;
				$offset = $page->offset;
				$this->assertSame('alice', $criteria->uid);
				$this->assertSame(['reviewers'], $criteria->groupIds);
				$this->assertFalse($criteria->isAdmin);
				$this->assertSame(TaskInboxCriteria::SORT_DUE, $criteria->sort);
				$this->assertTrue($criteria->sortDescending);
				$this->assertSame(10, $limit);

				return ['results' => [], 'total' => 0, 'limit' => $limit, 'offset' => $offset];
			}
		);

		$response = $this->listInbox(params: ['sort' => '-dueAt', 'limit' => 10]);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(0, $response->getData()['total']);
	}//end testIndexReturnsTheInboxPageForTheSession()

	/**
	 * `kind=reminder` reaches the inbox criteria as the one kind asked for; without it no kind narrows the inbox.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#scenario-the-inbox-answers-one-kind
	 */
	public function testIndexPassesTheKindFilterIntoTheCriteria(): void {
		$seen = [];
		$this->inbox->expects($this->exactly(2))->method('inbox')->willReturnCallback(
			function (TaskInboxCriteria $criteria, TaskInboxPage $page) use (&$seen): array {
				$seen[] = $criteria->kind;

				return ['results' => [], 'total' => 0, 'limit' => $page->limit, 'offset' => $page->offset];
			}
		);

		$this->listInbox(params: ['kind' => ' reminder ']);
		$this->listInbox(params: []);

		$this->assertSame(['reminder', null], $seen);
	}//end testIndexPassesTheKindFilterIntoTheCriteria()

	/**
	 * `openFirst=true` asks for the open tasks before the finished ones; it is
	 * off unless asked, so an existing caller's order does not change.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-inbox-can-list-open-tasks-before-finished-ones
	 */
	public function testIndexPassesOpenFirstIntoTheCriteria(): void {
		$seen = [];
		$this->inbox->expects($this->exactly(2))->method('inbox')->willReturnCallback(
			function (TaskInboxCriteria $criteria, TaskInboxPage $page) use (&$seen): array {
				$limit = $page->limit;
				$offset = $page->offset;
				$seen[] = $criteria->openFirst;

				return ['results' => [], 'total' => 0, 'limit' => $limit, 'offset' => $offset];
			}
		);

		$this->listInbox(params: ['sort' => 'dueAt', 'openFirst' => 'true']);
		$this->listInbox(params: ['sort' => 'dueAt']);

		$this->assertSame([true, false], $seen);
	}//end testIndexPassesOpenFirstIntoTheCriteria()

	/**
	 * `_search` narrows the inbox to the tasks whose title or description holds it;
	 * an empty or absent term filters nothing.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-inbox-answers-what-is-waiting-for-me-in-one-query
	 */
	public function testIndexPassesTheSearchTermIntoTheCriteria(): void {
		$seen = [];
		$this->inbox->expects($this->exactly(3))->method('inbox')->willReturnCallback(
			function (TaskInboxCriteria $criteria, TaskInboxPage $page) use (&$seen): array {
				$seen[] = $criteria->term;

				return ['results' => [], 'total' => 0, 'limit' => $page->limit, 'offset' => $page->offset];
			}
		);

		$this->listInbox(params: ['_search' => '  bouwtekeningen ']);
		$this->listInbox(params: ['_search' => '']);
		$this->listInbox(params: []);

		$this->assertSame(['bouwtekeningen', null, null], $seen);
	}//end testIndexPassesTheSearchTermIntoTheCriteria()

	/**
	 * GET /api/flow-tasks/{uuid}: 404 for the invisible, 200 for the visible.
	 *
	 * @return void
	 */
	public function testShowIs404ForAnInvisibleTaskAnd200ForAVisibleOne(): void {
		$this->tasks->method('get')->willReturn($this->task());
		$this->authorization->method('mayRead')->willReturnOnConsecutiveCalls(false, true);

		$hidden = $this->controller->show(uuid: 't-1');
		$this->assertSame(Http::STATUS_NOT_FOUND, $hidden->getStatus());
		$this->assertSame(['error' => 'No such task'], $hidden->getData());

		$shown = $this->controller->show(uuid: 't-1');
		$this->assertSame(Http::STATUS_OK, $shown->getStatus());
		$this->assertSame('t-1', $shown->getData()['uuid']);
	}//end testShowIs404ForAnInvisibleTaskAnd200ForAVisibleOne()

	/**
	 * GET /api/flow-tasks/{uuid} carries the task's subject context, as an
	 * inbox row does, so a task page can name its case ("bij zaak 2026-0074").
	 *
	 * @return void
	 */
	public function testShowCarriesTheSubjectContext(): void {
		$this->tasks->method('get')->willReturn($this->task());
		$this->authorization->method('mayRead')->willReturn(true);
		$inbox = $this->createMock(TaskInboxService::class);
		$inbox->expects($this->never())->method('row');
		$inbox->expects($this->once())->method('enrich')->willReturn(
			['uuid' => 't-1', 'subject' => ['uuid' => 'case-1', 'title' => 'Bezwaar parkeerboete Havenstraat', 'identifier' => '2026-0074']]
		);
		$controller = TaskControllerFactory::create(
			appName: 'openregister',
			request: $this->createMock(IRequest::class),
			tasks: $this->tasks,
			inbox: $inbox,
			authorization: $this->authorization,
			temporal: new TaskTemporalProjection(),
			userSession: $this->createMock(IUserSession::class),
			forms: $this->createMock(TaskFormResolver::class),
			completion: $this->completion
		);

		$data = $controller->show(uuid: 't-1')->getData();

		$this->assertSame('2026-0074', $data['subject']['identifier']);
	}//end testShowCarriesTheSubjectContext()

	/**
	 * GET /api/flow-tasks/{uuid} carries the resolved form and the checklist
	 * rule, so the completion surface needs no second round-trip.
	 *
	 * @return void
	 */
	public function testShowCarriesTheResolvedForm(): void {
		$this->tasks->method('get')->willReturn($this->task());
		$this->authorization->method('mayRead')->willReturn(true);
		$forms = $this->createMock(TaskFormResolver::class);
		$forms->expects($this->once())->method('describe')->willReturn(
			[
				'form' => ['kind' => 'fields', 'state' => 'ready', 'fields' => [['field' => 'reason', 'required' => true, 'order' => 0, 'renderable' => true, 'reason' => null]]],
				'requireChecklist' => true,
			]
		);
		$controller = TaskControllerFactory::create(
			appName: 'openregister',
			request: $this->createMock(IRequest::class),
			tasks: $this->tasks,
			inbox: $this->inbox,
			authorization: $this->authorization,
			temporal: new TaskTemporalProjection(),
			userSession: $this->createMock(IUserSession::class),
			forms: $forms,
			completion: $this->completion
		);

		$data = $controller->show(uuid: 't-1')->getData();

		$this->assertSame('t-1', $data['uuid']);
		$this->assertSame('fields', $data['form']['kind']);
		$this->assertTrue($data['form']['fields'][0]['required']);
		$this->assertTrue($data['requireChecklist']);
	}//end testShowCarriesTheResolvedForm()

	/**
	 * POST complete passes the `data` object through to the form-aware completion.
	 *
	 * @return void
	 */
	public function testCompletePassesTheFieldValuesThrough(): void {
		$this->completion->expects($this->once())->method('complete')
			->with(new FormCompletionRequest(uuid: 't-1', answer: new TaskAnswer(outcome: 'rejected', comment: 'late'), data: ['reason' => 'late']), 'alice')
			->willReturn($this->task());

		$response = $this->controller->complete(uuid: 't-1', outcome: 'rejected', comment: 'late', data: ['reason' => 'late']);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
	}//end testCompletePassesTheFieldValuesThrough()

	/**
	 * A `data` that is not an object is a 400 before any service is reached.
	 *
	 * @return void
	 */
	public function testANonObjectDataIs400(): void {
		$this->completion->expects($this->never())->method('complete');

		$response = $this->controller->complete(uuid: 't-1', outcome: 'approved', data: 'late');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertStringContainsString('"data"', $response->getData()['error']);
	}//end testANonObjectDataIs400()

	/**
	 * A refused form payload is a 400 carrying the fields and the kind,
	 * machine-readably, next to the message.
	 *
	 * @return void
	 */
	public function testAFormRefusalIs400WithFieldsAndKind(): void {
		$this->completion->method('complete')->willThrowException(
			new TaskFormRefusedException(
				message: 'Transition "complete" is missing required input field(s): "reason".',
				kind: TaskFormRefusedException::KIND_MISSING,
				fields: ['reason']
			)
		);

		$response = $this->controller->complete(uuid: 't-1', outcome: 'approved', data: []);

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(['reason'], $response->getData()['fields']);
		$this->assertSame('missing', $response->getData()['kind']);
		$this->assertStringContainsString('reason', $response->getData()['error']);
	}//end testAFormRefusalIs400WithFieldsAndKind()

	/**
	 * A write the subject refused is a 422: not malformed, not completed.
	 *
	 * @return void
	 */
	public function testASubjectWriteRefusalIs422(): void {
		$this->completion->method('complete')->willThrowException(
			new TaskSubjectWriteRefusedException('reason must be one of: late, incomplete')
		);

		$response = $this->controller->complete(uuid: 't-1', outcome: 'approved', data: ['reason' => 'other']);

		$this->assertSame(Http::STATUS_UNPROCESSABLE_ENTITY, $response->getStatus());
		$this->assertStringContainsString('reason must be', $response->getData()['error']);
	}//end testASubjectWriteRefusalIs422()

	/**
	 * A delegation to someone without the task's mandate is a 422 naming the
	 * verb and the delegate.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-tasks-delegation-and-substitution/specs/flow-tasks/spec.md#requirement-a-delegate-must-hold-the-tasks-mandate
	 */
	public function testAMandateRefusalIs422NamingVerbAndDelegate(): void {
		$this->tasks->method('delegate')->willThrowException(new TaskMandateRefusedException(verb: 'decide', uid: 'bram'));

		$response = $this->controller->delegate(uuid: 't-1', delegate: 'bram', mandate: 'Volmacht');

		$this->assertSame(Http::STATUS_UNPROCESSABLE_ENTITY, $response->getStatus());
		$this->assertStringContainsString("'decide'", $response->getData()['error']);
		$this->assertStringContainsString("'bram'", $response->getData()['error']);
	}//end testAMandateRefusalIs422NamingVerbAndDelegate()

	/**
	 * A task on an object the creator cannot read is a 404 in the object endpoint's words, never a 201.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-task-may-only-be-created-on-an-object-its-creator-may-read
	 */
	public function testACreateOnAnUnreadableSubjectIs404(): void {
		$this->tasks->method('create')->willThrowException(new \OCA\OpenRegister\Exception\TaskSubjectNotFoundException('Object not found'));

		$response = $this->controller->create();

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		$this->assertSame(['error' => 'Object not found'], $response->getData());
	}//end testACreateOnAnUnreadableSubjectIs404()

	/**
	 * GET /api/flow-tasks/{uuid}: an absent uuid reads exactly like an
	 * invisible one.
	 *
	 * @return void
	 */
	public function testShowIs404ForAnAbsentTask(): void {
		$this->tasks->method('get')->willThrowException(new DoesNotExistException('nope'));

		$response = $this->controller->show(uuid: 'ghost');

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		$this->assertSame(['error' => 'No such task'], $response->getData());
	}//end testShowIs404ForAnAbsentTask()

	/**
	 * GET /api/flow-tasks/{uuid}/audit: the trail, visibility-checked.
	 *
	 * @return void
	 */
	public function testAuditReturnsTheTrailForAVisibleTask(): void {
		$this->tasks->method('get')->willReturn($this->task());
		$this->authorization->method('mayRead')->willReturn(true);
		$this->tasks->expects($this->once())->method('auditTrail')->willReturn([]);

		$response = $this->controller->audit(uuid: 't-1');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['results' => []], $response->getData());
	}//end testAuditReturnsTheTrailForAVisibleTask()

	/**
	 * POST /api/flow-tasks: 201 with the row; the body is passed without the
	 * route bookkeeping.
	 *
	 * @return void
	 */
	public function testCreateReturns201WithTheRow(): void {
		$this->tasks->expects($this->once())->method('create')->willReturnCallback(
			function (array $data, ?string $actor): Task {
				$this->assertSame(['title' => 'x'], $data);
				$this->assertSame('alice', $actor);

				return $this->task();
			}
		);

		$response = $this->controller->create();

		$this->assertSame(Http::STATUS_CREATED, $response->getStatus());
		$this->assertTrue($response->getData()['row']);
	}//end testCreateReturns201WithTheRow()

	/**
	 * A refused value is a 400 naming it.
	 *
	 * @return void
	 */
	public function testValidationIs400(): void {
		$this->tasks->method('create')->willThrowException(new TaskValidationException("Priority 'normaal' is refused."));

		$response = $this->controller->create();

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertStringContainsString('normaal', $response->getData()['error']);
	}//end testValidationIs400()

	/**
	 * A DENIED VERB IS 404 FOR A CALLER WHO MAY NOT READ THE TASK: a
	 * stranger probing complete learns nothing, not even that the uuid exists.
	 *
	 * @return void
	 */
	public function testADeniedVerbIs404WhenTheCallerMayNotReadTheTask(): void {
		$this->completion->method('complete')->willThrowException(new TaskAccessDeniedException('denied'));
		$this->tasks->method('get')->willReturn($this->task());
		$this->authorization->method('mayRead')->willReturn(false);

		$response = $this->controller->complete(uuid: 't-1', outcome: 'approved');

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		$this->assertSame(['error' => 'No such task'], $response->getData());
	}//end testADeniedVerbIs404WhenTheCallerMayNotReadTheTask()

	/**
	 * A denied verb is 403 for a caller who MAY read the task (a watcher
	 * trying to act): the denial reason is theirs to see.
	 *
	 * @return void
	 */
	public function testADeniedVerbIs403WhenTheCallerMayReadTheTask(): void {
		$this->completion->method('complete')->willThrowException(new TaskAccessDeniedException("Verb 'complete' denied: only the current assignee may perform it."));
		$this->tasks->method('get')->willReturn($this->task());
		$this->authorization->method('mayRead')->willReturn(true);

		$response = $this->controller->complete(uuid: 't-1', outcome: 'approved');

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		$this->assertStringContainsString('assignee', $response->getData()['error']);
	}//end testADeniedVerbIs403WhenTheCallerMayReadTheTask()

	/**
	 * PATCH /api/flow-tasks/{uuid}: the body goes to the service as the
	 * changes, without the route bookkeeping, and the row comes back.
	 *
	 * @return void
	 */
	public function testEditPassesTheBodyAsTheChanges(): void {
		$this->tasks->expects($this->once())->method('edit')
			->with(new TaskActorRef(uuid: 't-1', actor: 'alice'), ['title' => 'x'])
			->willReturn($this->task());

		$response = $this->controller->edit(uuid: 't-1');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['uuid' => 't-1', 'row' => true], $response->getData());
	}//end testEditPassesTheBodyAsTheChanges()

	/**
	 * An edit by someone who may read the task but not work it is 403, and
	 * one that cannot be stored is 400.
	 *
	 * @return void
	 */
	public function testARefusedEditIs403AndAnInvalidOne400(): void {
		$this->tasks->method('get')->willReturn($this->task());
		$this->authorization->method('mayRead')->willReturn(true);
		$this->tasks->method('edit')->willReturnOnConsecutiveCalls(
			$this->throwException(new TaskAccessDeniedException("Verb 'edit' denied: not a member of the task's candidate pool.")),
			$this->throwException(new TaskValidationException("Field 'title' may not be emptied."))
		);

		$this->assertSame(Http::STATUS_FORBIDDEN, $this->controller->edit(uuid: 't-1')->getStatus());
		$this->assertSame(Http::STATUS_BAD_REQUEST, $this->controller->edit(uuid: 't-1')->getStatus());
	}//end testARefusedEditIs403AndAnInvalidOne400()

	/**
	 * A conflict is 409 carrying the message (the current state, per spec).
	 *
	 * @return void
	 */
	public function testAConflictIs409(): void {
		$this->tasks->method('claim')->willThrowException(new TaskConflictException("already in terminal state 'completed'"));

		$response = $this->controller->claim(uuid: 't-1');

		$this->assertSame(Http::STATUS_CONFLICT, $response->getStatus());
		$this->assertStringContainsString('completed', $response->getData()['error']);
	}//end testAConflictIs409()

	/**
	 * AN UNEXPECTED FAILURE IS A GENERIC 500: the exception text (which for
	 * a database failure carries SQL and parameters) goes to the log, never
	 * to the wire.
	 *
	 * @return void
	 */
	public function testAnUnexpectedFailureIsAGeneric500ThatIsLogged(): void {
		$this->tasks->method('cancel')->willThrowException(
			new RuntimeException("SQLSTATE[42P01]: relation \"oc_openregister_tasks\" does not exist: UPDATE ... WHERE id = 7")
		);
		$this->logger->expects($this->once())->method('error')->with(
			$this->stringContains('SQLSTATE'),
			$this->arrayHasKey('exception')
		);

		$response = $this->controller->cancel(uuid: 't-1', reason: 'x');

		$this->assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
		$this->assertStringNotContainsString('SQLSTATE', $response->getData()['error']);
		$this->assertStringNotContainsString('UPDATE', $response->getData()['error']);
	}//end testAnUnexpectedFailureIsAGeneric500ThatIsLogged()

	/**
	 * Every lifecycle verb route reaches its service verb and answers 200
	 * with the row: the wire contract of the eleven verb endpoints.
	 *
	 * @return void
	 */
	public function testEveryVerbRouteReachesItsServiceVerb(): void {
		foreach (['offer', 'claim', 'unclaim', 'assign', 'reassign', 'delegate', 'resolve', 'cancel', 'checkChecklistItem'] as $verb) {
			$this->tasks->expects($this->once())->method($verb)->willReturn($this->task());
		}

		// Complete goes through the form-aware completion, which owns the
		// write-then-complete order and delegates the verb to the service.
		$this->completion->expects($this->once())->method('complete')->willReturn($this->task());

		$responses = [
			$this->controller->offer(uuid: 't-1'),
			$this->controller->claim(uuid: 't-1'),
			$this->controller->unclaim(uuid: 't-1'),
			$this->controller->assign(uuid: 't-1', assignee: 'bob'),
			$this->controller->reassign(uuid: 't-1', assignee: 'carol'),
			$this->controller->delegate(uuid: 't-1', delegate: 'dora', mandate: 'Volmacht'),
			$this->controller->resolve(uuid: 't-1', resultText: 'ok'),
			$this->controller->complete(uuid: 't-1', outcome: 'approved'),
			$this->controller->cancel(uuid: 't-1', reason: 'moot'),
			$this->controller->checkItem(uuid: 't-1', itemId: 'c1', checked: 'false'),
		];

		foreach ($responses as $response) {
			$this->assertSame(Http::STATUS_OK, $response->getStatus());
			$this->assertSame('t-1', $response->getData()['uuid']);
		}
	}//end testEveryVerbRouteReachesItsServiceVerb()

	/**
	 * Every inbox filter reaches the criteria: states split on commas,
	 * isTerminal and overdue parse as booleans, priority and object pass
	 * through, and the overdue clock instant is set only when asked.
	 *
	 * @return void
	 */
	public function testIndexPassesEveryFilterIntoTheCriteria(): void {
		// Anchored on objectUuid: a record's task list, so its rows carry each task's form.
		$this->inbox->expects($this->once())->method('inboxWithForms')->willReturnCallback(
			function (TaskInboxCriteria $criteria): array {
				$this->assertSame(TaskInboxCriteria::SCOPE_POOLED, $criteria->scope);
				$this->assertSame(['active', 'enabled'], $criteria->states);
				$this->assertFalse($criteria->isTerminal);
				$this->assertSame('high', $criteria->priority);
				$this->assertSame('obj-1', $criteria->objectUuid);
				$this->assertNotNull($criteria->overdueAt);
				$this->assertSame(TaskInboxCriteria::SORT_PRIORITY, $criteria->sort);
				$this->assertFalse($criteria->sortDescending);

				return ['results' => [], 'total' => 0, 'limit' => 25, 'offset' => 0];
			}
		);

		$response = $this->listInbox(params: ['scope' => TaskInboxCriteria::SCOPE_POOLED, 'state' => 'active, enabled,', 'isTerminal' => 'false', 'priority' => 'high', 'objectUuid' => 'obj-1', 'overdue' => 'true', 'sort' => 'priority']);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
	}//end testIndexPassesEveryFilterIntoTheCriteria()

	/**
	 * A due WINDOW reaches the criteria as two instants.
	 *
	 * `overdue` cannot express one: it is open-ended in the past by design,
	 * and "due this week" needs both ends. Dossiq's task lenses need exactly
	 * this, and without it that lens has no server-side answer.
	 *
	 * @return void
	 */
	public function testIndexPassesADueWindowIntoTheCriteria(): void {
		$this->inbox->expects($this->once())->method('inbox')->willReturnCallback(
			function (TaskInboxCriteria $criteria): array {
				$this->assertNotNull($criteria->dueAfter);
				$this->assertNotNull($criteria->dueBefore);
				$this->assertSame('2026-09-01', $criteria->dueAfter->format('Y-m-d'));
				$this->assertSame('2026-09-08', $criteria->dueBefore->format('Y-m-d'));
				// A window is not the overdue filter, and asking for one must
				// not quietly switch on the other.
				$this->assertNull($criteria->overdueAt);

				return ['results' => [], 'total' => 0, 'limit' => 25, 'offset' => 0];
			}
		);

		$response = $this->listInbox(params: ['dueAfter' => '2026-09-01T00:00:00+00:00', 'dueBefore' => '2026-09-08T00:00:00+00:00']);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
	}//end testIndexPassesADueWindowIntoTheCriteria()

	/**
	 * 🔴 An UNPARSEABLE instant is refused, not dropped.
	 *
	 * A dropped date filter WIDENS the result set, and a task list quietly
	 * showing more than was asked for is the failure this endpoint's scope
	 * rules exist to prevent. Refusing is the only safe direction.
	 *
	 * @return void
	 */
	public function testIndexRefusesAnUnparseableDueInstant(): void {
		$this->inbox->expects($this->never())->method('inbox');

		$response = $this->listInbox(params: ['dueBefore' => 'next tuesday-ish']);

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
	}//end testIndexRefusesAnUnparseableDueInstant()

	/**
	 * With no window asked for, the criteria carry none.
	 *
	 * @return void
	 */
	public function testIndexWithoutADueWindowCarriesNone(): void {
		$this->inbox->expects($this->once())->method('inbox')->willReturnCallback(
			function (TaskInboxCriteria $criteria): array {
				$this->assertNull($criteria->dueAfter);
				$this->assertNull($criteria->dueBefore);

				return ['results' => [], 'total' => 0, 'limit' => 25, 'offset' => 0];
			}
		);

		$this->listInbox(params: []);
	}//end testIndexWithoutADueWindowCarriesNone()

	/**
	 * `includeBlocked=true` reaches the criteria; without it blocked tasks stay out.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-task-may-wait-on-another-task-and-waits-out-of-sight
	 */
	public function testIndexPassesIncludeBlockedIntoTheCriteria(): void {
		$seen = [];
		$this->inbox->expects($this->exactly(2))->method('inbox')->willReturnCallback(
			function (TaskInboxCriteria $criteria) use (&$seen): array {
				$seen[] = $criteria->includeBlocked;

				return ['results' => [], 'total' => 0, 'limit' => 25, 'offset' => 0];
			}
		);

		$this->listInbox(params: ['includeBlocked' => 'true']);
		$this->listInbox(params: []);

		$this->assertSame([true, false], $seen);
	}//end testIndexPassesIncludeBlockedIntoTheCriteria()

	/**
	 * With overdue unset the criteria carry no clock instant.
	 *
	 * @return void
	 */
	public function testIndexWithoutOverdueCarriesNoClock(): void {
		$this->inbox->expects($this->once())->method('inbox')->willReturnCallback(
			function (TaskInboxCriteria $criteria): array {
				$this->assertNull($criteria->overdueAt);
				$this->assertNull($criteria->isTerminal);

				return ['results' => [], 'total' => 0, 'limit' => 25, 'offset' => 0];
			}
		);

		$this->listInbox(params: ['overdue' => 'false']);
	}//end testIndexWithoutOverdueCarriesNoClock()

	/**
	 * The audit route answers 404 for absent AND for invisible tasks.
	 *
	 * @return void
	 */
	public function testAuditIs404ForAbsentAndInvisibleTasks(): void {
		$this->tasks->method('get')->willReturnOnConsecutiveCalls(
			$this->throwException(new DoesNotExistException('nope')),
			$this->task()
		);
		$this->authorization->method('mayRead')->willReturn(false);

		$this->assertSame(Http::STATUS_NOT_FOUND, $this->controller->audit(uuid: 'ghost')->getStatus());
		$this->assertSame(Http::STATUS_NOT_FOUND, $this->controller->audit(uuid: 't-1')->getStatus());
	}//end testAuditIs404ForAbsentAndInvisibleTasks()

	/**
	 * checkItem reads its flag as a boolean from whatever the route passed.
	 *
	 * @return void
	 */
	public function testCheckItemParsesItsFlag(): void {
		$seen = [];
		$this->tasks->method('checkChecklistItem')->willReturnCallback(
			function (TaskActorRef $ref, ChecklistTick $tick) use (&$seen): Task {
				$seen[] = $tick->checked;

				return $this->task();
			}
		);

		$this->controller->checkItem(uuid: 't-1', itemId: 'c1', checked: 'false');
		$this->controller->checkItem(uuid: 't-1', itemId: 'c1', checked: '1');
		$this->controller->checkItem(uuid: 't-1', itemId: 'c1');

		$this->assertSame([false, true, true], $seen);
	}//end testCheckItemParsesItsFlag()

	/**
	 * A verb refused for an ABSENT task is 404 (DoesNotExist from the service).
	 *
	 * @return void
	 */
	public function testAVerbOnAnAbsentTaskIs404(): void {
		$this->tasks->method('unclaim')->willThrowException(new DoesNotExistException('nope'));

		$response = $this->controller->unclaim(uuid: 'ghost');

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
	}//end testAVerbOnAnAbsentTaskIs404()

	/**
	 * A failing group backend scopes: no groups, not admin, and the request
	 * still answers.
	 *
	 * @return void
	 */
	public function testAFailingGroupBackendScopesRatherThanWidens(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('getUserGroupIds')->willThrowException(new RuntimeException('ldap down'));
		$groups->method('isAdmin')->willThrowException(new RuntimeException('ldap down'));
		$this->inbox->expects($this->once())->method('inbox')->willReturnCallback(
			function (TaskInboxCriteria $criteria): array {
				$this->assertSame([], $criteria->groupIds);
				$this->assertFalse($criteria->isAdmin);

				return ['results' => [], 'total' => 0, 'limit' => 25, 'offset' => 0];
			}
		);
		$controller = TaskControllerFactory::create(
			appName: 'openregister',
			request: $this->createMock(IRequest::class),
			tasks: $this->tasks,
			inbox: $this->inbox,
			authorization: $this->authorization,
			temporal: new TaskTemporalProjection(),
			userSession: $session,
			forms: $this->forms,
			completion: $this->completion,
			logger: $this->logger,
			groupManager: $groups
		);

		$this->assertSame(Http::STATUS_OK, $controller->index()->getStatus());
	}//end testAFailingGroupBackendScopesRatherThanWidens()

	/**
	 * A denied verb on a task that can no longer be read back is 404: fail closed.
	 *
	 * @return void
	 */
	public function testADeniedVerbIs404WhenTheTaskCannotBeReadBack(): void {
		$this->completion->method('complete')->willThrowException(new TaskAccessDeniedException('denied'));
		$this->tasks->method('get')->willThrowException(new RuntimeException('store down'));
		$this->authorization->expects($this->never())->method('mayRead');

		$response = $this->controller->complete(uuid: 't-1', outcome: 'approved');

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		$this->assertSame(['error' => 'No such task'], $response->getData());
	}//end testADeniedVerbIs404WhenTheTaskCannotBeReadBack()

	/**
	 * Without a group backend the inbox is scoped to the caller alone: no groups, not admin.
	 *
	 * @return void
	 */
	public function testWithoutAGroupBackendTheInboxHasNoGroupsAndNoAdmin(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$this->inbox->expects($this->once())->method('inbox')->willReturnCallback(
			function (TaskInboxCriteria $criteria): array {
				$this->assertSame([], $criteria->groupIds);
				$this->assertFalse($criteria->isAdmin);

				return ['results' => [], 'total' => 0, 'limit' => 25, 'offset' => 0];
			}
		);
		$controller = TaskControllerFactory::create(
			appName: 'openregister',
			request: $this->createMock(IRequest::class),
			tasks: $this->tasks,
			inbox: $this->inbox,
			authorization: $this->authorization,
			temporal: new TaskTemporalProjection(),
			userSession: $session,
			forms: $this->forms,
			completion: $this->completion,
			logger: $this->logger,
			groupManager: null
		);

		$this->assertSame(Http::STATUS_OK, $controller->index()->getStatus());
	}//end testWithoutAGroupBackendTheInboxHasNoGroupsAndNoAdmin()

	/**
	 * Without a session the inbox is 401, not an empty 200.
	 *
	 * @return void
	 */
	public function testIndexWithoutASessionIs401(): void {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(null);
		$controller = TaskControllerFactory::create(
			appName: 'openregister',
			request: $this->createMock(IRequest::class),
			tasks: $this->tasks,
			inbox: $this->inbox,
			authorization: $this->authorization,
			temporal: new TaskTemporalProjection(),
			userSession: $session,
			forms: $this->forms,
			completion: $this->completion
		);

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $controller->index()->getStatus());
	}//end testIndexWithoutASessionIs401()

	/**
	 * GET /flow-tasks/{uuid} serves the SPA shell, never a hash redirect.
	 *
	 * The router runs in history mode, so a redirect to `/#/flow-tasks/…`
	 * rendered the dashboard and silently swallowed every notification
	 * button and VTODO URL. The shell answer is what lets the manifest's
	 * `flow-task-detail` page resolve the path; the visibility-checked
	 * read stays with show(), so the shell itself may be identical for
	 * every uuid.
	 *
	 * @return void
	 */
	public function testOpenServesTheSpaShell(): void {
		$response = $this->controller->open('t-1');

		$this->assertInstanceOf(TemplateResponse::class, $response);
		$this->assertSame('index', $response->getTemplateName());
		// The SPA calls only this instance's own API from this page.
		$policy = $response->getContentSecurityPolicy();
		$this->assertNotNull($policy);
		$this->assertSame("'self'", UiControllerTest::connectSources(policy: $policy->buildPolicy()));
	}//end testOpenServesTheSpaShell()
}//end class
