<?php

/**
 * ReconcileDeclaredBackgroundJobs names itself for occ.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Repair
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Repair;

use OCA\OpenRegister\Repair\ReconcileDeclaredBackgroundJobs;
use OCP\BackgroundJob\IJobList;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * The step name; the reconciliation itself is covered by the golden test.
 */
class ReconcileDeclaredBackgroundJobsNameTest extends TestCase {

	public function testTheStepNameIsWhatOccPrints(): void {
		$step = new ReconcileDeclaredBackgroundJobs(
			$this->createMock(IJobList::class),
			$this->createMock(ContainerInterface::class),
			$this->createMock(LoggerInterface::class)
		);

		$this->assertSame(
			'Register OpenRegister background jobs declared in info.xml but missing from the job list',
			$step->getName()
		);
	}

	/**
	 * An info.xml that cannot be read yields false, not a parse of an empty string.
	 */
	public function testAnUnreadableInfoXmlParsesToFalse(): void {
		$parse = new \ReflectionMethod(ReconcileDeclaredBackgroundJobs::class, 'parsedInfoXml');

		set_error_handler(static fn (): bool => true);
		try {
			$result = $parse->invoke(null, sys_get_temp_dir() . '/cov5-no-such-dir/info.xml');
		} finally {
			restore_error_handler();
		}

		$this->assertFalse($result);
	}

	/**
	 * A readable but malformed info.xml also yields false.
	 */
	public function testAMalformedInfoXmlParsesToFalse(): void {
		$path = tempnam(sys_get_temp_dir(), 'cov5');
		file_put_contents($path, '<info><background-jobs>');
		$parse = new \ReflectionMethod(ReconcileDeclaredBackgroundJobs::class, 'parsedInfoXml');

		try {
			$this->assertFalse($parse->invoke(null, $path));
		} finally {
			unlink($path);
		}
	}
}
