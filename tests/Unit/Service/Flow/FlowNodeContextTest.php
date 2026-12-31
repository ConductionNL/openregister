<?php

/**
 * FlowNodeContext: the context a node is dispatched with.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/flow-runs/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowRunMapperInterface;
use OCA\OpenRegister\Db\FlowState;
use OCA\OpenRegister\Db\FlowStateMapperInterface;
use OCA\OpenRegister\Service\Flow\FlowNodeContext;
use OCA\OpenRegister\Service\Flow\FlowResumeState;
use OCA\OpenRegister\Service\Flow\FlowRunContext;
use OCA\OpenRegister\Service\Flow\FlowRunGuard;
use OCA\OpenRegister\Service\Flow\FlowRunGuardClock;
use OCA\OpenRegister\Service\Flow\FlowRunServiceInterface;
use OCA\OpenRegister\Service\Flow\FlowStateBinding;
use OCA\OpenRegister\Service\Flow\FlowStateHandle;
use OCA\OpenRegister\Service\Flow\FlowStepHistory;
use OCA\OpenRegister\Service\Flow\FlowStepReport;
use OCA\OpenRegister\Service\Flow\FlowToken;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The run's own fields win over its stored context, and the live objects a
 * node reads (token, resume slots, guard, report, state) are put in place.
 */
#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowNodeContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowStateBinding::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowStateHandle::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowStepHistory::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowStepReport::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowResumeState::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowToken::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunGuard::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunGuardClock::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowRun::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowState::class)]
final class FlowNodeContextTest extends TestCase {

	/**
	 * A run of flow f1 whose stored context tries to name another acting user and flow.
	 *
	 * @return FlowRun
	 */
	private static function flowRun(): FlowRun {
		$run = new FlowRun();
		$run->setUuid('run-1');
		$run->setFlowId('f1');
		$run->setRunAs('bram');
		$run->setTriggeredBy('schedule');
		$run->setContext(
			[
				FlowRunServiceInterface::RUN_AS_CONTEXT_KEY  => 'mallory',
				FlowRunServiceInterface::FLOW_ID_CONTEXT_KEY => 'other',
				FlowToken::CONTEXT_KEY                       => ['k' => 'v'],
				'kept'                                       => 1,
			]
		);
		return $run;
	}//end flowRun()

	/**
	 * The base context takes identity and flow from the run and keeps the rest.
	 *
	 * @return void
	 */
	public function testTheBaseContextTakesTheRunsOwnFields(): void {
		$context = new FlowNodeContext(
			history: new FlowStepHistory(),
			state: new FlowStateBinding(stateMapper: $this->createMock(FlowStateMapperInterface::class), logger: $this->createMock(LoggerInterface::class))
		);

		$base = $context->baseFor(run: self::flowRun(), resuming: true);

		$this->assertSame('run-1', $base['runUuid']);
		$this->assertTrue($base['resuming']);
		$this->assertSame('schedule', $base['triggeredBy']);
		$this->assertSame('bram', $base[FlowRunServiceInterface::RUN_AS_CONTEXT_KEY]);
		$this->assertSame('f1', $base[FlowRunServiceInterface::FLOW_ID_CONTEXT_KEY]);
		$this->assertSame(1, $base['kept']);
	}//end testTheBaseContextTakesTheRunsOwnFields()

	/**
	 * A node's context carries the live token, resume slots, guard, report, attribution and flow state.
	 *
	 * @return void
	 */
	public function testANodeContextCarriesTheLiveObjects(): void {
		$states = $this->createMock(FlowStateMapperInterface::class);
		$state  = new FlowState();
		$state->setState(['cursor' => 3]);
		$states->method('findByFlow')->willReturn($state);
		$context = new FlowNodeContext(
			history: new FlowStepHistory(),
			state: new FlowStateBinding(stateMapper: $states, logger: $this->createMock(LoggerInterface::class))
		);
		$guard   = new FlowRunGuard(
			mapper: $this->createMock(FlowRunMapperInterface::class),
			logger: $this->createMock(LoggerInterface::class),
			clock: new FlowRunGuardClock(runUuid: 'run-1', startedAt: 0.0, budget: 0)
		);

		$node = $context->forNode(run: self::flowRun(), guard: $guard);

		$this->assertFalse($node['resuming']);
		$this->assertInstanceOf(FlowToken::class, $node[FlowToken::CONTEXT_KEY]);
		$this->assertSame('v', $node[FlowToken::CONTEXT_KEY]->get(key: 'k'));
		$this->assertInstanceOf(FlowResumeState::class, $node[FlowResumeState::CONTEXT_KEY]);
		$this->assertSame($guard, $node[FlowRunGuard::CONTEXT_KEY]);
		$this->assertInstanceOf(FlowStepReport::class, $node[FlowStepReport::CONTEXT_KEY]);
		$this->assertSame('run-1', $node[FlowRunContext::CONTEXT_RUN]);
		$this->assertSame(0, $node[FlowRunContext::CONTEXT_BASE]);
		$this->assertSame(3, $node[FlowStateHandle::CONTEXT_KEY]->get(key: 'cursor'));
		$this->assertInstanceOf(FlowStateHandle::class, $node[FlowStateHandle::CONTEXT_KEY]);
	}//end testANodeContextCarriesTheLiveObjects()
}//end class
