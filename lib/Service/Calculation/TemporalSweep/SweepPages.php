<?php

/**
 * OpenRegister SweepPages
 *
 * Where the temporal sweep reads its next page of a schema table, and how many
 * pages it may still read in this run.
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
 * The page position in one schema table and the page budget of the whole run.
 *
 * @spec openspec/changes/temporal-sweep-paged/specs/dsar-deadline-escalation/spec.md
 */
final class SweepPages {

	/**
	 * The row offset of the next page.
	 *
	 * @var int
	 */
	public int $offset = 0;

	/**
	 * Whether the last table was read to its end.
	 *
	 * @var bool
	 */
	public bool $complete = false;

	/**
	 * Constructor.
	 *
	 * @param int $pagesLeft Pages this run may still read, over every table.
	 */
	public function __construct(
		private int $pagesLeft=PHP_INT_MAX,
	) {
	}//end __construct()

	/**
	 * Start reading a table at a row offset.
	 *
	 * @param int $offset The offset of the first row to read.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/temporal-sweep-paged/specs/dsar-deadline-escalation/spec.md
	 */
	public function start(int $offset): void {
		$this->offset   = $offset;
		$this->complete = false;
	}//end start()

	/**
	 * Whether the run may read another page.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/temporal-sweep-paged/specs/dsar-deadline-escalation/spec.md
	 */
	public function hasPageLeft(): bool {
		return $this->pagesLeft > 0;
	}//end hasPageLeft()

	/**
	 * Count one page read.
	 *
	 * @param int $rows The rows the page held.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/temporal-sweep-paged/specs/dsar-deadline-escalation/spec.md
	 */
	public function advance(int $rows): void {
		$this->offset += $rows;
		$this->pagesLeft--;
	}//end advance()
}//end class
