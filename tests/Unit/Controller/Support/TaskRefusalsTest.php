<?php

/**
 * Unit tests for TaskRefusals.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\TaskRefusals;
use OCA\OpenRegister\Controller\Support\TaskSessionCaller;
use OCA\OpenRegister\Exception\TaskAccessDeniedException;
use OCA\OpenRegister\Exception\TaskConflictException;
use OCA\OpenRegister\Exception\TaskFormRefusedException;
use OCA\OpenRegister\Kernel\Contracts\TaskInterface;
use OCA\OpenRegister\Kernel\Contracts\TaskManagerInterface;
use OCA\OpenRegister\Service\Task\TaskAuthorizationServiceInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(TaskRefusals::class)]
class TaskRefusalsTest extends TestCase {

	/**
	 * Refusals whose read check answers $mayRead.
	 *
	 * @param bool                 $mayRead Whether the caller may read the task.
	 * @param LoggerInterface|null $logger  The log.
	 *
	 * @return TaskRefusals The refusals.
	 */
	private function refusals(bool $mayRead, ?LoggerInterface $logger = null): TaskRefusals {
		$tasks = $this->createMock(TaskManagerInterface::class);
		$tasks->method('get')->willReturn($this->createMock(TaskInterface::class));
		$authorization = $this->createMock(TaskAuthorizationServiceInterface::class);
		$authorization->method('mayRead')->willReturn($mayRead);

		return new TaskRefusals(
			tasks: $tasks,
			authorization: $authorization,
			caller: new TaskSessionCaller(userSession: $this->createMock(IUserSession::class), groupManager: null),
			logger: $logger
		);
	}//end refusals()

	/**
	 * A form refusal names its fields and kind.
	 *
	 * @return void
	 */
	public function testAFormRefusalNamesItsFieldsAndKind(): void {
		$response = $this->refusals(true)->responseFor(new TaskFormRefusedException('bad form', 'missing', ['name']), 'u1');

		$this->assertSame(400, $response->getStatus());
		$this->assertSame(['error' => 'bad form', 'fields' => ['name'], 'kind' => 'missing'], $response->getData());
	}//end testAFormRefusalNamesItsFieldsAndKind()

	/**
	 * A denial is404 when the caller may not read else403.
	 *
	 * @return void
	 */
	public function testADenialIs404WhenTheCallerMayNotReadElse403(): void {
		$denied = new TaskAccessDeniedException('not yours');

		$this->assertSame(404, $this->refusals(false)->responseFor($denied, 'u1')->getStatus());
		$this->assertSame(['error' => 'No such task'], $this->refusals(false)->responseFor($denied, 'u1')->getData());
		$this->assertSame(403, $this->refusals(true)->responseFor($denied, 'u1')->getStatus());
		$this->assertSame(403, $this->refusals(false)->responseFor($denied, null)->getStatus());
	}//end testADenialIs404WhenTheCallerMayNotReadElse403()

	/**
	 * Listed failures have their fixed status.
	 *
	 * @return void
	 */
	public function testListedFailuresHaveTheirFixedStatus(): void {
		$this->assertSame(409, $this->refusals(true)->responseFor(new TaskConflictException('taken'), 'u1')->getStatus());
		$missing = $this->refusals(true)->responseFor(new DoesNotExistException('gone'), 'u1');
		$this->assertSame(404, $missing->getStatus());
		$this->assertSame(['error' => 'No such task'], $missing->getData());
	}//end testListedFailuresHaveTheirFixedStatus()

	/**
	 * Anything else is logged and answered500 without details.
	 *
	 * @return void
	 */
	public function testAnythingElseIsLoggedAndAnswered500WithoutDetails(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error');

		$response = $this->refusals(true, $logger)->responseFor(new RuntimeException('secret detail'), 'u1');

		$this->assertSame(500, $response->getStatus());
		$this->assertStringNotContainsString('secret detail', (string) json_encode($response->getData()));
	}//end testAnythingElseIsLoggedAndAnswered500WithoutDetails()
}//end class
