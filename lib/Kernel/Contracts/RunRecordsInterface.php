<?php
/**
 * RunRecordsInterface: a long-running run recorded as a bulk-action job, for areas outside Processes.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

/**
 * A run that walks its own rows (an import file, an instance set) recorded as a
 * `bulk-action-jobs` record, so it shows in the operations console with its
 * progress and outcome and can be cancelled there. The bulk executor never
 * walks such a record; the run updates it itself.
 *
 * A record is a field map with the bulk job's fields: id, uuid, action,
 * parameters, selectionType, selection, registerId, schemaId, state, total,
 * processed, applied, skipped, refused, failed, report and startedBy.
 *
 * Bound to \OCA\OpenRegister\Service\BulkJob\BulkJobRunRecords.
 *
 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md
 */
interface RunRecordsInterface {

	/**
	 * The run is going.
	 *
	 * @var string
	 */
	public const STATE_RUNNING = 'running';

	/**
	 * Someone asked the run to stop at its next flush.
	 *
	 * @var string
	 */
	public const STATE_CANCELLING = 'cancelling';

	/**
	 * The run stopped because it was asked to.
	 *
	 * @var string
	 */
	public const STATE_CANCELLED = 'cancelled';

	/**
	 * The run finished.
	 *
	 * @var string
	 */
	public const STATE_COMPLETED = 'completed';

	/**
	 * The run stopped on an error.
	 *
	 * @var string
	 */
	public const STATE_FAILED = 'failed';

	/**
	 * The run walks the rows of an import file.
	 *
	 * @var string
	 */
	public const SELECTION_FILE_ROWS = 'file-rows';

	/**
	 * The run serialises or loads an instance set.
	 *
	 * @var string
	 */
	public const SELECTION_INSTANCE_SET = 'instance-set';

	/**
	 * Create a record.
	 *
	 * @param array<string, mixed> $fields The record's fields.
	 *
	 * @return array<string, mixed> The stored record, with its id and uuid.
	 */
	public function open(array $fields): array;

	/**
	 * Update a record's fields.
	 *
	 * @param int                  $id     The record id.
	 * @param array<string, mixed> $fields The fields to set.
	 *
	 * @return array<string, mixed> The stored record.
	 */
	public function save(int $id, array $fields): array;

	/**
	 * One record, or null when there is none.
	 *
	 * @param int $id The record id.
	 *
	 * @return array<string, mixed>|null
	 */
	public function find(int $id): ?array;

	/**
	 * A record's state as stored now, or null when there is none.
	 *
	 * @param int $id The record id.
	 *
	 * @return string|null
	 */
	public function readState(int $id): ?string;
}//end interface
