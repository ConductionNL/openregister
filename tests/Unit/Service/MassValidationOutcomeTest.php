<?php

/**
 * The mass validation outcome reads the run's start readings when it finishes.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/settings-management/spec.md#requirement-mass-validation-must-orchestrate-batch-jobs-over-all-objects-with-serial-or-parallel-processing
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Kernel\Contracts\AppSettingsInterface;
use OCA\OpenRegister\Service\MassValidationOutcome;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Service\MassValidationOutcome::class)]
final class MassValidationOutcomeTest extends TestCase {

	private const CONFIG = ['mode' => 'serial', 'max_objects' => 0, 'batch_size' => 100, 'collect_errors' => true];

	/**
	 * An outcome over ten objects whose settings format bytes as "<n> B".
	 *
	 * @param LoggerInterface|null $logger The logger, a mock when none is given.
	 *
	 * @return MassValidationOutcome The outcome.
	 */
	private function outcome(?LoggerInterface $logger = null): MassValidationOutcome {
		$settings = $this->createMock(AppSettingsInterface::class);
		$settings->method('formatBytes')->willReturnCallback(static fn (int $bytes): string => $bytes . ' B');

		return new MassValidationOutcome(
			settings: $settings,
			logger: ($logger ?? $this->createMock(LoggerInterface::class)),
			config: self::CONFIG,
			totalObjects: 10
		);
	}

	public function testTheStartReadingsGivenToFinishSetTheDurationAndMemoryFigures(): void {
		$outcome = $this->outcome();
		$outcome->addBatch(['processed' => 10, 'successful' => 10, 'failed' => 0, 'errors' => []]);

		$result = $outcome->finish(start: ['time' => (microtime(true) - 20.0), 'memory' => 1024, 'peak' => 0]);

		$this->assertGreaterThanOrEqual(20.0, $result['stats']['duration_seconds']);
		$this->assertLessThan(60.0, $result['stats']['duration_seconds']);
		$this->assertGreaterThan(0, $result['stats']['objects_per_second']);
		$this->assertSame(1024, $result['memory_usage']['start_memory']);
		$this->assertSame($result['memory_usage']['end_memory'] - 1024, $result['memory_usage']['memory_used']);
		$this->assertSame(($result['memory_usage']['end_memory'] - 1024) . ' B', $result['memory_usage']['formatted']['actual_used']);
	}

	public function testAStartPeakAboveTheCurrentPeakIsTheReportedPeak(): void {
		$peak = (memory_get_peak_usage(true) + (64 * 1024 * 1024));

		$result = $this->outcome()->finish(start: ['time' => microtime(true), 'memory' => 0, 'peak' => $peak]);

		$this->assertSame($peak, $result['memory_usage']['peak_memory']);
	}

	public function testTheResultKeepsTheTotalAndTheConfigurationFromTheConstructor(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('info')->with(
			'[SettingsService] ✅ MASS VALIDATION COMPLETED',
			$this->callback(static fn (array $context): bool => $context['mode'] === 'serial' && $context['total'] === 4)
		);
		$outcome = $this->outcome(logger: $logger);
		$outcome->addBatch(['processed' => 4, 'successful' => 3, 'failed' => 1, 'errors' => [['id' => 'x']]]);

		$result = $outcome->finish(start: ['time' => microtime(true), 'memory' => 0, 'peak' => 0]);

		$this->assertSame(10, $result['stats']['total_objects']);
		$this->assertSame(self::CONFIG, $result['config_used']);
		$this->assertTrue($result['success']);
		$this->assertSame('Mass validation completed with 1 errors out of 10 objects (3 successful)', $result['message']);
		$this->assertSame([['id' => 'x']], $result['errors']);
	}
}//end class
