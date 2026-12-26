<?php

/**
 * OpenRegister SweepRun
 *
 * The sweep of one schema table: what it reads, where, and what it counted.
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

use OCA\OpenRegister\Db\MagicMapper\MagicTableRowReaderInterface;

/**
 * One table being swept page by page, with the counters it adds to the summary.
 *
 * @spec openspec/changes/temporal-sweep-paged/specs/dsar-deadline-escalation/spec.md
 */
final class SweepRun {

	/**
	 * The evaluated, rewritten and error counts of this table.
	 *
	 * @var array<string, int>
	 */
	public array $counts = [];

	/**
	 * The lifecycle field and its terminal states.
	 *
	 * @var array
	 */
	public array $terminals = [];

	/**
	 * Constructor.
	 *
	 * @param SweepTarget                  $target The register, schema and calculations.
	 * @param MagicTableRowReaderInterface $rows   Reads the table's rows.
	 * @param SweepPages                   $pages  Start offset and page budget.
	 */
	public function __construct(
		public readonly SweepTarget $target,
		public readonly MagicTableRowReaderInterface $rows,
		public readonly SweepPages $pages,
	) {
	}//end __construct()

	/**
	 * Add one to a counter.
	 *
	 * @param string $counter The counter's name.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/temporal-sweep-paged/specs/dsar-deadline-escalation/spec.md
	 */
	public function count(string $counter): void {
		$this->counts[$counter] = (($this->counts[$counter] ?? 0) + 1);
	}//end count()
}//end class
