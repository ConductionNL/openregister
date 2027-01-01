<?php

/**
 * Unit tests for the database query timer.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Observability
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Observability;

use OCA\OpenRegister\Service\Observability\DatabaseQueryTimer;
use OCA\OpenRegister\Service\Observability\RequestMetricsRecorder;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The database query timer: duration per operation, slow queries counted and logged.
 */
#[CoversClass(\OCA\OpenRegister\Service\Observability\DatabaseQueryTimer::class)]
final class DatabaseQueryTimerTest extends TestCase {

	/**
	 * The timer is what the object mapper asks for through the Kernel contract, and the wiring binds it.
	 *
	 * @return void
	 */
	public function testTheTimerAnswersTheKernelContract(): void {
		$this->assertInstanceOf(\OCA\OpenRegister\Kernel\Contracts\QueryTimerInterface::class, $this->timer(recorder: $this->createMock(RequestMetricsRecorder::class), logger: $this->createMock(LoggerInterface::class)));

		$wiring = (string) file_get_contents(__DIR__ . '/../../../../lib/AppHost/ObservabilityWiring.php');
		$this->assertStringContainsString('(new DirectServiceAliases())->aliasAll(context: $context, bindings: [QueryTimerInterface::class => DatabaseQueryTimer::class])', $wiring);
		$mapper = (string) file_get_contents(__DIR__ . '/../../../../lib/Db/MagicMapper.php');
		$this->assertStringContainsString('container->get(QueryTimerInterface::class)', $mapper);
	}//end testTheTimerAnswersTheKernelContract()

	/**
	 * A fast query is counted, not slow, and nothing is logged; its result is passed through.
	 *
	 * @return void
	 */
	public function testAFastQueryIsCountedAndReturned(): void {
		$recorder = $this->createMock(RequestMetricsRecorder::class);
		$recorder->expects($this->once())->method('recordQuery')->with('select', $this->lessThan(1000), false);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');

		$result = $this->timer(recorder: $recorder, logger: $logger)->measure(operation: 'select', run: static fn (): string => 'row');

		$this->assertSame('row', $result);
	}//end testAFastQueryIsCountedAndReturned()

	/**
	 * A query at or over the threshold counts as slow and is logged with duration_ms, query_type and table.
	 *
	 * @return void
	 */
	public function testASlowQueryIsCountedAndLogged(): void {
		$recorder = $this->createMock(RequestMetricsRecorder::class);
		$recorder->expects($this->once())->method('recordQuery')->with('update', 1500, true);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'[Observability] slow database query',
			['duration_ms' => 1500, 'query_type' => 'update', 'table' => 'openregister_table_1_2']
		);

		$this->timer(recorder: $recorder, logger: $logger)->record(operation: 'update', durationMs: 1500, table: static fn (): string => 'openregister_table_1_2');
	}//end testASlowQueryIsCountedAndLogged()

	/**
	 * The threshold comes from app config; a table that cannot be told is logged as unknown.
	 *
	 * @return void
	 */
	public function testTheThresholdIsConfigurable(): void {
		$recorder = $this->createMock(RequestMetricsRecorder::class);
		$recorder->expects($this->once())->method('recordQuery')->with('select', 60, true);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with($this->anything(), $this->callback(static fn (array $context): bool => $context['table'] === 'unknown'));

		$timer = $this->timer(recorder: $recorder, logger: $logger, thresholdMs: 50);
		$timer->record(operation: 'select', durationMs: 60, table: static fn (): string => throw new RuntimeException('no table'));

		$this->assertSame(50, $timer->thresholdMs());
	}//end testTheThresholdIsConfigurable()

	/**
	 * A query that throws is still timed, and the exception reaches the caller.
	 *
	 * @return void
	 */
	public function testAThrowingQueryIsStillTimed(): void {
		$recorder = $this->createMock(RequestMetricsRecorder::class);
		$recorder->expects($this->once())->method('recordQuery')->with('delete', $this->anything(), false);

		$this->expectException(RuntimeException::class);
		$this->timer(recorder: $recorder)->measure(operation: 'delete', run: static fn () => throw new RuntimeException('constraint'));
	}//end testAThrowingQueryIsStillTimed()

	/**
	 * A metrics fault never fails the query.
	 *
	 * @return void
	 */
	public function testARecorderFaultIsSwallowed(): void {
		$recorder = $this->createMock(RequestMetricsRecorder::class);
		$recorder->method('recordQuery')->willThrowException(new RuntimeException('apcu gone'));

		$this->assertSame(7, $this->timer(recorder: $recorder)->measure(operation: 'insert', run: static fn (): int => 7));
	}//end testARecorderFaultIsSwallowed()

	/**
	 * The timer under test.
	 *
	 * @param RequestMetricsRecorder $recorder    The recorder.
	 * @param LoggerInterface|null   $logger      The logger.
	 * @param int                    $thresholdMs The configured threshold.
	 *
	 * @return DatabaseQueryTimer
	 */
	private function timer(RequestMetricsRecorder $recorder, ?LoggerInterface $logger = null, int $thresholdMs = 1000): DatabaseQueryTimer {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueInt')->with('openregister', 'db_slow_query_threshold_ms', 1000)->willReturn($thresholdMs);

		return new DatabaseQueryTimer(
			recorder: $recorder,
			appConfig: $appConfig,
			logger: $logger ?? $this->createMock(LoggerInterface::class)
		);
	}//end timer()
}//end class
