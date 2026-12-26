<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Cancelling a flow run over HTTP: an unknown run is a 404, a flow the caller
 * may not run refuses the cancel, a run the runner will not cancel is a 409
 * naming its status, and a cancelled run is answered with its new state,
 * recorded as cancelled by the signed-in user (or "system").
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\FlowRunCancelController;
use OCA\OpenRegister\Controller\Support\FlowRunAccess;
use OCA\OpenRegister\Controller\Support\FlowRunControllerServices;
use OCA\OpenRegister\Controller\Support\FlowRunPlatform;
use OCA\OpenRegister\Controller\Support\FlowRunRuns;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowRunMapperInterface;
use OCA\OpenRegister\Service\Flow\FlowLocatorInterface;
use OCA\OpenRegister\Service\Flow\FlowRunnableGuardInterface;
use OCA\OpenRegister\Service\Flow\FlowRunServiceInterface;
use OCA\OpenRegister\Service\OrganisationServiceInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class FlowRunCancelControllerTest extends TestCase
{
    /** @var FlowRunMapperInterface&MockObject */
    private FlowRunMapperInterface $mapper;

    /** @var FlowRunServiceInterface&MockObject */
    private FlowRunServiceInterface $runner;

    /** @var FlowRunnableGuardInterface&MockObject */
    private FlowRunnableGuardInterface $guard;

    /** @var IUserSession&MockObject */
    private IUserSession $session;

    protected function setUp(): void
    {
        $this->mapper  = $this->createMock(FlowRunMapperInterface::class);
        $this->runner  = $this->createMock(FlowRunServiceInterface::class);
        $this->guard   = $this->createMock(FlowRunnableGuardInterface::class);
        $this->session = $this->createMock(IUserSession::class);
    }

    private function controller(): FlowRunCancelController
    {
        return new FlowRunCancelController(
            $this->createMock(IRequest::class),
            new FlowRunControllerServices(
                runs: new FlowRunRuns(mapper: $this->mapper, runner: $this->runner, resolvers: $this->createMock(FlowLocatorInterface::class)),
                access: new FlowRunAccess(organisationService: $this->createMock(OrganisationServiceInterface::class), guard: $this->guard),
                platform: new FlowRunPlatform(userSession: $this->session)
            )
        );
    }

    private function flowRun(string $status): FlowRun
    {
        $run = new FlowRun();
        $run->setUuid('run-1');
        $run->setFlowId('flow-7');
        $run->setStatus($status);

        return $run;
    }

    private function signedIn(string $uid): void
    {
        $user = $this->createMock(IUser::class);
        $user->method('getUID')->willReturn($uid);
        $this->session->method('getUser')->willReturn($user);
    }

    public function testAnUnknownRunIsNotFound(): void
    {
        $this->mapper->method('findByUuid')->willThrowException(new DoesNotExistException('gone'));
        $this->runner->expects(self::never())->method('cancel');

        $response = $this->controller()->cancel('nope');

        self::assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
        self::assertSame(['error' => 'No such run'], $response->getData());
    }

    public function testACallerWhoMayNotRunTheFlowGetsTheGuardsRefusal(): void
    {
        $this->mapper->method('findByUuid')->with('run-1')->willReturn($this->flowRun('queued'));
        $refusal = new JSONResponse(['error' => 'not yours'], Http::STATUS_FORBIDDEN);
        $this->guard->expects(self::once())->method('refusalUnlessRunnable')->with('flow-7')->willReturn($refusal);
        $this->runner->expects(self::never())->method('cancel');

        self::assertSame($refusal, $this->controller()->cancel('run-1'));
    }

    public function testARunTheRunnerWillNotCancelIsAConflictNamingItsStatus(): void
    {
        $this->mapper->method('findByUuid')->willReturn($this->flowRun('completed'));
        $this->guard->method('refusalUnlessRunnable')->willReturn(null);
        $this->runner->method('cancel')->willReturn(null);

        $response = $this->controller()->cancel('run-1');

        self::assertSame(Http::STATUS_CONFLICT, $response->getStatus());
        self::assertStringEndsWith('this one is completed.', $response->getData()['error']);
    }

    public function testACancelledRunIsAnsweredAndRecordedAsCancelledByTheUser(): void
    {
        $run = $this->flowRun('queued');
        $this->mapper->method('findByUuid')->willReturn($run);
        $this->guard->method('refusalUnlessRunnable')->willReturn(null);
        $this->signedIn('alice');
        $cancelled = $this->flowRun('cancelled');
        $this->runner->expects(self::once())->method('cancel')->with($run, 'alice')->willReturn($cancelled);

        $response = $this->controller()->cancel('run-1');

        self::assertSame(Http::STATUS_OK, $response->getStatus());
        self::assertEquals($cancelled->jsonSerialize(), $response->getData());
        self::assertSame('cancelled', $response->getData()['status']);
    }

    public function testWithoutASignedInUserTheCancelIsRecordedAsSystem(): void
    {
        $run = $this->flowRun('suspended');
        $this->mapper->method('findByUuid')->willReturn($run);
        $this->guard->method('refusalUnlessRunnable')->willReturn(null);
        $this->session->method('getUser')->willReturn(null);
        $this->runner->expects(self::once())->method('cancel')->with($run, 'system')->willReturn($this->flowRun('cancelled'));

        self::assertSame(Http::STATUS_OK, $this->controller()->cancel('run-1')->getStatus());
    }
}
