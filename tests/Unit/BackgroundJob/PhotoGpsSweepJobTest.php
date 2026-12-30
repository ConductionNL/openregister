<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The queued job runs the sweep once.
 *
 * @spec openspec/specs/integration-photos/spec.md#requirement-optional-gps-stripping
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\BackgroundJob;

use OCA\OpenRegister\BackgroundJob\PhotoGpsSweepJob;
use OCA\OpenRegister\Service\Photos\PhotoGpsSweep;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for PhotoGpsSweepJob.
 */
#[CoversClass(PhotoGpsSweepJob::class)]
final class PhotoGpsSweepJobTest extends TestCase {

	/**
	 * Executing the job runs the sweep exactly once.
	 *
	 * @return void
	 */
	public function testTheJobRunsTheSweep(): void {
		$sweep = $this->createMock(originalClassName: PhotoGpsSweep::class);
		$sweep->expects($this->once())->method('run')->willReturn(3);

		$job = new PhotoGpsSweepJob(time: $this->createMock(originalClassName: ITimeFactory::class), sweep: $sweep);
		(new \ReflectionMethod($job, 'run'))->invoke($job, null);
	}//end testTheJobRunsTheSweep()
}//end class
