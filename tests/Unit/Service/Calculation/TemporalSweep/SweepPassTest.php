<?php

/**
 * Tests for SweepPass, the state one temporal sweep run carries from schema to schema.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Calculation\TemporalSweep
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Calculation\TemporalSweep;

use OCA\OpenRegister\Service\Calculation\TemporalSweep\SweepPages;
use OCA\OpenRegister\Service\Calculation\TemporalSweep\SweepPass;
use PHPUnit\Framework\TestCase;

/**
 * The stored offset applies to the first schema only, and table counters add up in the summary.
 *
 * @spec openspec/changes/temporal-sweep-paged/specs/dsar-deadline-escalation/spec.md
 */
final class SweepPassTest extends TestCase {

	/**
	 * The first takeOffset() returns the stored offset; every later one returns zero.
	 *
	 * @return void
	 */
	public function testOffsetAppliesToTheFirstSchemaOnly(): void {
		$pass = new SweepPass(registers: [], pages: new SweepPages(), offset: 250, summary: []);

		self::assertSame(expected: 250, actual: $pass->takeOffset());
		self::assertSame(expected: 0, actual: $pass->takeOffset());
		self::assertSame(expected: 0, actual: $pass->takeOffset());
	}//end testOffsetAppliesToTheFirstSchemaOnly()

	/**
	 * Each table's counters are added to the run's summary, counter by counter.
	 *
	 * @return void
	 */
	public function testAddSumsCountersIntoTheSummary(): void {
		$pass = new SweepPass(registers: [], pages: new SweepPages(), offset: 0, summary: ['checked' => 1, 'escalated' => 0]);

		$pass->add(counts: ['checked' => 10, 'escalated' => 2]);
		$pass->add(counts: ['checked' => 5]);

		self::assertSame(expected: ['checked' => 16, 'escalated' => 2], actual: $pass->summary);
	}//end testAddSumsCountersIntoTheSummary()

	/**
	 * The registers and the page budget are carried unchanged.
	 *
	 * @return void
	 */
	public function testCarriesRegistersAndPages(): void {
		$pages = new SweepPages(pagesLeft: 3);
		$pass  = new SweepPass(registers: ['r1' => 'one'], pages: $pages, offset: 0, summary: []);

		self::assertSame(expected: ['r1' => 'one'], actual: $pass->registers);
		self::assertSame(expected: $pages, actual: $pass->pages);
	}//end testCarriesRegistersAndPages()
}//end class
