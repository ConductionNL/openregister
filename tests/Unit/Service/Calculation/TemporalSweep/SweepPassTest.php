<?php

/**
 * SweepPass unit tests
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Calculation\TemporalSweep
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Calculation\TemporalSweep;

use OCA\OpenRegister\Service\Calculation\TemporalSweep\SweepPages;
use OCA\OpenRegister\Service\Calculation\TemporalSweep\SweepPass;
use PHPUnit\Framework\TestCase;

/**
 * One sweep pass hands out its starting offset once and adds each page's counts to its summary.
 *
 * @spec openspec/changes/temporal-sweep-paged/specs/dsar-deadline-escalation/spec.md
 */
class SweepPassTest extends TestCase {

	/**
	 * The starting offset is given once; after that the pass starts at zero.
	 *
	 * @return void
	 */
	public function testTheOffsetIsTakenOnce(): void {
		$pass = new SweepPass(['r1'], new SweepPages(), 40, ['updated' => 0]);

		$this->assertSame(40, $pass->takeOffset());
		$this->assertSame(0, $pass->takeOffset());
	}//end testTheOffsetIsTakenOnce()

	/**
	 * Each page's counts are added per counter, and the registers and pages stay as given.
	 *
	 * @return void
	 */
	public function testCountsAreAddedPerCounter(): void {
		$pages = new SweepPages(3);
		$pass  = new SweepPass(['r1', 'r2'], $pages, 0, ['updated' => 1, 'failed' => 0]);

		$pass->add(['updated' => 4, 'failed' => 2]);
		$pass->add(['updated' => 5]);

		$this->assertSame(['updated' => 10, 'failed' => 2], $pass->summary);
		$this->assertSame(['r1', 'r2'], $pass->registers);
		$this->assertSame($pages, $pass->pages);
	}//end testCountsAreAddedPerCounter()
}//end class
