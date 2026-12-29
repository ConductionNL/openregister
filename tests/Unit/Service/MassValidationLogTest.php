<?php

/**
 * MassValidationLog: the log lines of a mass validation run carry the run's numbers.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Service\MassValidationLog;
use OCA\OpenRegister\Service\ValidationChunkResult;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;

/**
 * Each step of a mass validation logs one line with the numbers an operator reads.
 *
 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-4
 */
#[CoversClass(MassValidationLog::class)]
#[UsesClass(ValidationChunkResult::class)]
final class MassValidationLogTest extends TestCase {

	/**
	 * The recording logger.
	 *
	 * @var AbstractLogger&object{lines: list<array{level: mixed, message: string, context: array<string, mixed>}>}
	 */
	private AbstractLogger $logger;

	protected function setUp(): void {
		$this->logger = new class extends AbstractLogger {
			/**
			 * The lines logged.
			 *
			 * @var list<array{level: mixed, message: string, context: array<string, mixed>}>
			 */
			public array $lines = [];

			public function log($level, \Stringable|string $message, array $context = []): void {
				$this->lines[] = ['level' => $level, 'message' => (string) $message, 'context' => $context];
			}//end log()
		};
	}//end setUp()

	private function log(): MassValidationLog {
		return new MassValidationLog($this->logger, ['batch_size' => 250, 'mode' => 'parallel', 'collect_errors' => true]);
	}//end log()

	/**
	 * The one line logged, without the file and line keys.
	 *
	 * @return array{level: mixed, message: string, context: array<string, mixed>}
	 */
	private function line(): array {
		$this->assertCount(1, $this->logger->lines);
		$line = $this->logger->lines[0];
		$this->assertArrayHasKey('file', $line['context']);
		unset($line['context']['file'], $line['context']['line']);
		return $line;
	}//end line()

	public function testTheStartCarriesTheTotalAndTheConfiguration(): void {
		$this->log()->start(1200);

		$line = $this->line();
		$this->assertSame('info', $line['level']);
		$this->assertStringContainsString('STARTING MASS VALIDATION', $line['message']);
		$this->assertSame(['totalObjects' => 1200, 'batchSize' => 250, 'mode' => 'parallel', 'collectErrors' => true], $line['context']);
	}//end testTheStartCarriesTheTotalAndTheConfiguration()

	public function testTheBatchCountEstimatesTwoSecondsABatch(): void {
		$this->log()->batchJobsCreated(5);

		$this->assertSame(['totalBatches' => 5, 'estimatedDuration' => '10s'], $this->line()['context']);
	}//end testTheBatchCountEstimatesTwoSecondsABatch()

	public function testProgressReportsTheBatchAndTheRate(): void {
		$this->log()->progress(
			['batchNumber' => 3],
			['processed' => 250, 'successful' => 240, 'failed' => 10, 'duration' => 0.8],
			['batches' => 5, 'processed' => 750]
		);

		$this->assertSame(
			[
				'batchNumber' => 3,
				'totalBatches' => 5,
				'processed' => 250,
				'successful' => 240,
				'failed' => 10,
				'batchDuration' => '800ms',
				'objectsPerSecond' => 312.5,
				'totalProcessed' => 750,
			],
			$this->line()['context']
		);
	}//end testProgressReportsTheBatchAndTheRate()

	public function testABatchWithoutDurationHasARateOfZero(): void {
		$this->log()->progress(
			['batchNumber' => 1],
			['processed' => 0, 'successful' => 0, 'failed' => 0, 'duration' => 0],
			['batches' => 1, 'processed' => 0]
		);

		$context = $this->line()['context'];
		$this->assertSame(0, $context['objectsPerSecond']);
		$this->assertSame('0ms', $context['batchDuration']);
	}//end testABatchWithoutDurationHasARateOfZero()

	public function testMemoryCleanupIsADebugLineInMegabytes(): void {
		$this->log()->cleanupMemory();

		$line = $this->line();
		$this->assertSame('debug', $line['level']);
		$this->assertMatchesRegularExpression('/^\d+(\.\d+)?MB$/', $line['context']['memoryUsage']);
		$this->assertMatchesRegularExpression('/^\d+(\.\d+)?MB$/', $line['context']['peakMemory']);
	}//end testMemoryCleanupIsADebugLineInMegabytes()

	public function testAChunkStartCountsFromOne(): void {
		$this->log()->chunkStart(1, [[['a'], ['b']], [['c'], ['d'], ['e']]]);

		$this->assertSame(['chunkIndex' => 2, 'totalChunks' => 2, 'batchesInChunk' => 3], $this->line()['context']);
	}//end testAChunkStartCountsFromOne()

	public function testAChunkDoneSumsTheObjectsOfItsBatches(): void {
		$result = new ValidationChunkResult(0, microtime(true), [['processed' => 100], ['processed' => 40]]);

		$this->log()->chunkDone($result, 640);

		$context = $this->line()['context'];
		$this->assertSame(1, $context['chunkIndex']);
		$this->assertSame(140, $context['objectsProcessed']);
		$this->assertSame(640, $context['totalProcessed']);
		$this->assertMatchesRegularExpression('/^\d+(\.\d+)?ms$/', $context['chunkTime']);
	}//end testAChunkDoneSumsTheObjectsOfItsBatches()
}//end class
