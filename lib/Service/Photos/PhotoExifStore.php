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
use OCP\DB\Exception;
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
		$qb = $this->db->getQueryBuilder();
		$qb->select('etag', 'exif_metadata')
			->from(Version1Date20261228220000::TABLE)
			->where($qb->expr()->eq('file_id', $qb->createNamedParameter($fileId, IQueryBuilder::PARAM_INT)));

		// One row at most: file_id is unique, so reading them all closes the cursor too.
		$row = ($qb->executeQuery()->fetchAll()[0] ?? null);
		if (is_array($row) === false) {
			return null;
		}

		return ['etag' => (string) $row['etag'], 'exif' => self::decoded(json: (string) ($row['exif_metadata'] ?? ''))];
	}//end find()

	/**
	 * Store a file's EXIF at an etag, replacing an earlier row of the same file.
	 *
	 * @param PhotoExifStamp       $stamp The file and the etag the EXIF was read at.
	 * @param array<string, mixed> $exif  The EXIF.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/integration-photos/spec.md#requirement-lazy-exif
	 */
	public function save(PhotoExifStamp $stamp, array $exif): void {
		$delete = $this->db->getQueryBuilder();
		$delete->delete(Version1Date20261228220000::TABLE)
			->where($delete->expr()->eq('file_id', $delete->createNamedParameter($stamp->fileId, IQueryBuilder::PARAM_INT)))
			->executeStatement();

		$this->insert(stamp: $stamp, json: self::encoded(exif: $exif));
	}//end save()

	/**
	 * Up to `$limit` rows with a file id above `$afterFileId`, lowest file id first.
	 *
	 * @param int $afterFileId The last file id already seen; 0 starts at the beginning.
	 * @param int $limit       The most rows to return.
	 *
	 * @return array<int, array{fileId: int, exif: array<string, mixed>}> The rows with their decoded EXIF.
	 *
	 * @spec openspec/specs/integration-photos/spec.md#requirement-optional-gps-stripping
	 */
	public function rowsAfter(int $afterFileId, int $limit): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('file_id', 'exif_metadata')
			->from(Version1Date20261228220000::TABLE)
			->where($qb->expr()->gt('file_id', $qb->createNamedParameter($afterFileId, IQueryBuilder::PARAM_INT)))
			->orderBy('file_id', 'ASC')
			->setMaxResults($limit);

		$rows = [];
		foreach ($qb->executeQuery()->fetchAll() as $row) {
			$rows[] = ['fileId' => (int) $row['file_id'], 'exif' => self::decoded(json: (string) ($row['exif_metadata'] ?? ''))];
		}

		return $rows;
	}//end rowsAfter()

	/**
	 * Replace the stored EXIF of one file, keeping its etag.
	 *
	 * @param int                  $fileId The file id.
	 * @param array<string, mixed> $exif   The EXIF to store.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/integration-photos/spec.md#requirement-optional-gps-stripping
	 */
	public function replaceExif(int $fileId, array $exif): void {
		$update = $this->db->getQueryBuilder();
		$update->update(Version1Date20261228220000::TABLE)
			->set('exif_metadata', $update->createNamedParameter(self::encoded(exif: $exif)))
			->where($update->expr()->eq('file_id', $update->createNamedParameter($fileId, IQueryBuilder::PARAM_INT)))
			->executeStatement();
	}//end replaceExif()

	/**
	 * Insert a file's row.
	 *
	 * @param PhotoExifStamp $stamp The file and the etag.
	 * @param string         $json  The EXIF as JSON.
	 *
	 * @return void
	 *
	 * @throws Exception When the insert fails for another reason than a lost race.
	 */
	private function insert(PhotoExifStamp $stamp, string $json): void {
		try {
			$this->executeInsert(stamp: $stamp, json: $json);
		} catch (Exception $exception) {
			// Two first views of one photo race to insert the same file_id. The other
			// request stored the same EXIF, so losing the race is not an error.
			if ($exception->getReason() !== Exception::REASON_UNIQUE_CONSTRAINT_VIOLATION) {
				throw $exception;
			}
		}
	}//end insert()

	/**
	 * Insert the row.
	 *
	 * @param PhotoExifStamp $stamp The file id and etag
	 * @param string         $json  The encoded EXIF
	 *
	 * @return void
	 *
	 * @throws Exception When the insert fails.
	 */
	private function executeInsert(PhotoExifStamp $stamp, string $json): void {
		$insert = $this->db->getQueryBuilder();
		$insert->insert(Version1Date20261228220000::TABLE)
			->values(
				[
					'file_id'       => $insert->createNamedParameter($stamp->fileId, IQueryBuilder::PARAM_INT),
					'etag'          => $insert->createNamedParameter($stamp->etag),
					'exif_metadata' => $insert->createNamedParameter($json),
					'created'       => $insert->createNamedParameter(new DateTimeImmutable(), IQueryBuilder::PARAM_DATETIME_IMMUTABLE),
				]
			)
			->executeStatement();
	}//end executeInsert()

	/**
	 * The stored JSON as EXIF; empty when it does not decode to an object.
	 *
	 * @param string $json The stored JSON.
	 *
	 * @return array<string, mixed>
	 */
	private static function decoded(string $json): array {
		$exif = json_decode($json, true);
		if (is_array($exif) === false) {
			return [];
		}

		return $exif;
	}//end decoded()

	/**
	 * The EXIF as JSON; invalid text is substituted rather than losing the row.
	 *
	 * @param array<string, mixed> $exif The EXIF.
	 *
	 * @return string
	 */
	private static function encoded(array $exif): string {
		$json = json_encode($exif, JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR);
		if ($json === false) {
			return '{}';
		}

		return $json;
	}//end encoded()
}//end class
