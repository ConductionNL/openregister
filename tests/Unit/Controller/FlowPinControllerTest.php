<?php

/**
 * Storing the author's pins on a flow's draft over HTTP.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/flow-pins/spec.md#requirement-an-author-keeps-pinned-step-output-on-the-draft-req-pin-003
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use InvalidArgumentException;
use OCA\OpenRegister\Controller\FlowPinController;
use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Exception\FlowEditRefused;
use OCA\OpenRegister\Service\Flow\FlowAccessInterface;
use OCA\OpenRegister\Service\Flow\FlowServiceInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use PHPUnit\Framework\TestCase;

/**
 * Tests for FlowPinController.
 */
class FlowPinControllerTest extends TestCase {
	private FlowAccessInterface $access;
	private FlowServiceInterface $flows;
	private IRequest $request;
	private array $pins = ['tell' => [['json' => ['sent' => true]]]];

	protected function setUp(): void {
		$this->access = $this->createMock(FlowAccessInterface::class);
		$this->flows = $this->createMock(FlowServiceInterface::class);
		$this->request = $this->createMock(IRequest::class);
		$this->request->method('getParam')->willReturnCallback(
			fn (string $key, mixed $default = null): mixed => ['pins' => $this->pins][$key] ?? $default
		);
	}

	private function controller(): FlowPinController {
		return new FlowPinController(request: $this->request, flows: $this->flows, access: $this->access);
	}

	private function signedIn(bool $mayUpdate): void {
		$this->access->method('currentUser')->willReturn($this->createMock(IUser::class));
		$this->access->method('may')->willReturnCallback(static fn (IUser $user, string $action): bool => $action === 'flow.update' && $mayUpdate);
	}

	public function testRefusesWithoutASession(): void {
		$this->access->method('currentUser')->willReturn(null);
		$this->flows->expects($this->never())->method('updatePins');

		self::assertSame(Http::STATUS_UNAUTHORIZED, $this->controller()->update('f1')->getStatus());
	}

	public function testRefusesWithoutTheRightThatEditsFlows(): void {
		$this->signedIn(mayUpdate: false);
		$this->flows->expects($this->never())->method('updatePins');

		self::assertSame(Http::STATUS_FORBIDDEN, $this->controller()->update('f1')->getStatus());
	}

	public function testStoresThePinsAndAnswersThem(): void {
		$this->signedIn(mayUpdate: true);
		$flow = new Flow();
		$flow->setUuid('f1');
		$flow->setPins($this->pins);
		$this->flows->expects($this->once())->method('updatePins')->with('f1', $this->pins)->willReturn($flow);

		$response = $this->controller()->update('f1');

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertSame('f1', $response->getData()['id']);
		self::assertSame($this->pins, (array)$response->getData()['pins']);
	}

	public function testAMalformedMapIsABadRequest(): void {
		$this->signedIn(mayUpdate: true);
		$this->flows->method('updatePins')->willThrowException(new InvalidArgumentException('The flow has no step "ghost" to pin.'));

		$response = $this->controller()->update('f1');

		self::assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		self::assertSame('The flow has no step "ghost" to pin.', $response->getData()['error']);
	}

	public function testAFlowOutOfReachIsNotFound(): void {
		$this->signedIn(mayUpdate: true);
		$this->flows->method('updatePins')->willThrowException(new DoesNotExistException('x'));

		self::assertSame(Http::STATUS_NOT_FOUND, $this->controller()->update('f1')->getStatus());
	}

	public function testAFlowTheCallerMayNotEditIsForbidden(): void {
		$this->signedIn(mayUpdate: true);
		$this->flows->method('updatePins')->willThrowException(new FlowEditRefused());

		self::assertSame(Http::STATUS_FORBIDDEN, $this->controller()->update('f1')->getStatus());
	}
}
