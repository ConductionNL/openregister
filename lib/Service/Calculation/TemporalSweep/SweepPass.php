<?php

/**
 * OpenRegister SweepPass
 *
 * One run of the temporal sweep over every schema: the registers, the page budget and the summary.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Calculation\TemporalSweep
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/temporal-sweep-paged/specs/dsar-deadline-escalation/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Calculation\TemporalSweep;

/**
 * The state one sweep run carries from schema to schema.
 *
 * @spec openspec/changes/temporal-sweep-paged/specs/dsar-deadline-escalation/spec.md
 */
final class SweepPass {

	/**
	 * Constructor.
	 *
	 * @param array              $registers Every register, to find a schema's own.
	 * @param SweepPages         $pages     The page budget of the run.
	 * @param int                $offset    The row offset to start the first schema at.
	 * @param array<string, int> $summary   The run's summary counters.
	 */
	public function __construct(
		public readonly array $registers,
		public readonly SweepPages $pages,
		private int $offset,
		public array $summary,
	) {
	}//end __construct()

	/**
	 * The offset to start the next schema at: the stored one for the first, zero after.
	 *
	 * @return int
	 *
	 * @spec openspec/changes/temporal-sweep-paged/specs/dsar-deadline-escalation/spec.md
	 */
	public function takeOffset(): int {
		$offset       = $this->offset;
		$this->offset = 0;
		return $offset;
	}//end takeOffset()

	/**
	 * Add a table's counters to the summary.
	 *
	 * @param array<string, int> $counts The table's counters.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/temporal-sweep-paged/specs/dsar-deadline-escalation/spec.md
	 */
	public function add(array $counts): void {
		foreach ($counts as $counter => $count) {
			$this->summary[$counter] += $count;
		}
	}//end add()
}//end class
