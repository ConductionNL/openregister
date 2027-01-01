<?php

/**
 * Tests that the photo GPS sweep's job handle names the job class.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Kernel
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/integration-photos/spec.md#requirement-optional-gps-stripping
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Kernel;

use OCA\OpenRegister\BackgroundJob\PhotoGpsSweepJob;
use OCA\OpenRegister\Kernel\Contracts\Integrations\PhotoGpsSweepJobHandle;
use OCP\BackgroundJob\QueuedJob;
use PHPUnit\Framework\TestCase;

/**
 * The settings enqueue the sweep by a string; it has to be the job's class.
 */
final class PhotoGpsSweepJobHandleTest extends TestCase {

	public function testTheHandleIsTheSweepJobClass(): void {
		$this->assertSame(PhotoGpsSweepJob::class, PhotoGpsSweepJobHandle::PHOTO_GPS_SWEEP);
		$this->assertContains(QueuedJob::class, class_parents(PhotoGpsSweepJobHandle::PHOTO_GPS_SWEEP));
	}//end testTheHandleIsTheSweepJobClass()
}//end class
