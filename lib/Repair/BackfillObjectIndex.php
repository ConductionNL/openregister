<?php

/**
 * Starts filling the object index after the migration created it.
 *
 * Copies magic tables into the index for up to a minute, so a small instance
 * is done during the upgrade. A larger one continues in
 * ObjectIndexBackfillJob; until the index is complete, reads keep scanning.
 * Idempotent: a complete index is left alone.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Repair
 * @package  OCA\OpenRegister\Repair
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/object-write-sub-500ms/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Repair;

use OCA\OpenRegister\Db\ObjectIndexBackfill;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Throwable;

/**
 * Fills the object index for up to a minute.
 *
 * @spec openspec/changes/object-write-sub-500ms/tasks.md
 */
class BackfillObjectIndex implements IRepairStep {
	/**
	 * Constructor.
	 *
	 * @param ObjectIndexBackfill $backfill Copies the magic tables into the index.
	 */
	public function __construct(
		private readonly ObjectIndexBackfill $backfill,
	) {
	}//end __construct()

	/**
	 * The step's name, as shown by `occ maintenance:repair`.
	 *
	 * @return string
	 */
	#[\Override]
	public function getName(): string {
		return 'Fill the OpenRegister object index';
	}//end getName()

	/**
	 * Copy magic tables into the index for up to a minute.
	 *
	 * @param IOutput $output Progress output.
	 *
	 * @return void
	 */
	#[\Override]
	public function run(IOutput $output): void {
		try {
			if ($this->backfill->isComplete() === true) {
				$output->info('The object index is complete; nothing to do.');
				return;
			}

			$report = $this->backfill->run(budgetSeconds: 60.0);
		} catch (Throwable $e) {
			$output->warning('The object index could not be filled now (' . $e->getMessage() . '); the background job retries.');
			return;
		}

		self::report(output: $output, report: $report);
	}//end run()

	/**
	 * Report what one backfill pass indexed, and whether the index is complete.
	 *
	 * @param IOutput $output The repair output.
	 * @param array<string, mixed> $report The pass's rows, tables and completeness.
	 *
	 * @return void
	 */
	private static function report(IOutput $output, array $report): void {
		$message = sprintf('Indexed %d object(s) from %d table(s).', $report['rows'], $report['tables']);
		if ($report['complete'] === true) {
			$output->info($message . ' The index is complete.');
			return;
		}

		$output->info($message . ' The background job finishes the rest; until then bare identifiers are found by scanning.');
	}//end report()
}//end class
