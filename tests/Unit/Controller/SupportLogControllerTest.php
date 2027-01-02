<?php

/**
 * Tests for SupportLogController.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/changes/support-diagnostics/specs/support-diagnostics/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\Support\SupportLogControllerServices;
use OCA\OpenRegister\Controller\SupportLogController;
use OCA\OpenRegister\Service\BugReport\LogQuery;
use OCA\OpenRegister\Service\BugReport\LogQueryParser;
use OCA\OpenRegister\Service\BugReport\SupportLogService;
use OCP\AppFramework\Http;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(SupportLogController::class)]
#[UsesClass(SupportLogControllerServices::class)]
#[UsesClass(LogQueryParser::class)]
#[UsesClass(LogQuery::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class SupportLogControllerTest extends TestCase {

	/**
	 * @var SupportLogService&MockObject
	 */
	private SupportLogService $logs;

	/**
	 * @var IRequest&MockObject
	 */
	private IRequest $request;

	/**
	 * Build the doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->logs    = $this->createMock(originalClassName: SupportLogService::class);
		$this->request = $this->createMock(originalClassName: IRequest::class);
	}//end setUp()

	/**
	 * The controller for a logged-in user.
	 *
	 * @param bool $isAdmin Whether that user is an admin
	 *
	 * @return SupportLogController The controller
	 */
	private function controller(bool $isAdmin): SupportLogController {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('alice');
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(originalClassName: IGroupManager::class);
		$groups->method('isAdmin')->with('alice')->willReturn($isAdmin);

		return new SupportLogController(
			request: $this->request,
			services: new SupportLogControllerServices(userSession: $session, groupManager: $groups, parser: new LogQueryParser(), logs: $this->logs)
		);
	}//end controller()

	/**
	 * Give the request query parameters.
	 *
	 * @param array<string, string> $params The parameters
	 *
	 * @return void
	 */
	private function withParams(array $params): void {
		$this->request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => $params[$key] ?? $default
		);
	}//end withParams()

	/**
	 * An admin gets the service's lines for the parsed query.
	 *
	 * @return void
	 */
	public function testLogForAnAdminReturnsTheRedactedLines(): void {
		$this->withParams(params: ['requestIds' => 'abc,def', 'minutes' => '10', 'limit' => '500']);
		$line = ['time' => 't', 'level' => 3, 'app' => 'core', 'message' => 'm', 'reqId' => 'abc'];
		$this->logs->expects($this->once())->method('lines')
			->with($this->callback(callback: static fn (LogQuery $q): bool => $q->requestIds === ['abc', 'def'] && $q->minutes === 10 && $q->limit === 200), 'alice')
			->willReturn([$line]);

		$response = $this->controller(isAdmin: true)->log();

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: ['lines' => [$line]], actual: $response->getData());
	}//end testLogForAnAdminReturnsTheRedactedLines()

	/**
	 * A non-admin is refused before the parameters or the log are read.
	 *
	 * @return void
	 */
	public function testLogForANonAdminIsForbiddenBeforeAnyRead(): void {
		$this->request->expects($this->never())->method('getParam');
		$this->logs->expects($this->never())->method('lines');

		$response = $this->controller(isAdmin: false)->log();

		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'forbidden'], actual: $response->getData());
	}//end testLogForANonAdminIsForbiddenBeforeAnyRead()

	/**
	 * Without a session user the request is refused.
	 *
	 * @return void
	 */
	public function testLogWithoutAUserIsForbidden(): void {
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn(null);
		$this->logs->expects($this->never())->method('lines');
		$controller = new SupportLogController(
			request: $this->request,
			services: new SupportLogControllerServices(userSession: $session, groupManager: $this->createMock(originalClassName: IGroupManager::class), parser: new LogQueryParser(), logs: $this->logs)
		);

		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $controller->log()->getStatus());
	}//end testLogWithoutAUserIsForbidden()

	/**
	 * Invalid request ids answer 400 with the error code, and no log is read.
	 *
	 * @return void
	 */
	public function testLogWithInvalidRequestIdsIsABadRequest(): void {
		$this->withParams(params: ['requestIds' => '../etc/passwd']);
		$this->logs->expects($this->never())->method('lines');

		$response = $this->controller(isAdmin: true)->log();

		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'invalid_request_ids'], actual: $response->getData());
	}//end testLogWithInvalidRequestIdsIsABadRequest()

	/**
	 * A missing log file reads as an empty list, not an error.
	 *
	 * @return void
	 */
	public function testLogWhenTheLogIsMissingReturnsNoLines(): void {
		$this->withParams(params: []);
		$this->logs->method('lines')->willReturn([]);

		$response = $this->controller(isAdmin: true)->log();

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: ['lines' => []], actual: $response->getData());
	}//end testLogWhenTheLogIsMissingReturnsNoLines()
}//end class
