<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\BackgroundJob
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\BackgroundJob;

use InvalidArgumentException;
use OCA\OpenRegister\BackgroundJob\CalculationRecomputeJob;
use OCA\OpenRegister\BackgroundJob\RecordedJobRuntime;
use OCA\OpenRegister\Kernel\Contracts\CalculationRecomputeInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\JobRunRecordingInterface;
use OCA\OpenRegister\Kernel\Contracts\JobRunProgressInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * A recompute run names its register and schema, hands its argument to the recompute,
 * and reports the counts as progress when the recorder keeps progress.
 */
class CalculationRecomputeJobTest extends TestCase {
	/**
	 * Run the job's recorded work with the given argument.
	 *
	 * @param CalculationRecomputeJob $job      The job.
	 * @param mixed                   $argument The argument.
	 *
	 * @return void
	 */
	private function runRecorded(CalculationRecomputeJob $job, mixed $argument): void {
		(new ReflectionMethod(objectOrMethod: $job, method: 'runRecorded'))->invoke($job, $argument);
	}//end runRecorded()

	/**
	 * Arguments that do not name a register and a schema.
	 *
	 * @return array<string, array{0: mixed}>
	 */
	public static function unnamed(): array {
		return [
			'no argument' => [null],
			'a string' => ['woo/besluit'],
			'no schema' => [['register' => 3]],
			'no register' => [['schema' => 7]],
			'a null schema' => [['register' => 3, 'schema' => null]],
		];
	}//end unnamed()

	/**
	 * A run that does not name its register and schema is refused and recomputes nothing.
	 *
	 * @param mixed $argument The argument.
	 *
	 * @return void
	 */
	#[DataProvider('unnamed')]
	public function testARunWithoutRegisterAndSchemaIsRefused(mixed $argument): void {
		$recompute = $this->createMock(originalClassName: CalculationRecomputeInterface::class);
		$recompute->expects($this->never())->method('recomputeQueued');
		$runtime = new RecordedJobRuntime(
			time: $this->createMock(originalClassName: ITimeFactory::class),
			recorder: $this->createMock(originalClassName: JobRunRecordingInterface::class)
		);

		$this->expectException(exception: InvalidArgumentException::class);
		$this->runRecorded(job: new CalculationRecomputeJob(runtime: $runtime, recompute: $recompute), argument: $argument);
	}//end testARunWithoutRegisterAndSchemaIsRefused()

	/**
	 * The argument goes to the recompute as is, and its counts are reported as this job's progress.
	 *
	 * @return void
	 */
	public function testTheCountsAreReportedAsProgress(): void {
		$argument = ['register' => 3, 'schema' => 7, 'offset' => 200];
		$recompute = $this->createMock(originalClassName: CalculationRecomputeInterface::class);
		$recompute->expects($this->once())->method('recomputeQueued')->with($argument)->willReturn(['recomputed' => 40, 'failed' => 1]);
		$recorder = $this->createMockForIntersectionOfInterfaces(interfaces: [JobRunRecordingInterface::class, JobRunProgressInterface::class]);
		$recorder->expects($this->once())->method('progress')->with(CalculationRecomputeJob::class, ['recomputed' => 40, 'failed' => 1])->willReturn(true);
		$runtime = new RecordedJobRuntime(time: $this->createMock(originalClassName: ITimeFactory::class), recorder: $recorder);

		$this->runRecorded(job: new CalculationRecomputeJob(runtime: $runtime, recompute: $recompute), argument: $argument);
	}//end testTheCountsAreReportedAsProgress()

	/**
	 * A recorder that keeps no progress still lets the run recompute.
	 *
	 * @return void
	 */
	public function testARecorderWithoutProgressStillRecomputes(): void {
		$recompute = $this->createMock(originalClassName: CalculationRecomputeInterface::class);
		$recompute->expects($this->once())->method('recomputeQueued')->willReturn(['recomputed' => 0]);
		$runtime = new RecordedJobRuntime(
			time: $this->createMock(originalClassName: ITimeFactory::class),
			recorder: $this->createMock(originalClassName: JobRunRecordingInterface::class)
		);

		$job = new CalculationRecomputeJob(runtime: $runtime, recompute: $recompute);
		$this->runRecorded(job: $job, argument: ['register' => 'woo', 'schema' => 'besluit']);
	}//end testARecorderWithoutProgressStillRecomputes()
}//end class
