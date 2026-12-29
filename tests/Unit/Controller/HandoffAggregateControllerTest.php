<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/semantic-object-handoff/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\HandoffAggregateController;
use OCA\OpenRegister\Exception\HandoffException;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Service\Handoff\HandoffAggregateRequest;
use OCA\OpenRegister\Service\Handoff\HandoffAggregateService;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The aggregate handoff route answers the groups, or a typed refusal.
 */
class HandoffAggregateControllerTest extends TestCase {

	/**
	 * A controller over a service that answers or throws.
	 *
	 * @param array|\Throwable $outcome The service's answer, or what it throws.
	 *
	 * @return HandoffAggregateController
	 */
	private function controller(array|\Throwable $outcome): HandoffAggregateController {
		$service = $this->createMock(originalClassName: HandoffAggregateService::class);
		if ($outcome instanceof \Throwable) {
			$service->method('execute')->willThrowException($outcome);
		} else {
			$named = static fn (HandoffAggregateRequest $request): bool => [$request->register, $request->schema, $request->handoffId]
				=== ['hours', 'time-entry', 'time-to-invoice'];
			$service->method('execute')->with($this->callback($named))->willReturn($outcome);
		}

		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParam')->willReturnMap([['register', null, 'hours'], ['schema', null, 'time-entry']]);

		return new HandoffAggregateController(
			request: $request,
			service: $service,
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);
	}//end controller()

	/**
	 * A run answers 200 with one result per group.
	 *
	 * @return void
	 */
	public function testARunAnswersTheGroups(): void {
		$groups   = [['idempotencyKey' => 'k-1', 'memberIds' => ['e-1'], 'status' => 'synced']];
		$response = $this->controller(outcome: $groups)->execute(handoffId: 'time-to-invoice');

		self::assertSame(expected: 200, actual: $response->getStatus());
		self::assertSame(expected: ['groups' => $groups], actual: $response->getData());
	}//end testARunAnswersTheGroups()

	/**
	 * Not declared is 404, no provider is 409, no permission is 403, anything else 500.
	 *
	 * @return void
	 */
	public function testRefusalsAreTyped(): void {
		$cases = [
			404 => new HandoffException(errorCode: HandoffException::NOT_DECLARED, message: 'not declared'),
			409 => new HandoffException(errorCode: HandoffException::PROVIDER_UNAVAILABLE, message: 'no provider'),
			403 => new NotAuthorizedException('no create'),
			500 => new \RuntimeException('boom'),
		];

		foreach ($cases as $status => $error) {
			$response = $this->controller(outcome: $error)->execute(handoffId: 'time-to-invoice');
			self::assertSame(expected: $status, actual: $response->getStatus());
		}
	}//end testRefusalsAreTyped()
}//end class
