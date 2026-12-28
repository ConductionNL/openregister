<?php

/**
 * Unit tests for AppImportJobRun: an app import under its own import job id.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Configuration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Configuration;

use OCA\OpenRegister\Kernel\Contracts\Value\AppImport;
use OCA\OpenRegister\Service\Configuration\AppImportJobRecorder;
use OCA\OpenRegister\Service\Configuration\AppImportJobRun;
use OCA\OpenRegister\Service\Configuration\FinishedImportJob;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Locks how AppImportJobRun begins, ends and records the job of an app import.
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-an-app-configuration-import-must-run-under-its-own-import-job-id
 */
#[CoversClass(AppImportJobRun::class)]
#[UsesClass(AppImport::class)]
#[UsesClass(FinishedImportJob::class)]
final class AppImportJobRunTest extends TestCase
{

	private static function import(): AppImport {
		return new AppImport(appId: 'demo', data: [], version: '1.2.0', force: false);
	}//end import()

	public function testWithoutARecorderTheImportRunsAndNamesNoJob(): void {
		$result = (new AppImportJobRun(recorder: null))->run(import: self::import(), importJson: fn (): array => ['objects' => [1]]);

		$this->assertSame(['objects' => [1], 'importJobId' => null], $result);
	}//end testWithoutARecorderTheImportRunsAndNamesNoJob()

	public function testTheImportRunsInsideItsJobAndTheRecordedJobIsReturned(): void {
		$steps = [];
		$recorder = $this->createMock(AppImportJobRecorder::class);
		$recorder->method('begin')->willReturnCallback(
			function () use (&$steps): string {
				$steps[] = 'begin';
				return 'job-1';
			}
		);
		$recorder->method('end')->willReturnCallback(
			function () use (&$steps): void {
				$steps[] = 'end';
			}
		);
		$recorder->expects($this->once())->method('recordFinished')->with(
			$this->callback(
				fn (FinishedImportJob $job): bool => [$job->appId, $job->importJobId, $job->version, $job->objectsWritten] === ['demo', 'job-1', '1.2.0', 2]
			)
		)->willReturn(true);

		$result = (new AppImportJobRun(recorder: $recorder))->run(
			import: self::import(),
			importJson: function () use (&$steps): array {
				$steps[] = 'import';
				return ['objects' => ['a', 'b']];
			}
		);

		$this->assertSame(['begin', 'import', 'end'], $steps);
		$this->assertSame('job-1', $result['importJobId']);
	}//end testTheImportRunsInsideItsJobAndTheRecordedJobIsReturned()

	public function testAJobTheRecorderDidNotKeepIsNotNamed(): void {
		$recorder = $this->createMock(AppImportJobRecorder::class);
		$recorder->method('begin')->willReturn('job-2');
		$recorder->method('recordFinished')->willReturn(false);

		$result = (new AppImportJobRun(recorder: $recorder))->run(import: self::import(), importJson: fn (): array => []);

		$this->assertNull($result['importJobId']);
	}//end testAJobTheRecorderDidNotKeepIsNotNamed()

	public function testAThrowingImportStillEndsItsJob(): void {
		$recorder = $this->createMock(AppImportJobRecorder::class);
		$recorder->method('begin')->willReturn('job-3');
		$recorder->expects($this->once())->method('end');
		$recorder->expects($this->never())->method('recordFinished');

		$this->expectException(RuntimeException::class);
		(new AppImportJobRun(recorder: $recorder))->run(
			import: self::import(),
			importJson: function (): array {
				throw new RuntimeException('import failed');
			}
		);
	}//end testAThrowingImportStillEndsItsJob()
}//end class
