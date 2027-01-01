<?php

/**
 * Correlation-addressed signal delivery is fail-closed in both directions
 * (flow-approval-consolidation task 5.1, design D-7):
 *
 *  - zero matches → 404, and the signal is NOT buffered for a later run
 *  - more than one match → 409, and NOTHING is woken
 *  - exactly one match → the same guards and the same signal() as resume()
 *
 * The "cannot decide a user task" boundary is
 * UserTaskNodeTest::testASignalWithADecisionDoesNotAnswerForThePerformer —
 * a delivered signal reaches the run's context, and the user-task node
 * treats it as a nudge, never as an answer.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Tests\Unit\Controller\Support\FlowRunControllerFactory;
use OCA\OpenRegister\Controller\FlowRunController;
use OCA\OpenRegister\Service\Flow\FlowRunnableGuard;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowRunMapper;
use OCA\OpenRegister\Service\Flow\FlowLocator;
use OCA\OpenRegister\Service\Flow\FlowRunService;
use OCA\OpenRegister\Service\Flow\FlowService;
use OCA\OpenRegister\Service\OrganisationService;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Controller\FlowRunController::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\FlowRunRuns::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\FlowRunAccess::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\FlowRunPlatform::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\FlowRunControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunAssignee::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunSignalService::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunnableGuard::class)]
#[UsesClass(\OCA\OpenRegister\Db\TypedFieldsJson::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunSignals::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\RunSignal::class)]
#[UsesClass(\OCA\OpenRegister\Exception\FlowSignalRefused::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunMode::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunOutcomeSummary::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowWriteOutcomes::class)]
class FlowRunSignalByKeyTest extends TestCase {

	private IRequest&MockObject $request;
	private FlowRunMapper&MockObject $mapper;
	private FlowRunService&MockObject $runner;
	private FlowService&MockObject $flows;
	private FlowRunController $controller;

	protected function setUp(): void {
		parent::setUp();
		$this->request = $this->createMock(IRequest::class);
		$this->request->method('getParams')->willReturn(['key' => 'vote:proposal-42', 'decision' => 'approve']);
		$this->mapper = $this->createMock(FlowRunMapper::class);
		$this->runner = $this->createMock(FlowRunService::class);
		$this->flows = $this->createMock(FlowService::class);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$userSession = $this->createMock(IUserSession::class);
		$userSession->method('getUser')->willReturn($user);

		$this->controller = FlowRunControllerFactory::create(
			appName: 'openregister',
			request: $this->request,
			mapper: $this->mapper,
			runner: $this->runner,
			resolvers: $this->createMock(FlowLocator::class),
			userSession: $userSession,
			organisationService: $this->createMock(OrganisationService::class),
			guard: new FlowRunnableGuard(flows: $this->flows, access: null),
			flowOwnership: $this->createMock(\OCA\OpenRegister\Service\Flow\FlowCaller::class)
		);
	}//end setUp()

	private function suspendedRun(string $uuid): FlowRun {
		$run = new FlowRun();
		$run->setUuid($uuid);
		$run->setFlowId('flow-1');
		$run->setStatus(FlowRun::STATUS_SUSPENDED);
		$run->setCorrelationKey('vote:proposal-42');

		return $run;
	}//end suspendedRun()

	/**
	 * @spec openspec/specs/flow-approval-consolidation/spec.md#scenario-an-unmatched-key-is-refused-not-held
	 *
	 * @return void
	 */
	public function testAnUnmatchedKeyIs404AndNothingIsBuffered(): void {
		$this->mapper->method('findSuspendedByCorrelationKey')->willReturn([]);
		$this->runner->expects(self::never())->method('signal');

		$response = $this->controller->signalByKey(key: 'vote:proposal-99');

		self::assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		self::assertSame('No suspended run is waiting for this key. The signal was not stored.', $response->getData()['error']);
	}//end testAnUnmatchedKeyIs404AndNothingIsBuffered()

	/**
	 * @spec openspec/specs/flow-approval-consolidation/spec.md#requirement-the-signal-node-keeps-machine-to-machine-work-and-gains-a-correlation-key
	 */
	public function testAnAmbiguousKeyIs409AndWakesNothing(): void {
		$this->mapper->method('findSuspendedByCorrelationKey')->willReturn(
			[$this->suspendedRun('run-1'), $this->suspendedRun('run-2')]
		);
		$this->runner->expects(self::never())->method('signal');

		$response = $this->controller->signalByKey(key: 'vote:proposal-42');

		self::assertSame(Http::STATUS_CONFLICT, $response->getStatus());
		self::assertSame(
			'More than one suspended run carries this key. Nothing was signalled; address the run by its uuid instead.',
			$response->getData()['error']
		);
	}//end testAnAmbiguousKeyIs409AndWakesNothing()

	/**
	 * @spec openspec/specs/flow-approval-consolidation/spec.md#scenario-a-signal-addressed-by-business-key-wakes-the-right-run
	 *
	 * @return void
	 */
	public function testExactlyOneMatchIsSignalledWithThePayload(): void {
		$run = $this->suspendedRun('run-1');
		$this->mapper->method('findSuspendedByCorrelationKey')->willReturn([$run]);
		$this->runner->expects(self::once())->method('signal')
			->with($run, ['decision' => 'approve'])
			->willReturn($run);

		$response = $this->controller->signalByKey(key: 'vote:proposal-42');

		self::assertSame(Http::STATUS_OK, $response->getStatus());
	}//end testExactlyOneMatchIsSignalledWithThePayload()

	public function testARefusedSignalIsAConflictNamingTheRunsStatus(): void {
		$run = $this->suspendedRun('run-1');
		$this->mapper->method('findSuspendedByCorrelationKey')->willReturn([$run]);
		$this->runner->method('signal')->willThrowException(
			new \OCA\OpenRegister\Exception\FlowSignalRefused(reason: \OCA\OpenRegister\Exception\FlowSignalRefused::NOT_SUSPENDED, message: 'raced', runUuid: 'run-1')
		);

		$response = $this->controller->signalByKey(key: 'vote:proposal-42');

		self::assertSame(Http::STATUS_CONFLICT, $response->getStatus());
		self::assertSame(['error' => 'Only a suspended run can be signalled; this one is ' . FlowRun::STATUS_SUSPENDED . '.'], $response->getData());
	}//end testARefusedSignalIsAConflictNamingTheRunsStatus()

	public function testTheFlowAuthorityIsTheSameAsResume(): void {
		// The flow does not resolve for this caller: the run must be as
		// invisible as a nonexistent one, exactly like resume().
		$run = $this->suspendedRun('run-1');
		$this->mapper->method('findSuspendedByCorrelationKey')->willReturn([$run]);
		$this->flows->method('find')->willThrowException(new \RuntimeException('not yours'));
		$this->runner->expects(self::never())->method('signal');

		$response = $this->controller->signalByKey(key: 'vote:proposal-42');

		self::assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
	}//end testTheFlowAuthorityIsTheSameAsResume()

	public function testABlankKeyIsRefusedAsNotFound(): void {
		$this->mapper->expects(self::never())->method('findSuspendedByCorrelationKey');

		$response = $this->controller->signalByKey(key: '   ');

		self::assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
	}//end testABlankKeyIsRefusedAsNotFound()
}//end class
