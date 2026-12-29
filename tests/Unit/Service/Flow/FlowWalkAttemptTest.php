<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowRunMapperInterface;
use OCA\OpenRegister\Db\FlowStateMapperInterface;
use OCA\OpenRegister\Service\Flow\FlowEngine;
use OCA\OpenRegister\Service\Flow\FlowNodeRegistryInterface;
use OCA\OpenRegister\Service\Flow\FlowRunStores;
use OCA\OpenRegister\Service\Flow\FlowRunWalkServices;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Service\Flow\FlowRunOrigin;
use OCA\OpenRegister\Service\Flow\FlowRunRecords;
use OCA\OpenRegister\Service\Flow\FlowRunStart;
use OCA\OpenRegister\Service\Flow\FlowStepDispatcher;
use OCA\OpenRegister\Service\Flow\FlowStreamWalk;
use OCA\OpenRegister\Service\Flow\FlowWalkAttempt;
use RuntimeException;
use Symfony\Component\Workflow\MarkingStore\MethodMarkingStore;

/**
 * @spec openspec/specs/flow-runs/spec.md
 */
class FlowWalkAttemptTest extends TestCase {
	private function start(): FlowRunStart {
		return new FlowRunStart(flow: [], store: new MethodMarkingStore(false, 'marking'), subject: new \stdClass(), dispatcher: $this->createMock(FlowStepDispatcher::class));
	}

	private function records(FlowEngine $engine, FlowRunMapperInterface $mapper): FlowRunRecords {
		return new FlowRunRecords(
			stores: new FlowRunStores(mapper: $mapper, stateMapper: $this->createMock(FlowStateMapperInterface::class)),
			walk: new FlowRunWalkServices(engine: $engine, registry: $this->createMock(FlowNodeRegistryInterface::class)),
			logger: $this->createMock(LoggerInterface::class),
			container: $this->createMock(ContainerInterface::class)
		);
	}

	public function testAnEngineErrorReleasesTheWalkAndFailsTheRun(): void {
		$engine = $this->createMock(FlowEngine::class);
		$engine->method('run')->willThrowException(new RuntimeException('engine broke'));
		$mapper = $this->createMock(FlowRunMapperInterface::class);
		$mapper->method('update')->willReturnArgument(0);
		$records = $this->records(engine: $engine, mapper: $mapper);
		$start = $this->start();
		$walk = $this->createMock(FlowStreamWalk::class);
		$walk->expects($this->once())->method('finalize')->with(false, FlowRun::STATUS_FAILED);

		$run = (new FlowWalkAttempt(engine: $engine, records: $records))
			->walk(run: new FlowRun(), start: $start, origin: new FlowRunOrigin(items: []), walk: $walk);

		$this->assertSame(FlowRun::STATUS_FAILED, $run->getStatus());
		$this->assertSame('engine broke', $run->getError());
	}

	public function testTheEnginesResultIsWrittenBack(): void {
		$engine = $this->createMock(FlowEngine::class);
		$engine->expects($this->once())->method('run')->willReturn(['status' => FlowRun::STATUS_COMPLETED, 'log' => [], 'items' => [], 'context' => []]);
		$mapper = $this->createMock(FlowRunMapperInterface::class);
		$mapper->expects($this->once())->method('update')->willReturnArgument(0);

		$run = (new FlowWalkAttempt(engine: $engine, records: $this->records(engine: $engine, mapper: $mapper)))
			->walk(run: new FlowRun(), start: $this->start(), origin: new FlowRunOrigin(items: []), walk: null);

		$this->assertSame(FlowRun::STATUS_COMPLETED, $run->getStatus());
	}
}
