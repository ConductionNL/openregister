<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Service\Flow\FlowNodeRegistryInterface;
use OCA\OpenRegister\Service\Flow\FlowRunGuard;
use OCA\OpenRegister\Service\Flow\FlowRunMarkingStore;
use OCA\OpenRegister\Service\Flow\FlowRunPass;
use OCA\OpenRegister\Service\Flow\FlowRunStartBuilder;
use OCA\OpenRegister\Service\Flow\PreviewStepDispatcher;
use OCA\OpenRegister\Service\Flow\RegistryStepDispatcher;
use PHPUnit\Framework\TestCase;
use stdClass;

/**
 * @spec openspec/specs/flow-runs/spec.md
 */
class FlowRunStartBuilderTest extends TestCase {
	private function pass(array $context): FlowRunPass {
		$run = new FlowRun();
		$run->setContext($context);

		return new FlowRunPass(run: $run, flow: ['nodes' => []], subject: new stdClass());
	}

	private function builder(): FlowRunStartBuilder {
		return new FlowRunStartBuilder(registry: $this->createMock(FlowNodeRegistryInterface::class));
	}

	public function testANormalRunDispatchesForReal(): void {
		$pass = $this->pass([]);
		$start = $this->builder()->startFor(pass: $pass, guard: $this->createMock(FlowRunGuard::class));

		$this->assertInstanceOf(RegistryStepDispatcher::class, $start->dispatcher);
		$this->assertInstanceOf(FlowRunMarkingStore::class, $start->store);
		$this->assertSame(['nodes' => []], $start->flow);
		$this->assertSame($pass->subject, $start->subject);
	}

	public function testADryRunDispatchesThroughThePreview(): void {
		$start = $this->builder()->startFor(pass: $this->pass(['mode' => 'dry-run']), guard: $this->createMock(FlowRunGuard::class));

		$this->assertInstanceOf(PreviewStepDispatcher::class, $start->dispatcher);
	}

	public function testDispatcherForIsTheGuardedOne(): void {
		$this->assertInstanceOf(RegistryStepDispatcher::class, $this->builder()->dispatcherFor(guard: $this->createMock(FlowRunGuard::class)));
	}
}
