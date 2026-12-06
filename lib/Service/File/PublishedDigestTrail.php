<?php

/**
 * PublishedDigestTrail
 *
 * What a publication leaves behind besides its digest row: the sealed audit
 * row and the digest in the file's metadata.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\File;

use Exception;
use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrail\AuditedChange;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\FileDigest;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCP\FilesMetadata\Exceptions\FilesMetadataNotFoundException;
use OCP\FilesMetadata\IFilesMetadataManager;
use Throwable;

/**
 * Writes and reads a publication's audit seal and its files metadata stamp.
 *
 * PublishedDigestService decides when; this class knows how. Its writes run
 * inside the service's publication transaction, so a failure here rolls the
 * publication back.
 *
 * @category Service
 * @package  OCA\OpenRegister
 * @author   Conduction <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 *
 * @spec openspec/changes/published-file-digest/specs/file-actions/spec.md#requirement-a-files-digest-is-recorded-and-sealed-when-it-becomes-public-req-pfd-001
 */
class PublishedDigestTrail {

	/**
	 * Constructor.
	 *
	 * @param AuditTrailMapperInterface $auditTrails     The sealing audit insert path.
	 * @param IFilesMetadataManager     $metadataManager The files metadata store.
	 */
	public function __construct(
		private readonly AuditTrailMapperInterface $auditTrails,
		private readonly IFilesMetadataManager $metadataManager,
	) {
	}//end __construct()

	/**
	 * The audit row of a publication, built but not yet written.
	 *
	 * @param ObjectEntity $object The object the file belongs to.
	 * @param FileDigest   $record The record of the publication.
	 *
	 * @return AuditTrail
	 *
	 * @spec openspec/changes/published-file-digest/specs/file-actions/spec.md#requirement-a-files-digest-is-recorded-and-sealed-when-it-becomes-public-req-pfd-001
	 */
	public function publicationRow(ObjectEntity $object, FileDigest $record): AuditTrail {
		return $this->row(
			object: $object,
			action: PublishedDigestService::ACTION,
			fields: [
				'fileId' => $record->getFileId(),
				'objectUuid' => $record->getObjectUuid(),
				'sha256' => $record->getSha256(),
				'size' => $record->getSize(),
			]
		);
	}//end publicationRow()

	/**
	 * Write an audit row into the hash chain.
	 *
	 * @param AuditTrail $auditRow The row.
	 *
	 * @return void
	 *
	 * @throws Exception When the row cannot be written; the file then stays private.
	 *
	 * @spec openspec/changes/published-file-digest/specs/file-actions/spec.md#requirement-a-files-digest-is-recorded-and-sealed-when-it-becomes-public-req-pfd-001
	 */
	public function seal(AuditTrail $auditRow): void {
		try {
			$this->auditTrails->insertAuditTrails(entries: [$auditRow]);
		} catch (Throwable $e) {
			throw new Exception('The file was not published: its digest could not be sealed in the audit trail: ' . $e->getMessage(), 0, $e);
		}
	}//end seal()

	/**
	 * The seal of a publication: its audit row's uuid and chain hashes.
	 *
	 * @param FileDigest $record The record.
	 *
	 * @return array{uuid: string|null, hash: string|null, previousHash: string|null} The seal; the hashes null when the row cannot be read.
	 *
	 * @spec openspec/changes/published-file-digest/specs/file-actions/spec.md#requirement-a-published-file-is-checked-against-its-digest-when-it-is-read-req-pfd-002
	 */
	public function sealOf(FileDigest $record): array {
		$uuid = $record->getAuditTrailUuid();
		$seal = ['uuid' => $uuid, 'hash' => null, 'previousHash' => null];
		if ($uuid === null || $uuid === '') {
			return $seal;
		}

		try {
			$rows = $this->auditTrails->findTrail(query: new ListQuery(limit: 1, filters: ['uuid' => $uuid]));
		} catch (Throwable $e) {
			return $seal;
		}

		$row = ($rows[0] ?? null);
		if ($row instanceof AuditTrail === false) {
			return $seal;
		}

		return ['uuid' => $uuid, 'hash' => $row->getHash(), 'previousHash' => $row->getPreviousHash()];
	}//end sealOf()

	/**
	 * Write the audit row of a published file whose bytes changed.
	 *
	 * @param ObjectEntity $object  The object the file belongs to.
	 * @param FileDigest   $record  The open record.
	 * @param string       $current The digest the file has now, '' when it is gone.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/published-file-digest/specs/file-actions/spec.md#requirement-a-published-file-is-checked-against-its-digest-when-it-is-read-req-pfd-002
	 */
	public function recordMismatch(ObjectEntity $object, FileDigest $record, string $current): void {
		$row = $this->row(
			object: $object,
			action: PublishedDigestService::MISMATCH_ACTION,
			fields: [
				'fileId' => $record->getFileId(),
				'objectUuid' => $record->getObjectUuid(),
				'recorded' => $record->getSha256(),
				'current' => $current,
				'publishedAuditRow' => $record->getAuditTrailUuid(),
			]
		);

		$this->auditTrails->insertAuditTrails(entries: [$row]);
	}//end recordMismatch()

	/**
	 * Stamp the open publication's digest on the file's metadata.
	 *
	 * @param int    $fileId The file id.
	 * @param string $sha256 The digest.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/published-file-digest/specs/file-actions/spec.md#requirement-a-files-digest-is-recorded-and-sealed-when-it-becomes-public-req-pfd-001
	 */
	public function stampMetadata(int $fileId, string $sha256): void {
		$metadata = $this->metadataManager->getMetadata($fileId, true);
		$metadata->setString(PublishedDigestService::METADATA_KEY, $sha256);
		$this->metadataManager->saveMetadata($metadata);
	}//end stampMetadata()

	/**
	 * Remove the digest from the file's metadata, if it carries one.
	 *
	 * @param int $fileId The file id.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/published-file-digest/specs/file-actions/spec.md#requirement-a-files-digest-is-recorded-and-sealed-when-it-becomes-public-req-pfd-001
	 */
	public function removeMetadata(int $fileId): void {
		try {
			$metadata = $this->metadataManager->getMetadata($fileId);
		} catch (FilesMetadataNotFoundException $e) {
			return;
		}

		if ($metadata->hasKey(PublishedDigestService::METADATA_KEY) === false) {
			return;
		}

		$metadata->unset(PublishedDigestService::METADATA_KEY);
		$this->metadataManager->saveMetadata($metadata);
	}//end removeMetadata()

	/**
	 * An audit row of the object with extra changed fields.
	 *
	 * @param ObjectEntity         $object The object.
	 * @param string               $action The audit action.
	 * @param array<string, mixed> $fields Merged into the row's changes.
	 *
	 * @return AuditTrail
	 */
	private function row(ObjectEntity $object, string $action, array $fields): AuditTrail {
		$row = $this->auditTrails->buildEntry(change: new AuditedChange(old: $object, new: $object, action: $action));
		$row->setChanged(array_merge(($row->getChanged() ?? []), $fields));

		return $row;
	}//end row()
}//end class
