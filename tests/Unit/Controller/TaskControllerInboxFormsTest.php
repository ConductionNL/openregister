<?php

/**
 * Which listings of GET /api/flow-tasks carry each task's form.
 *
 * A listing anchored on a record (`objectUuid`) or a run (`runUuid`) is the
 * list a record's tasks tab works in place, so it asks the inbox for rows with
 * their form, described by the SAME resolver the single read uses. The open
 * inbox is not anchored and keeps the plain rows.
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

use OCA\OpenRegister\Controller\TaskController;
use OCA\OpenRegister\Db\TaskInboxCriteria;
use OCA\OpenRegister\Service\Task\TaskAuthorizationService;
use OCA\OpenRegister\Service\Task\TaskFormCompletion;
use OCA\OpenRegister\Service\Task\TaskFormResolver;
use OCA\OpenRegister\Service\Task\TaskFormResolverInterface;
use OCA\OpenRegister\Service\Task\TaskInboxPage;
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
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The anchored listing asks for forms; the open inbox does not.
 *
 * @spec openspec/specs/flow-task-forms/spec.md#requirement-the-rendered-form-carries-the-declarations-required-flags-and-order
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
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskInboxPage::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskTemporalProjection::class)]
final class TaskControllerInboxFormsTest extends TestCase {

	/**
	 * The inbox, mocked.
	 *
	 * @var TaskInboxService&MockObject
	 */
	private TaskInboxService&MockObject $inbox;

	/**
	 * The form resolver the controller holds, mocked.
	 *
	 * @var TaskFormResolver&MockObject
	 */
	private TaskFormResolver&MockObject $forms;

	/**
	 * A controller for alice with these query parameters.
	 *
	 * @param array<string, mixed> $params The query parameters.
	 *
	 * @return TaskController The controller.
	 */
	private function controller(array $params): TaskController {
		$this->inbox = $this->createMock(TaskInboxService::class);
		$this->forms = $this->createMock(TaskFormResolver::class);
		$request     = $this->createMock(IRequest::class);
		$request->method('getParams')->willReturn($params);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('getUserGroupIds')->willReturn([]);

		return TaskControllerFactory::create(
			appName: 'openregister',
			request: $request,
			tasks: $this->createMock(TaskService::class),
			inbox: $this->inbox,
			authorization: $this->createMock(TaskAuthorizationService::class),
			temporal: new TaskTemporalProjection(),
			userSession: $session,
			forms: $this->forms,
			completion: $this->createMock(TaskFormCompletion::class),
			logger: $this->createMock(LoggerInterface::class),
			groupManager: $groups
		);
	}//end controller()

	/**
	 * The anchors that make a listing a record's or a run's task list.
	 *
	 * @return array<string, array{0: array<string, string>, 1: string|null, 2: string|null}>
	 */
	public static function anchors(): array {
		return [
			'a record' => [['objectUuid' => 'case-1'], 'case-1', null],
			'a run' => [['runUuid' => ' run-1 '], null, 'run-1'],
		];
	}//end anchors()

	/**
	 * An anchored listing asks for rows with their form, handing the inbox
	 * the controller's own resolver, and answers what the inbox answered.
	 *
	 * @param array<string, string> $params     The anchor parameter.
	 * @param string|null           $objectUuid The record anchor the criteria must carry.
	 * @param string|null           $runUuid    The run anchor the criteria must carry.
	 *
	 * @return void
	 */
	#[DataProvider('anchors')]
	public function testAnAnchoredListingCarriesEachTasksForm(array $params, ?string $objectUuid, ?string $runUuid): void {
		$controller = $this->controller(params: $params);
		$row        = ['uuid' => 't-1', 'form' => ['kind' => 'fields', 'fields' => [['field' => 'description', 'required' => true]]]];
		$this->inbox->expects($this->never())->method('inbox');
		$this->inbox->expects($this->once())->method('inboxWithForms')->willReturnCallback(
			function (TaskInboxCriteria $criteria, TaskInboxPage $page, TaskFormResolverInterface $forms) use ($row, $objectUuid, $runUuid): array {
				$this->assertSame($this->forms, $forms);
				$this->assertSame($objectUuid, $criteria->objectUuid);
				$this->assertSame($runUuid, $criteria->runUuid);

				return ['results' => [$row], 'total' => 1, 'limit' => $page->limit, 'offset' => $page->offset];
			}
		);

		$response = $controller->index();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame([$row], $response->getData()['results']);
	}//end testAnAnchoredListingCarriesEachTasksForm()

	/**
	 * The open inbox, and a blank anchor, list the plain rows: a form per
	 * row there would read every row's run and graph for a list whose rows
	 * open the task instead.
	 *
	 * @return void
	 */
	public function testTheOpenInboxAndABlankAnchorListThePlainRows(): void {
		foreach ([[], ['objectUuid' => '  ', 'runUuid' => '']] as $params) {
			$controller = $this->controller(params: $params);
			$this->inbox->expects($this->never())->method('inboxWithForms');
			$this->inbox->expects($this->once())->method('inbox')->willReturn(['results' => [], 'total' => 0, 'limit' => 25, 'offset' => 0]);

			$this->assertSame(Http::STATUS_OK, $controller->index()->getStatus());
		}
	}//end testTheOpenInboxAndABlankAnchorListThePlainRows()
}//end class
