<?php

/**
 * The mapping rows of a document store move: what was copied, verified, refused and switched.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\File
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/file-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\File;

use DateTime;
use OCA\OpenRegister\Db\DocumentMove;
use OCP\Files\File;

/**
 * Builds, records and reads the mapping rows a document store move keeps per register.
 *
 * @spec openspec/specs/file-actions/spec.md
 *
 * @SuppressWarnings(PHPMD.StaticAccess) DocumentCopyRun::key() is a pure key builder.
 */
final class DocumentMoveLedger {

	/**
	 * Constructor.
	 *
	 * @param DocumentStoreMoveRecords $records The recorded mapping.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function __construct(
		private readonly DocumentStoreMoveRecords $records,
	) {
	}//end __construct()

	/**
	 * The mapping row of a file the register's run could not copy.
	 *
	 * @param int    $fileId The source file.
	 * @param string $reason Why.
	 *
	 * @return array{kind: string, old: int, state: string, reason: string}
	 */
	public function refusedFile(int $fileId, string $reason): array {
		return ['kind' => DocumentMove::KIND_FILE, 'old' => $fileId, 'state' => DocumentMove::STATE_REFUSED, 'reason' => $reason];
	}//end refusedFile()

	/**
	 * The mapping row of a verified file copy.
	 *
	 * @param array{source: File, copy: File, sha: string} $verified What copyVerified() returned.
	 * @param string|null                                  $reason   A note, such as moved without earlier versions.
	 *
	 * @return array{kind: string, old: int, new: int, sha: string, state: string, reason: string|null}
	 */
	public function verifiedFile(array $verified, ?string $reason): array {
		return [
			'kind' => DocumentMove::KIND_FILE,
			'old' => (int)$verified['source']->getId(),
			'new' => (int)$verified['copy']->getId(),
			'sha' => $verified['sha'],
			'state' => DocumentMove::STATE_VERIFIED,
			'reason' => $reason,
		];
	}//end verifiedFile()

	/**
	 * The mapping row of a folder copy.
	 *
	 * @param int $oldId The source folder.
	 * @param int $newId Its copy.
	 *
	 * @return array{kind: string, old: int, new: int, state: string}
	 */
	public function verifiedFolder(int $oldId, int $newId): array {
		return ['kind' => DocumentMove::KIND_FOLDER, 'old' => $oldId, 'new' => $newId, 'state' => DocumentMove::STATE_VERIFIED];
	}//end verifiedFolder()

	/**
	 * The mapping row of one verified earlier version.
	 *
	 * @param int                            $oldId   The source file.
	 * @param int                            $newId   Its copy.
	 * @param array{time: int, sha: string} $version The version's time and SHA-256.
	 *
	 * @return array{kind: string, old: int, new: int, sha: string, state: string, time: int}
	 */
	public function versionEntry(int $oldId, int $newId, array $version): array {
		return [
			'kind' => DocumentMove::KIND_VERSION,
			'old' => $oldId,
			'new' => $newId,
			'sha' => $version['sha'],
			'state' => DocumentMove::STATE_VERIFIED,
			'time' => $version['time'],
		];
	}//end versionEntry()

	/**
	 * Record or update one mapping row.
	 *
	 * @param DocumentCopyRun                                                                                          $run   The register's run.
	 * @param array{kind: string, old: int, new?: int, sha?: string, state: string, reason?: string|null, time?: int} $entry The row.
	 *
	 * @return void
	 */
	public function record(DocumentCopyRun $run, array $entry): void {
		$key = DocumentCopyRun::key(kind: $entry['kind'], oldId: $entry['old'], time: ($entry['time'] ?? null));
		$row = ($run->rows[$key] ?? new DocumentMove());
		$row->setRegisterId($run->registerId);
		$this->fillRow(row: $row, entry: $entry);
		if ($row->getId() === null) {
			$run->rows[$key] = $this->records->moves->insert($row);
			return;
		}

		$run->rows[$key] = $this->records->moves->update($row);
	}//end record()

	/**
	 * Put an entry's fields on a mapping row, stamped now.
	 *
	 * @param DocumentMove                                                                                          $row   The row.
	 * @param array{kind: string, old: int, new?: int, sha?: string, state: string, reason?: string|null, time?: int} $entry The entry.
	 *
	 * @return void
	 */
	private function fillRow(DocumentMove $row, array $entry): void {
		$row->setKind($entry['kind']);
		$row->setOldId($entry['old']);
		$row->setNewId(($entry['new'] ?? null));
		$row->setSha256(($entry['sha'] ?? null));
		$row->setState($entry['state']);
		$row->setReason(($entry['reason'] ?? null));
		$row->setVersionTime(($entry['time'] ?? null));
		$row->setMovedAt(new DateTime());
	}//end fillRow()

	/**
	 * A register's mapping rows by key.
	 *
	 * @param int $registerId The register.
	 *
	 * @return array<string, DocumentMove>
	 */
	public function indexRows(int $registerId): array {
		$rows = [];
		foreach ($this->records->moves->forRegister(registerId: $registerId) as $row) {
			$rows[DocumentCopyRun::key(kind: (string)$row->getKind(), oldId: (int)$row->getOldId(), time: $row->getVersionTime())] = $row;
		}

		return $rows;
	}//end indexRows()

	/**
	 * Whether an earlier run switched the register (its folder row is switched).
	 *
	 * @param int $registerId The register.
	 * @param int $folderId   The id its folder column holds: the old folder, or the copy after a switch.
	 *
	 * @return bool
	 */
	public function isSwitched(int $registerId, int $folderId): bool {
		// The register's folder column follows the switch, so a rerun finds the
		// copy's id there: a switched folder row matches on either side.
		foreach ($this->records->moves->forRegister(registerId: $registerId) as $row) {
			if (self::isSwitchedFolderMove(row: $row) === true && self::movesFolder(row: $row, folderId: $folderId) === true) {
				return true;
			}
		}

		return false;
	}//end isSwitched()

	/**
	 * Whether a move row is a folder move that has been switched.
	 *
	 * @param DocumentMove $row The move row.
	 *
	 * @return bool True for a switched folder move.
	 */
	private static function isSwitchedFolderMove(DocumentMove $row): bool {
		return $row->getKind() === DocumentMove::KIND_FOLDER && $row->getState() === DocumentMove::STATE_SWITCHED;
	}//end isSwitchedFolderMove()

	/**
	 * Whether a move row names the folder on either side (the original or the copy).
	 *
	 * @param DocumentMove $row      The move row.
	 * @param int          $folderId The folder id.
	 *
	 * @return bool True when the folder is the row's old or new id.
	 */
	private static function movesFolder(DocumentMove $row, int $folderId): bool {
		return (int)$row->getOldId() === $folderId || (int)$row->getNewId() === $folderId;
	}//end movesFolder()
}//end class
