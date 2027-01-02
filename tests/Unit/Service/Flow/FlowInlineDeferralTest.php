<?php

/**
 * FlowInlineDeferral runs a queued sync flow after the save commits, and logs a failing inline run.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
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

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Db\AfterCommitQueue;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Service\Flow\FlowInlineDeferral;
use OCA\OpenRegister\Service\Flow\FlowInlineRun;
use OCA\OpenRegister\Service\Flow\FlowLocator;
use OCA\OpenRegister\Service\Flow\FlowRunServiceInterface;
use OCA\OpenRegister\Service\Flow\FlowTrigger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(FlowInlineDeferral::class)]
#[UsesClass(FlowInlineRun::class)]
#[UsesClass(FlowTrigger::class)]
#[UsesClass(AfterCommitQueue::class)]
#[UsesClass(FlowRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\QueuedFlowRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunPass::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunOrigin::class)]
final class FlowInlineDeferralTest extends TestCase {

	/**
	 * Resolves the flow.
	 *
	 * @var FlowLocator&MockObject
	 */
	private FlowLocator&MockObject $resolvers;

	/**
	 * Executes the run.
	 *
	 * @var FlowRunServiceInterface&MockObject
	 */
	private FlowRunServiceInterface&MockObject $runner;

	/**
	 * Records an inline failure.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The deferral under test.
	 *
	 * @var FlowInlineDeferral
	 */
	private FlowInlineDeferral $deferral;

	/**
	 * A sync flow resolves for every id.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->resolvers = $this->createMock(FlowLocator::class);
		$this->runner    = $this->createMock(FlowRunServiceInterface::class);
		$this->logger    = $this->createMock(LoggerInterface::class);
		$this->resolvers->method('resolveFlow')->willReturn(['id' => 'f-1', 'executionMode' => 'sync']);
		$this->deferral = new FlowInlineDeferral(
			inline: new FlowInlineRun(resolvers: $this->resolvers, runner: $this->runner),
			logger: $this->logger
		);
	}//end setUp()

	/**
	 * Outside a save the queued sync flow runs at once.
	 *
	 * @return void
	 */
	public function testOutsideASaveTheFlowRunsAtOnce(): void {
		$this->runner->expects($this->once())->method('executePass');
		$this->logger->expects($this->never())->method('error');

		$this->deferral->defer(run: new FlowRun(), flowId: 'f-1', trigger: new FlowTrigger(event: 'user.created'));
	}//end testOutsideASaveTheFlowRunsAtOnce()

	/**
	 * Inside a save the flow waits for the commit, then runs once.
	 *
	 * @return void
	 */
	public function testInsideASaveTheFlowWaitsForTheCommit(): void {
		$passes = 0;
		$this->runner->method('executePass')->willReturnCallback(function () use (&$passes): void {
			$passes++;
		});

		$queue = new AfterCommitQueue();
		$queue->open();
		$this->deferral->defer(run: new FlowRun(), flowId: 'f-1', trigger: new FlowTrigger(event: 'user.created'));
		$this->assertSame(0, $passes);

		$queue->commit();
		$this->assertSame(1, $passes);
	}//end testInsideASaveTheFlowWaitsForTheCommit()

	/**
	 * A failing inline run is logged against its event and flow and does not reach the caller.
	 *
	 * @return void
	 */
	public function testAFailingInlineRunIsLoggedNotThrown(): void {
		$this->runner->method('executePass')->willThrowException(new RuntimeException('engine down'));
		$this->logger->expects($this->once())->method('error')->with(
			$this->stringContains('engine down'),
			$this->callback(static fn (array $context): bool => $context['event'] === 'user.created' && $context['flow'] === 'f-1')
		);

		$this->deferral->defer(run: new FlowRun(), flowId: 'f-1', trigger: new FlowTrigger(event: 'user.created'));
	}//end testAFailingInlineRunIsLoggedNotThrown()
}//end class
