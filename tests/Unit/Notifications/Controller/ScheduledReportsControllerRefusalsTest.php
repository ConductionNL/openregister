<?php

/**
 * ScheduledReportsControllerRefusalsTest
 *
 * The paths of `ScheduledReportsController` no other test entered: every
 * endpoint refusing an anonymous caller with 401 before the service is asked,
 * a connection-health report refused to a non-administrator, unexpected
 * failures answering a fixed 500 and being logged, the update and delete
 * refusals the service raises, and the request's `_`-prefixed routing
 * parameters never reaching the stored fields.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Notifications\Controller
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Controller;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable Squiz.Commenting.VariableComment.Missing -- PHPUnit fixture properties are named by their type.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\Support\ControllerSession;
use OCA\OpenRegister\Kernel\Contracts\ReportCaller;
use OCA\OpenRegister\Kernel\Contracts\ScheduledReportsInterface;
use OCA\OpenRegister\Kernel\Contracts\ScheduledReportUpdate;
use OCA\OpenRegister\Notifications\Controller\ScheduledReportsController;
use OCA\OpenRegister\Notifications\Controller\Support\ScheduledReportsControllerServices;
use OCA\OpenRegister\Notifications\Db\ScheduledReport;
use OCA\OpenRegister\Service\Connection\ConnectionReportForbiddenException;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\BackgroundJob\IJobList;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * ScheduledReportsControllerRefusalsTest.
 *
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)
 */
class ScheduledReportsControllerRefusalsTest extends TestCase {
	private ScheduledReportsController $controller;
	private ScheduledReportsInterface&MockObject $service;
	private IJobList&MockObject $jobList;
	private IUserSession&MockObject $userSession;
	private IGroupManager&MockObject $groupManager;
	private IRequest&MockObject $request;
	private LoggerInterface&MockObject $logger;
	private ?IUser $currentUser = null;
	private bool $currentUserIsAdmin = false;

	protected function setUp(): void {
		parent::setUp();

		$this->service = $this->createMock(ScheduledReportsInterface::class);
		$this->jobList = $this->createMock(IJobList::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$this->groupManager = $this->createMock(IGroupManager::class);
		$this->request = $this->createMock(IRequest::class);
		$this->logger = $this->createMock(LoggerInterface::class);

		$this->userSession->method('getUser')->willReturnCallback(fn () => $this->currentUser);
		$this->groupManager->method('isAdmin')->willReturnCallback(fn () => $this->currentUserIsAdmin);

		$this->controller = new ScheduledReportsController(
			$this->request,
			new ScheduledReportsControllerServices(
				service: $this->service,
				jobList: $this->jobList,
				session: new ControllerSession(
					userSession: $this->userSession,
					groupManager: $this->groupManager,
					logger: $this->logger
				)
			)
		);
	}

	private function signIn(string $uid, bool $isAdmin): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$this->currentUser = $user;
		$this->currentUserIsAdmin = $isAdmin;
	}

	private function report(int $id): ScheduledReport {
		$report = new ScheduledReport();
		$report->setId($id);
		$report->setOwner('alice');
		$report->setName('Weekly cases');

		return $report;
	}

	/**
	 * Every endpoint, called the way its route calls it.
	 *
	 * @return array<string, array{0: string, 1: list<int>}>
	 */
	public static function endpoints(): array {
		return [
			'index'   => ['index', []],
			'show'    => ['show', [7]],
			'create'  => ['create', []],
			'update'  => ['update', [7]],
			'destroy' => ['destroy', [7]],
			'run now' => ['runNow', [7]],
		];
	}

	#[DataProvider('endpoints')]
	public function testAnAnonymousCallerIsRefusedBeforeAnythingIsRead(string $endpoint, array $arguments): void {
		$this->currentUser = null;
		$this->service->expects($this->never())->method($this->anything());
		$this->jobList->expects($this->never())->method('add');
		$this->groupManager->expects($this->never())->method('isAdmin');

		$response = $this->controller->{$endpoint}(...$arguments);

		$this->assertSame(401, $response->getStatus());
		$this->assertSame(['error' => 'Authentication required'], $response->getData());
	}

	public function testANonAdministratorMayNotCreateAConnectionReport(): void {
		$this->signIn('alice', false);
		$this->request->method('getParams')->willReturn(['kind' => ScheduledReport::KIND_CONNECTION_HEALTH, 'name' => 'Links']);
		$this->service->expects($this->never())->method('create');

		$response = $this->controller->create();

		$this->assertSame(403, $response->getStatus());
		$this->assertSame(['error' => (new ConnectionReportForbiddenException())->getMessage()], $response->getData());
	}

