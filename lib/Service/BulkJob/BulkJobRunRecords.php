<?php
/**
 * BulkJobRunRecords: bulk-action job records behind RunRecordsInterface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\BulkJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\BulkJob;

use OCA\OpenRegister\Db\BulkJob;
use OCA\OpenRegister\Db\BulkJobMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\RunRecordsInterface;
use OCP\AppFramework\Db\DoesNotExistException;

/**
 * Stores another area's run as a bulk job the executor never walks.
 *
 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md
 */
class BulkJobRunRecords implements RunRecordsInterface {

	/**
	 * Constructor.
	 *
	 * @param BulkJobMapperInterface $jobMapper The bulk job persistence.
	 */
	public function __construct(
		private readonly BulkJobMapperInterface $jobMapper,
	) {
	}//end __construct()

	/**
	 * Create a record.
	 *
	 * @param array<string, mixed> $fields The record's fields.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md
	 */
	#[\Override]
	public function open(array $fields): array {
		return self::record(job: $this->jobMapper->createFromArray($fields));
	}//end open()

	/**
	 * Update a record's fields.
	 *
	 * @param int                  $id     The record id.
	 * @param array<string, mixed> $fields The fields to set.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md
	 */
	#[\Override]
	public function save(int $id, array $fields): array {
		$job = $this->jobMapper->find($id);
		$job->hydrate($fields);

		return self::record(job: $this->jobMapper->save($job));
	}//end save()

	/**
	 * One record, or null.
	 *
	 * @param int $id The record id.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md
	 */
	#[\Override]
	public function find(int $id): ?array {
		try {
			return self::record(job: $this->jobMapper->find($id));
		} catch (DoesNotExistException) {
			return null;
		}
	}//end find()

	/**
	 * A record's stored state.
	 *
	 * @param int $id The record id.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md
	 */
	#[\Override]
	public function readState(int $id): ?string {
		return $this->jobMapper->readState($id);
	}//end readState()

	/**
	 * A job as a field map.
	 *
	 * @param BulkJob $job The job.
	 *
	 * @return array<string, mixed>
	 */
	private static function record(BulkJob $job): array {
		return self::definitionOf(job: $job) + self::progressOf(job: $job);
	}//end record()

	/**
	 * What a job was asked to do: its identity, action, parameters and selection.
	 *
	 * @param BulkJob $job The job.
	 *
	 * @return array<string, mixed>
	 */
	private static function definitionOf(BulkJob $job): array {
		return [
			'id'            => $job->getId(),
			'uuid'          => $job->getUuid(),
			'action'        => $job->getAction(),
			'parameters'    => $job->getParameters(),
			'selectionType' => $job->getSelectionType(),
			'selection'     => $job->getSelection(),
			'registerId'    => $job->getRegisterId(),
			'schemaId'      => $job->getSchemaId(),
		];
	}//end definitionOf()

	/**
	 * How far a job got: its state, its counts, its report and who started it.
	 *
	 * @param BulkJob $job The job.
	 *
	 * @return array<string, mixed>
	 */
	private static function progressOf(BulkJob $job): array {
		return [
			'state'     => $job->getState(),
			'total'     => $job->getTotal(),
			'processed' => $job->getProcessed(),
			'applied'   => $job->getApplied(),
			'skipped'   => $job->getSkipped(),
			'refused'   => $job->getRefused(),
			'failed'    => $job->getFailed(),
			'report'    => $job->getReport(),
			'startedBy' => $job->getStartedBy(),
		];
	}//end progressOf()
}//end class
