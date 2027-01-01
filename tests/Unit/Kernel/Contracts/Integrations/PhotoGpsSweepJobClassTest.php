<?php

/**
 * PhotoGpsSweepJobClass: the constant names the photo GPS sweep job.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Integrations
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Integrations;

use OCA\OpenRegister\BackgroundJob\PhotoGpsSweepJob;
use OCA\OpenRegister\Kernel\Contracts\Integrations\PhotoGpsSweepJobClass;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

#[CoversClass(\OCA\OpenRegister\Kernel\Contracts\Integrations\PhotoGpsSweepJobClass::class)]
final class PhotoGpsSweepJobClassTest extends TestCase {

	/**
	 * The constant is the job's class name, so turning GPS stripping on queues the same job as before.
	 *
	 * @return void
	 */
	public function testTheConstantIsTheJobClass(): void {
		self::assertSame(expected: PhotoGpsSweepJob::class, actual: PhotoGpsSweepJobClass::NAME);
		self::assertTrue(condition: class_exists(PhotoGpsSweepJobClass::NAME));
	}//end testTheConstantIsTheJobClass()

	/**
	 * A holder of one constant: its constructor is private.
	 *
	 * @return void
	 */
	public function testItIsNotInstantiable(): void {
		self::assertFalse(condition: (new ReflectionClass(PhotoGpsSweepJobClass::class))->isInstantiable());
	}//end testItIsNotInstantiable()
}//end class
