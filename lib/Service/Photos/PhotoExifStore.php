<?php

/**
 * The rows of the photo EXIF cache table.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Photos
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/integration-photos/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Photos;

use DateTimeImmutable;
use OCA\OpenRegister\Migration\Version1Date20261228220000;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Reads and writes `openregister_photo_exif`, one row per file id (design D-1).
 *
 * @spec openspec/specs/integration-photos/spec.md#requirement-lazy-exif
 */
class PhotoExifStore {

	/**
	 * Constructor.
	 *
	 * @param IDBConnection $db The database connection.
	 */
	public function __construct(
		private readonly IDBConnection $db,
	) {
	}//end __construct()

	/**
	 * The cached row of a file: the etag it was read at and the EXIF, or null when there is none.
	 *
	 * @param int $fileId The file id.
	 *
	 * @return array{etag: string, exif: array<string, mixed>}|null
	 *
	 * @spec openspec/specs/integration-photos/spec.md#requirement-lazy-exif
	 */
	public function find(int $fileId): ?array {
		$row = $this->fetchRow(fileId: $fileId);
		if ($row === null) {
			return null;
		}

		$exif = json_decode((string) ($row['exif_metadata'] ?? ''), true);
		if (is_array($exif) === false) {
			$exif = [];
		}

		return ['etag' => (string) $row['etag'], 'exif' => $exif];
	}//end find()

	/**
	 * The raw row of a file, or null when there is none.
	 *
	 * @param int $fileId The file id.
	 *
	 * @return array<string, mixed>|null
	 */
	private function fetchRow(int $fileId): ?array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('etag', 'exif_metadata')
			->from(Version1Date20261228220000::TABLE)
			->where($qb->expr()->eq('file_id', $qb->createNamedParameter($fileId, IQueryBuilder::PARAM_INT)))
			->setMaxResults(1);
		$result = $qb->executeQuery();
		$row    = $result->fetch();
		$result->closeCursor();

		if (is_array($row) === false) {
			return null;
		}

		return $row;
	}//end fetchRow()

	/**
	 * Store a file's EXIF at an etag, replacing an earlier row of the same file.
	 *
	 * @param int                  $fileId The file id.
	 * @param string               $etag   The etag the EXIF was read at.
	 * @param array<string, mixed> $exif   The EXIF.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/integration-photos/spec.md#requirement-lazy-exif
	 */
	public function save(int $fileId, string $etag, array $exif): void {
		$json = json_encode($exif, JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR);
		if ($json === false) {
			$json = '{}';
		}

		$this->deleteRow(fileId: $fileId);
		$this->insertRow(fileId: $fileId, columns: ['etag' => $etag, 'exif_metadata' => $json]);
	}//end save()

	/**
	 * Remove the row of a file, if there is one.
	 *
	 * @param int $fileId The file id.
	 *
	 * @return void
	 */
	private function deleteRow(int $fileId): void {
		$delete = $this->db->getQueryBuilder();
		$delete->delete(Version1Date20261228220000::TABLE)
			->where($delete->expr()->eq('file_id', $delete->createNamedParameter($fileId, IQueryBuilder::PARAM_INT)))
			->executeStatement();
	}//end deleteRow()

	/**
	 * Insert the row of a file with its etag and EXIF JSON, created now.
	 *
	 * @param int                   $fileId  The file id.
	 * @param array<string, string> $columns The `etag` and `exif_metadata` values.
	 *
	 * @return void
	 */
	private function insertRow(int $fileId, array $columns): void {
		$insert = $this->db->getQueryBuilder();
		$insert->insert(Version1Date20261228220000::TABLE)
			->values(
				[
					'file_id'       => $insert->createNamedParameter($fileId, IQueryBuilder::PARAM_INT),
					'etag'          => $insert->createNamedParameter($columns['etag']),
					'exif_metadata' => $insert->createNamedParameter($columns['exif_metadata']),
					'created'       => $insert->createNamedParameter(new DateTimeImmutable(), IQueryBuilder::PARAM_DATETIME_IMMUTABLE),
				]
			)
			->executeStatement();
	}//end insertRow()
}//end class
