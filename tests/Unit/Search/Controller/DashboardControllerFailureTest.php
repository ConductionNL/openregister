<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Controller;

use OCA\OpenRegister\Controller\Support\ControllerSession;
use OCA\OpenRegister\Search\Controller\DashboardController;
use OCA\OpenRegister\Search\Controller\Support\DashboardControllerServices;
use OCA\OpenRegister\Search\Service\DashboardAuditReads;
use OCA\OpenRegister\Search\Service\DashboardService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The failure answers of the audit analytics: an unreadable date and a failing most-active read.
 */
class DashboardControllerFailureTest extends TestCase {

	/**
	 * A request carrying these query parameters, like IRequest::getParam(): the carried value, else the default.
	 *
	 * @param array<string, mixed> $params The query parameters.
	 *
	 * @return IRequest The request.
	 */
	private function requestWith(array $params): IRequest {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $name, mixed $default = null): mixed => array_key_exists($name, $params) ? $params[$name] : $default
		);

		return $request;
	}//end requestWith()

	/**
	 * A controller for a signed-in administrator.
	 *
	 * @param DashboardAuditReads  $reads  The audit reads.
	 * @param LoggerInterface      $logger The logger.
	 * @param array<string, mixed> $params The query parameters of the request.
	 *
	 * @return DashboardController
	 */
	private function controller(DashboardAuditReads $reads, LoggerInterface $logger, array $params = []): DashboardController {
		$admin = $this->createMock(IUser::class);
		$admin->method('getUID')->willReturn('admin');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($admin);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturn(true);
		$service = $this->createMock(DashboardService::class);
		$service->method('auditReads')->willReturn($reads);

		return new DashboardController(
			$this->requestWith($params),
			new DashboardControllerServices($service, new ControllerSession($session, $groups, $logger))
		);
	}//end controller()

	public function testAnUnreadableDateIs500WithItsMessageAndNothingIsRead(): void {
		$reads = $this->createMock(DashboardAuditReads::class);
		$reads->expects($this->never())->method('getAuditTrailActionChartData');

		$response = $this->controller($reads, $this->createMock(LoggerInterface::class), ['from' => 'not a date'])->getAuditTrailActionChart();

		$this->assertSame(500, $response->getStatus());
		$this->assertStringContainsString('not a date', $response->getData()['error']);
	}

	public function testAFailingMostActiveReadIsLoggedWithItsWindowAndAnswered500(): void {
		$reads = $this->createMock(DashboardAuditReads::class);
		$reads->method('getMostActiveObjects')->willThrowException(new \RuntimeException('boom'));
		$logged = [];
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->willReturnCallback(
			function (string $message, array $context) use (&$logged): void {
				$logged = ['message' => $message] + array_intersect_key($context, array_flip(['register_id', 'schema_id', 'limit', 'hours']));
			}
		);

		$response = $this->controller($reads, $logger, ['registerId' => '3', 'schemaId' => '4', 'limit' => '5', 'hours' => '6'])
			->getMostActiveObjects();

		$this->assertSame(500, $response->getStatus());
		$this->assertSame(['error' => 'Failed to retrieve most active objects: boom'], $response->getData());
		$this->assertSame(
			[
				'message' => '[DashboardController] Error retrieving most active objects: boom',
				'register_id' => 3,
				'schema_id' => 4,
				'limit' => 5,
				'hours' => 6,
			],
			$logged
		);
	}

	public function testAPageWhoseBootReadsFailRendersTheErrorTemplate(): void {
		$boot = $this->createMock(\OCA\OpenRegister\Kernel\Contracts\ShellBootReadsInterface::class);
		$boot->method('provide')->willThrowException(new \RuntimeException('organisations unreadable'));
		$controller = new DashboardController(
			$this->createMock(IRequest::class),
			new DashboardControllerServices(
				$this->createMock(DashboardService::class),
				new ControllerSession($this->createMock(IUserSession::class), $this->createMock(IGroupManager::class), $this->createMock(LoggerInterface::class)),
				$boot
			)
		);

		$response = $controller->page();

		$this->assertSame('core', $response->getApp());
		$this->assertSame('error', $response->getTemplateName());
		$this->assertSame(['errors' => [['error' => 'organisations unreadable', 'hint' => '']]], $response->getParams());
		$this->assertSame(TemplateResponse::RENDER_AS_ERROR, $response->getRenderAs());
		$this->assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
	}

	public function testAPanelWhoseEndpointThrowsAnswers500WithItsMessage(): void {
		$reads = $this->createMock(DashboardAuditReads::class);
		$admin = $this->createMock(IUser::class);
		$admin->method('getUID')->willReturn('admin');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($admin);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturn(true);
		$service = $this->createMock(DashboardService::class);
		$service->method('auditReads')->willReturn($reads);
		$service->method('countingPairsOnce')->willReturnCallback(static fn (\Closure $work): array => $work());
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('error')->willThrowException(new \RuntimeException('log sink full'));
		$controller = new DashboardController(
			$this->requestWith(['panels' => 'mostActiveObjects']),
			new DashboardControllerServices($service, new ControllerSession($session, $groups, $logger))
		);
		$reads->method('getMostActiveObjects')->willThrowException(new \RuntimeException('boom'));

		$data = $controller->getPanels()->getData();

		$this->assertSame(['mostActiveObjects'], array_keys($data));
		// The endpoint's own catch cannot log, so the failure leaves it and the panel read answers it.
		$this->assertSame(['status' => 500, 'data' => ['error' => 'log sink full']], $data['mostActiveObjects']);
	}
}//end class
