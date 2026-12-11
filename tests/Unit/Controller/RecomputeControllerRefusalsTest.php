<?php

/**
 * POST /api/objects/{register}/{schema}/recompute: the refusals before any work.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\RecomputeController;
use OCA\OpenRegister\Kernel\Contracts\CalculationRecomputeQueueInterface;
use OCA\OpenRegister\Service\Calculation\CalculationRematerialiser;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * No session is a 401 and an unknown register or schema a 404; neither counts, runs nor queues.
 */
class RecomputeControllerRefusalsTest extends TestCase {

	/**
	 * The rematerialiser, which must not count or run after a refusal.
	 *
	 * @var CalculationRematerialiser&MockObject
	 */
	private CalculationRematerialiser $rematerialiser;

	/**
	 * The queue, which must not be handed a run after a refusal.
	 *
	 * @var CalculationRecomputeQueueInterface&MockObject
	 */
	private CalculationRecomputeQueueInterface $queue;

	/**
	 * The controller with the given signed-in user (or none) and an ids body.
	 *
	 * @param IUser|null $user The session user.
	 *
	 * @return RecomputeController The controller.
	 */
	private function controller(?IUser $user): RecomputeController {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, $default=null) => ['ids' => ['a']][$key] ?? $default
		);
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$this->rematerialiser = $this->createMock(CalculationRematerialiser::class);
		$this->queue          = $this->createMock(CalculationRecomputeQueueInterface::class);

		return new RecomputeController($request, $this->rematerialiser, $this->queue, $session);
	}//end controller()

	/**
	 * Without a session the answer is 401 and the register is not even looked up.
	 *
	 * @return void
	 */
	public function testWithoutASessionTheAnswerIs401(): void {
		$controller = $this->controller(user: null);
		$this->rematerialiser->expects($this->never())->method('table');
		$this->rematerialiser->expects($this->never())->method('run');
		$this->queue->expects($this->never())->method('queue');

		$response = $controller->recompute('cases', 'case');

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
		$this->assertSame(['error' => 'Not signed in'], $response->getData());
	}//end testWithoutASessionTheAnswerIs401()

	/**
	 * A register or schema that cannot be resolved is a 404 naming neither, and nothing is counted or run.
	 *
	 * @return void
	 */
	public function testAnUnknownRegisterOrSchemaIs404(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('officer');
		$controller = $this->controller(user: $user);
		$this->rematerialiser->expects($this->once())->method('table')
			->with('nope', 'case')
			->willThrowException(new DoesNotExistException('No register nope'));
		$this->rematerialiser->expects($this->never())->method('countUpTo');
		$this->rematerialiser->expects($this->never())->method('run');
		$this->queue->expects($this->never())->method('queue');

		$response = $controller->recompute('nope', 'case');

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		$this->assertSame(['error' => 'Register or schema not found'], $response->getData());
	}//end testAnUnknownRegisterOrSchemaIs404()
}//end class
