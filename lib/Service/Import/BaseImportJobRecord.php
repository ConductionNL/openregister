<?php

/**
 * BaseImportJobRecord: the job record a queued base import opens
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Import
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-006
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Import;

use OCA\OpenRegister\Kernel\Contracts\RunRecordsInterface;

/**
 * The action, parameters and per-table row counts of a queued base import. Moved out of BaseImportRun.
 *
 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-006
 */
final class BaseImportJobRecord {

	/**
	 * The run-record action of a base import.
	 */
	public const ACTION = 'import.base';

	/**
	 * The rows per table a trial import reads.
	 */
	public const TRIAL_ROWS = 100;

	/**
	 * The rows per table the job will import: at most TRIAL_ROWS each for a trial.
	 *
	 * @param array<string, int> $tables The rows per table the planner counted.
	 * @param bool               $trial  Whether the import is a trial.
	 *
	 * @return array<string, int>
	 *
	 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-006
	 */
	public function queuedTables(array $tables, bool $trial): array {
		if ($trial === true) {
			return array_map(static fn (int $rows): int => min($rows, self::TRIAL_ROWS), $tables);
		}

		return $tables;
	}//end queuedTables()

	/**
	 * The fixed head of the job record: its action, parameters and selection type.
	 *
	 * @param string            $format  The product format the planner read.
	 * @param BaseImportOptions $options The administrator's choices.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-006
	 */
	public function of(string $format, BaseImportOptions $options): array {
		return [
			'action'        => self::ACTION,
			'parameters'    => $this->jobParameters(format: $format, options: $options),
			'selectionType' => RunRecordsInterface::SELECTION_FILE_ROWS,
		];
	}//end of()

	/**
	 * The parameters the background run reads back from the job.
	 *
	 * @param string            $format  The product format the planner read.
	 * @param BaseImportOptions $options The administrator's choices.
	 *
	 * @return array<string, mixed>
	 */
	private function jobParameters(string $format, BaseImportOptions $options): array {
		return [
			'format'    => $format,
			'overrides' => $options->overrides,
			'policy'    => ConflictPolicy::resolve(policy: $options->policy),
			'trial'     => $options->trial,
			'views'     => $options->views,
		];
	}//end jobParameters()
}//end class
