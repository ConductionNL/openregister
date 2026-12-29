<?php

/**
 * SeedFromDirectory: seed from the mounted directory on install and upgrade.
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
 * @spec openspec/specs/data-import-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Repair;

use OCA\OpenRegister\Kernel\Contracts\Configuration\SeedDirectoryInterface;
use OCA\OpenRegister\Kernel\Contracts\Configuration\SeedOutcomeInterface;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Throwable;

/**
 * Imports the operator's seed directory on install and after every migration,
 * so a fresh container comes up with its data and nobody opens the admin.
 *
 * Imports whatever the digest: an upgrade may have changed how a file imports.
 * A failure never stops the upgrade; it is reported and the report is stored.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
class SeedFromDirectory implements IRepairStep {

	/**
	 * Build the step.
	 *
	 * The step reaches the seed import, its key and its outcome only through the
	 * Configuration contracts; Configuration binds the importer in its own map.
	 *
	 * @param SeedDirectoryInterface $importer The seed import.
	 */
	public function __construct(
		private readonly SeedDirectoryInterface $importer,
	) {
	}//end __construct()

	/**
	 * The step's name.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-an-installation-is-seeded-from-an-operators-mounted-directory-without-the-admin-req-smd-001
	 */
	#[\Override]
	public function getName(): string {
		return 'Import the OpenRegister seed directory';
	}//end getName()

	/**
	 * Import the directory and say what happened.
	 *
	 * @param IOutput $output The repair output.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-an-installation-is-seeded-from-an-operators-mounted-directory-without-the-admin-req-smd-001
	 */
	#[\Override]
	public function run(IOutput $output): void {
		try {
			$report = $this->importer->import();
		} catch (Throwable $e) {
			$output->warning('Seed directory import failed: ' . $e->getMessage());
			return;
		}

		if ($report === null) {
			$output->info('No seed directory configured (' . SeedDirectoryInterface::CONFIG_KEY . ')');
			return;
		}

		$this->report(output: $output, report: $report);
	}//end run()

	/**
	 * Write the outcome of an import: its summary, and each failure when it did not succeed.
	 *
	 * @param IOutput               $output The repair output.
	 * @param SeedOutcomeInterface $report The outcome of the import.
	 *
	 * @return void
	 */
	private function report(IOutput $output, SeedOutcomeInterface $report): void {
		if ($report->status() === SeedOutcomeInterface::STATUS_SUCCESS) {
			$output->info($report->summary());
			return;
		}

		$output->warning($report->summary());
		foreach ($report->failures() as $failure) {
			$output->warning('  ' . $failure['reason']);
		}
	}//end report()
}//end class
