<?php

/**
 * SeedRun unit tests.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Configuration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Configuration;

use OCA\OpenRegister\Service\Configuration\SeedReport;
use OCA\OpenRegister\Service\Configuration\SeedRun;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A seed run carries its directory, digest and moment into the report built on it.
 */
#[CoversClass(SeedRun::class)]
#[UsesClass(SeedReport::class)]
final class SeedRunTest extends TestCase {

	/**
	 * The run keeps the three values it was given.
	 *
	 * @return void
	 */
	public function testKeepsItsDirectoryDigestAndMoment(): void {
		$run = new SeedRun(directory: '/seed', digest: 'abc', moment: '2027-01-02T10:00:00+00:00');

		$this->assertSame('/seed', $run->directory);
		$this->assertSame('abc', $run->digest);
		$this->assertSame('2027-01-02T10:00:00+00:00', $run->moment);
	}//end testKeepsItsDirectoryDigestAndMoment()

	/**
	 * A report built on a run reads the run's directory, digest and moment, and
	 * names them in its array form.
	 *
	 * @return void
	 */
	public function testAReportReadsTheRunItWasBuiltOn(): void {
		$report = new SeedReport(run: new SeedRun(directory: '/other', digest: 'd9', moment: 'm1'), files: []);

		$this->assertSame('/other', $report->directory);
		$this->assertSame('d9', $report->digest);
		$this->assertSame('m1', $report->moment);
		$array = $report->toArray();
		$this->assertSame('d9', $array['digest']);
		$this->assertSame('m1', $array['moment']);
	}//end testAReportReadsTheRunItWasBuiltOn()
}//end class
