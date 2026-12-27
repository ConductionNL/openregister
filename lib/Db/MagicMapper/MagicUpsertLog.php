<?php

/**
 * The log lines of a bulk upsert chunk.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Handler
 * @package  OCA\OpenRegister\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;


/**
 * Logs the steps of a bulk upsert chunk, split out of {@see MagicBulkHandler}.
 */
final class MagicUpsertLog {

	/**
	 * Constructor.
	 *
	 * @param MagicTableSql $sql The connection and logger holder.
	 */
	public function __construct(
		private readonly MagicTableSql $sql,
	) {
	}//end __construct()

	/**
	 * Log how many of the chunk's uuids already existed.
	 *
	 * @param MagicUpsertChunkRun $run The chunk being upserted.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function logExistingRows(MagicUpsertChunkRun $run): void {
		$this->sql->logger->debug(
			message: '[MagicBulkHandler] Pre-upsert UUID check',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'chunk' => $run->chunkNumber,
				'total_uuids' => count($run->uuids),
				'existing_uuids' => count($run->existingUuids),
				'new_uuids' => count($run->uuids) - count($run->existingUuids),
			]
		);
	}//end logExistingRows()
	/**
	 * Record an executed upsert chunk, with the size and start of its SQL.
	 *
	 * @param MagicUpsertChunkRun $run The chunk run.
	 * @param string $sql The executed SQL.
	 *
	 * @return void
	 */
	public function logUpsertDone(MagicUpsertChunkRun $run, string $sql): void {
		$this->sql->logger->info(
			message: '[MagicBulkHandler] Executed UPSERT chunk',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'chunk' => $run->chunkNumber,
				'objects' => $run->objectCount,
				'table' => $run->tableName,
				'sql_size_kb' => round(strlen($sql) / 1024, 2),
				'sql_preview' => substr($sql, 0, 150),
			]
		);
	}//end logUpsertDone()
	/**
	 * Log a failed upsert statement.
	 *
	 * @param MagicUpsertChunkRun $run   The chunk being upserted.
	 * @param \Exception          $error The failure.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function logUpsertFailure(MagicUpsertChunkRun $run, \Exception $error): void {
		$this->sql->logger->error(
			message: '[MagicBulkHandler] UPSERT chunk failed',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'chunk' => $run->chunkNumber,
				'table' => $run->tableName,
				'error' => $error->getMessage(),
			]
		);
	}//end logUpsertFailure()
	/**
	 * Record how the read-back rows of a chunk were classified.
	 *
	 * @param MagicUpsertChunkRun $run The chunk run.
	 * @param array $completeObjects The classified rows.
	 *
	 * @return void
	 */
	public function logClassification(MagicUpsertChunkRun $run, array $completeObjects): void {
		$this->sql->logger->info(
			message: '[MagicBulkHandler] Classification complete (using pre-upsert UUID check)',
			context: $this->classificationContext(run: $run, completeObjects: $completeObjects)
		);
	}//end logClassification()
	/**
	 * The log context of a chunk's classification: what was asked, returned and how it was classified.
	 *
	 * @param MagicUpsertChunkRun $run             The chunk run.
	 * @param array               $completeObjects The classified rows.
	 *
	 * @return array<string, mixed> The context.
	 */
	private function classificationContext(MagicUpsertChunkRun $run, array $completeObjects): array {
		$counts = array_count_values(array_column($completeObjects, 'object_status'));

		return [
			'file' => __FILE__,
			'line' => __LINE__,
			'chunk' => $run->chunkNumber,
			'uuids_requested' => count($run->uuids),
			'objects_returned' => count($completeObjects),
			'created' => $counts['created'] ?? 0,
			'updated' => $counts['updated'] ?? 0,
			'unchanged' => $counts['unchanged'] ?? 0,
		];
	}//end classificationContext()

}//end class