	public function testAnAdministratorCreatesAConnectionReportWithoutTheRoutingParameters(): void {
		$this->signIn('root', true);
		$this->request->method('getParams')->willReturn(
			['kind' => ScheduledReport::KIND_CONNECTION_HEALTH, 'name' => 'Links', '_route' => 'x', '_csrf' => 'y']
		);
		$this->service->expects($this->once())->method('create')
			->with(['kind' => ScheduledReport::KIND_CONNECTION_HEALTH, 'name' => 'Links'], 'root')
			->willReturn($this->report(3));

		$response = $this->controller->create();

		$this->assertSame(201, $response->getStatus());
		$this->assertSame(3, $response->getData()['id']);
	}

	public function testAnUnexpectedCreateFailureAnswersAFixedFiveHundredAndIsLogged(): void {
		$this->signIn('alice', false);
		$this->request->method('getParams')->willReturn(['name' => 'Weekly']);
		$this->service->method('create')->willThrowException(new RuntimeException('SQLSTATE secret_table'));
		$this->logger->expects($this->once())->method('error')
			->with($this->stringContains('Error creating scheduled report: SQLSTATE secret_table'), $this->anything());

		$response = $this->controller->create();

		$this->assertSame(500, $response->getStatus());
		$this->assertSame(['error' => 'Failed to create scheduled report'], $response->getData());
	}

	public function testAnUpdateCarriesTheCallerAndTheFieldsWithoutRoutingParameters(): void {
		$this->signIn('root', true);
		$this->request->method('getParams')->willReturn(['name' => 'Renamed', '_route' => 'x']);
		$this->service->expects($this->once())->method('applyUpdate')
			->with($this->callback(
				static fn (ScheduledReportUpdate $update): bool => $update->id === 7
					&& $update->data === ['name' => 'Renamed']
					&& $update->caller->uid === 'root'
					&& $update->caller->isAdmin === true
			))
			->willReturn($this->report(7));

		$response = $this->controller->update(7);

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(7, $response->getData()['id']);
	}

	/**
	 * What the service may raise on an update, and the answer it becomes.
	 *
	 * @return array<string, array{0: Throwable, 1: int, 2: array<string, string>}>
	 */
	public static function updateFailures(): array {
		return [
			'missing'                     => [new DoesNotExistException('gone'), 404, ['error' => 'Scheduled report not found']],
			'not the caller\'s'           => [new RuntimeException('not yours'), 404, ['error' => 'Scheduled report not found']],
			'connection report forbidden' => [new ConnectionReportForbiddenException(), 403, ['error' => 'Only administrators can create or change a connection report.']],
			'unexpected'                  => [new \Error('boom'), 500, ['error' => 'Failed to update scheduled report']],
		];
	}

	#[DataProvider('updateFailures')]
	public function testAnUpdateRefusalBecomesItsAnswer(Throwable $failure, int $status, array $body): void {
		$this->signIn('alice', false);
		$this->request->method('getParams')->willReturn(['name' => 'Renamed']);
		$this->service->method('applyUpdate')->willThrowException($failure);
		$this->logger->expects($status === 500 ? $this->once() : $this->never())->method('error');

		$response = $this->controller->update(7);

		$this->assertSame($status, $response->getStatus());
		$this->assertSame($body, $response->getData());
	}

	public function testAnUnexpectedDeleteFailureAnswersAFixedFiveHundredAndIsLogged(): void {
		$this->signIn('alice', false);
		$this->service->method('deleteAs')->willThrowException(new \Error('disk full'));
		$this->logger->expects($this->once())->method('error')
			->with($this->stringContains('Error deleting scheduled report: disk full'), $this->anything());

		$response = $this->controller->destroy(7);

		$this->assertSame(500, $response->getStatus());
		$this->assertSame(['error' => 'Failed to delete scheduled report'], $response->getData());
	}

	public function testADeleteOfAMissingReportIsNotFound(): void {
		$this->signIn('alice', false);
		$this->service->expects($this->once())->method('deleteAs')
			->with(7, $this->callback(static fn (ReportCaller $caller): bool => $caller->uid === 'alice' && $caller->isAdmin === false))
			->willThrowException(new DoesNotExistException('gone'));

		$this->assertSame(404, $this->controller->destroy(7)->getStatus());
	}
}
