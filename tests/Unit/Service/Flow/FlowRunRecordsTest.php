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
use OCA\OpenRegister\Service\Flow\FlowRunCancellation;
use OCA\OpenRegister\Service\Flow\FlowRunGuardFactory;
use OCA\OpenRegister\Service\Flow\FlowRunQueuer;
use OCA\OpenRegister\Service\Flow\FlowRunRecords;
use OCA\OpenRegister\Service\Flow\FlowRunResultWriter;
use OCA\OpenRegister\Service\Flow\FlowRunRowWriter;
use OCA\OpenRegister\Service\Flow\FlowStateBinding;
use OCA\OpenRegister\Service\Flow\FlowStepHistory;
use OCA\OpenRegister\Service\Flow\FlowWalkFailure;
use ReflectionProperty;
use RuntimeException;

/**
 * @spec openspec/specs/flow-runs/spec.md
 */
class FlowRunRecordsTest extends TestCase {
	private FlowRunMapperInterface $mapper;

	protected function setUp(): void {
		$this->mapper = $this->createMock(FlowRunMapperInterface::class);
		$this->mapper->method('update')->willReturnArgument(0);
	}

	private function records(?IAppConfig $appConfig = null): FlowRunRecords {
		return new FlowRunRecords(
			stores: new FlowRunStores(mapper: $this->mapper, stateMapper: $this->createMock(FlowStateMapperInterface::class)),
			walk: new FlowRunWalkServices(engine: $this->createMock(FlowEngine::class), registry: $this->createMock(FlowNodeRegistryInterface::class), appConfig: $appConfig),
			logger: $this->createMock(LoggerInterface::class),
			container: $this->createMock(ContainerInterface::class)
		);
	}

	private function goneMinutes(FlowRunCancellation $cancellation): int {
		return (new ReflectionProperty(FlowRunCancellation::class, 'goneMinutes'))->getValue($cancellation);
	}

	public function testEveryPartIsBuilt(): void {
		$records = $this->records();

		$this->assertInstanceOf(FlowRunRowWriter::class, $records->rows());
		$this->assertInstanceOf(FlowStateBinding::class, $records->flowState());
		$this->assertInstanceOf(FlowStepHistory::class, $records->stepHistory());
		$this->assertInstanceOf(FlowRunResultWriter::class, $records->resultWriter());
		$this->assertInstanceOf(FlowWalkFailure::class, $records->failure());
		$this->assertInstanceOf(FlowRunQueuer::class, $records->queuer());
		$this->assertInstanceOf(FlowRunGuardFactory::class, $records->guards());
	}

	public function testTheRowWriterWritesThroughTheRunMapper(): void {
		$this->mapper->expects($this->once())->method('update');

		$run = new FlowRun();
		$this->records()->rows()->setRunning(run: $run);

		$this->assertSame(FlowRun::STATUS_RUNNING, $run->getStatus());
	}

	public function testTheFailurePathFailsTheRunThroughTheRunMapper(): void {
		$run = $this->records()->failure()->failWalk(run: new FlowRun(), error: new RuntimeException('broke'));

		$this->assertSame(FlowRun::STATUS_FAILED, $run->getStatus());
		$this->assertSame('broke', $run->getError());
	}

	public function testWithoutAppConfigARunIsGoneAfterFifteenMinutes(): void {
		$this->assertSame(15, $this->goneMinutes($this->records()->cancellation()));
		$this->assertSame(15, FlowRunRecords::DEFAULT_STALE_MINUTES);
	}

	public function testTheInstanceSettingDecidesWhenARunIsGone(): void {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->expects($this->once())->method('getValueString')
			->with('openregister', 'flow_run_stale_minutes', '15')
			->willReturn('40');

		$this->assertSame(40, $this->goneMinutes($this->records($appConfig)->cancellation()));
	}
}
