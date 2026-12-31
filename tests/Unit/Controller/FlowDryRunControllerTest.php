<?php

/**
 * The flow dry-run endpoint: refused without a session or the flow.update
 * right, 404 for a flow or object the caller cannot reach, otherwise the steps.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-can-be-tried-against-an-object-without-effect
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\FlowDryRunController;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Service\Flow\FlowAccess;
use OCA\OpenRegister\Service\Flow\FlowDryRunService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use PHPUnit\Framework\TestCase;

/**
 * Tests for FlowDryRunController.
 */
class FlowDryRunControllerTest extends TestCase {
	private FlowAccess $access;
	private FlowDryRunService $service;
	private IRequest $request;

	protected function setUp(): void {
		$this->access = $this->createMock(FlowAccess::class);
		$this->service = $this->createMock(FlowDryRunService::class);
		$this->request = $this->createMock(IRequest::class);
		$this->request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => ['register' => 'dossiq', 'schema' => 'case', 'objectId' => 'o1'][$key] ?? $default
		);
	}

	private function controller(): FlowDryRunController {
		return new FlowDryRunController(request: $this->request, access: $this->access, service: $this->service, logger: new \Psr\Log\NullLogger());
	}

	private function signedIn(bool $mayUpdate): void {
		$this->access->method('currentUser')->willReturn($this->createMock(IUser::class));
		$this->access->method('may')->willReturnCallback(static fn (IUser $user, string $action): bool => $action === 'flow.update' && $mayUpdate);
	}

	public function testRefusesWithoutASession(): void {
		$this->access->method('currentUser')->willReturn(null);
		$this->service->expects($this->never())->method('dryRunObject');

		self::assertSame(Http::STATUS_UNAUTHORIZED, $this->controller()->dryRun('f1')->getStatus());
	}

	public function testRefusesWithoutTheRightThatEditsFlows(): void {
		$this->signedIn(mayUpdate: false);
		$this->service->expects($this->never())->method('dryRunObject');

		self::assertSame(Http::STATUS_FORBIDDEN, $this->controller()->dryRun('f1')->getStatus());
	}

	public function testAsksForTheObject(): void {
		$this->signedIn(mayUpdate: true);
		$this->request = $this->createMock(IRequest::class);
		$this->request->method('getParam')->willReturn('');
		$this->service->expects($this->never())->method('dryRunObject');

		self::assertSame(Http::STATUS_BAD_REQUEST, $this->controller()->dryRun('f1')->getStatus());
	}

	public function testAnswers404ForAFlowOrObjectOutOfReach(): void {
		$this->signedIn(mayUpdate: true);
		$this->service->method('dryRunObject')->willThrowException(new DoesNotExistException('No such object'));

		self::assertSame(Http::STATUS_NOT_FOUND, $this->controller()->dryRun('f1')->getStatus());
	}

	public function testAnswersTheSteps(): void {
		$this->signedIn(mayUpdate: true);
		$steps = ['status' => 'completed', 'steps' => [['nodeId' => 'check']]];
		$this->service->expects($this->once())->method('dryRunObject')
			->with('f1', new ObjectRef(register: 'dossiq', schema: 'case', id: 'o1'))
			->willReturn($steps);

		$response = $this->controller()->dryRun('f1');

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertSame($steps, $response->getData());
	}

	public function testTriesAnExamplePayloadWithoutNamingAnObject(): void {
		$this->signedIn(mayUpdate: true);
		$this->bodyIs(['payload' => ['amount' => 5000]]);
		$steps = ['status' => 'completed', 'steps' => [['nodeId' => 'check']]];
		$this->service->expects($this->never())->method('dryRunObject');
		$this->service->expects($this->once())->method('dryRunPayload')
			->with('f1', ['amount' => 5000])
			->willReturn($steps);

		$response = $this->controller()->dryRun('f1');

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertSame($steps, $response->getData());
	}

	public function testRefusesAPayloadThatIsNotAnObject(): void {
		$this->signedIn(mayUpdate: true);
		$this->bodyIs(['payload' => 'amount=5000']);
		$this->service->expects($this->never())->method('dryRunPayload');

		self::assertSame(Http::STATUS_BAD_REQUEST, $this->controller()->dryRun('f1')->getStatus());
	}

	public function testRefusesAPayloadThatIsAJsonArray(): void {
		$this->signedIn(mayUpdate: true);
		$this->bodyIs(['payload' => [1, 2]]);
		$this->service->expects($this->never())->method(constraint: 'dryRunPayload');

		$response = $this->controller()->dryRun(id: 'f1');

		self::assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $response->getStatus());
		self::assertSame(expected: 'The payload must be a JSON object.', actual: $response->getData()['error']);
	}

	public function testChecksTheRightBeforeTryingAPayload(): void {
		$this->signedIn(mayUpdate: false);
		$this->bodyIs(['payload' => ['amount' => 5000]]);
		$this->service->expects($this->never())->method('dryRunPayload');

		self::assertSame(Http::STATUS_FORBIDDEN, $this->controller()->dryRun('f1')->getStatus());
	}

	public function testAnswers404ForAPayloadOnAFlowOutOfReach(): void {
		$this->signedIn(mayUpdate: true);
		$this->bodyIs(['payload' => ['amount' => 5000]]);
		$this->service->method('dryRunPayload')->willThrowException(new DoesNotExistException('No such flow'));

		self::assertSame(Http::STATUS_NOT_FOUND, $this->controller()->dryRun('f1')->getStatus());
	}

	public function testAnyOtherFailureIsAGeneric500WithoutTheMessage(): void {
		$this->signedIn(mayUpdate: true);
		$this->service->method('dryRunObject')->willThrowException(new \Exception('SQLSTATE[42P01]: relation oc_secret does not exist'));

		$response = $this->controller()->dryRun('f1');

		self::assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
		self::assertSame(['error' => 'The dry run could not be completed.'], $response->getData());
	}

	public function testAFailingPayloadRunIsAGeneric500WithoutTheMessage(): void {
		$this->signedIn(mayUpdate: true);
		$this->bodyIs(['payload' => ['amount' => 5000]]);
		$this->service->method('dryRunPayload')->willThrowException(new \RuntimeException('engine internals: /var/www/secret'));

		$response = $this->controller()->dryRun('f1');

		self::assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
		self::assertSame(['error' => 'The dry run could not be completed.'], $response->getData());
	}

	/**
	 * The request body.
	 *
	 * @param array<string, mixed> $body The parameters.
	 *
	 * @return void
	 */
	private function bodyIs(array $body): void {
		$this->request = $this->createMock(IRequest::class);
		$this->request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => $body[$key] ?? $default
		);
	}
}
