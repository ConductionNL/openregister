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
use OCA\OpenRegister\Db\FileDigest;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectAuditSealInterface;
use OCP\FilesMetadata\Exceptions\FilesMetadataNotFoundException;
use OCP\FilesMetadata\IFilesMetadataManager;
use Symfony\Component\Uid\Uuid;
use Throwable;

/**
 * Writes and reads a publication's audit seal and its files metadata stamp.
 *
 * PublishedDigestInterface decides when; this class knows how. Its writes run
 * inside the service's publication transaction, so a failure here rolls the
 * publication back.
 *
 * @category Service
 * @package  OCA\OpenRegister
 * @author   Conduction <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 *
 * @spec openspec/specs/file-actions/spec.md#requirement-a-files-digest-is-recorded-and-sealed-when-it-becomes-public-req-pfd-001
 */
class PublishedDigestTrail {

	/**
	 * Constructor.
	 *
	 * @param ObjectAuditSealInterface $auditSeal       Seals a line into the audit hash chain.
	 * @param IFilesMetadataManager    $metadataManager The files metadata store.
	 */
	public function __construct(
		private readonly ObjectAuditSealInterface $auditSeal,
		private readonly IFilesMetadataManager $metadataManager,
	) {
	}//end __construct()

	/**
	 * The uuid a publication's audit line will carry, chosen before it is written.
	 *
	 * @return string
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) Uuid's named constructor.
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-a-files-digest-is-recorded-and-sealed-when-it-becomes-public-req-pfd-001
	 */
	public function newSealUuid(): string {
		return (string)Uuid::v4();
	}//end newSealUuid()

	/**
	 * Write a publication's audit line into the hash chain, under the record's seal uuid.
	 *
	 * @param ObjectEntity $object The object the file belongs to.
	 * @param FileDigest   $record The record of the publication.
	 *
	 * @return void
	 *
	 * @throws Exception When the line cannot be written; the file then stays private.
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-a-files-digest-is-recorded-and-sealed-when-it-becomes-public-req-pfd-001
	 */
	public function sealPublication(ObjectEntity $object, FileDigest $record): void {
		try {
			$this->auditSeal->sealObjectLine(
				object: $object,
				action: PublishedDigestInterface::ACTION,
				fields: self::sealedFields(record: $record),
				uuid: (string)$record->getAuditTrailUuid()
			);
		} catch (Throwable $e) {
			throw new Exception('The file was not published: its digest could not be sealed in the audit trail: ' . $e->getMessage(), 0, $e);
		}
	}//end sealPublication()

	/**
	 * The fields of a publication that its audit line seals.
	 *
	 * @param FileDigest $record The record of the publication.
	 *
	 * @return array{fileId: mixed, objectUuid: mixed, sha256: mixed, size: mixed} The file id, object uuid, digest and size.
	 */
	private static function sealedFields(FileDigest $record): array {
		return [
			'fileId' => $record->getFileId(),
			'objectUuid' => $record->getObjectUuid(),
			'sha256' => $record->getSha256(),
			'size' => $record->getSize(),
		];
	}//end sealedFields()

	/**
	 * The seal of a publication: its audit row's uuid and chain hashes.
	 *
	 * @param FileDigest $record The record.
	 *
	 * @return array{uuid: string|null, hash: string|null, previousHash: string|null} The seal; the hashes null when the row cannot be read.
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-a-published-file-is-checked-against-its-digest-when-it-is-read-req-pfd-002
	 */
	public function sealOf(FileDigest $record): array {
		$uuid = $record->getAuditTrailUuid();
		$seal = ['uuid' => $uuid, 'hash' => null, 'previousHash' => null];
		if ($uuid === null || $uuid === '') {
			return $seal;
		}

		$hashes = $this->auditSeal->chainHashesOf(uuid: $uuid);
		if ($hashes === null) {
			return $seal;
		}

		return ['uuid' => $uuid, 'hash' => $hashes['hash'], 'previousHash' => $hashes['previousHash']];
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
	 * @SuppressWarnings(PHPMD.StaticAccess) Uuid's named constructor.
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-a-published-file-is-checked-against-its-digest-when-it-is-read-req-pfd-002
	 */
	public function recordMismatch(ObjectEntity $object, FileDigest $record, string $current): void {
		$this->auditSeal->sealObjectLine(
			object: $object,
			action: PublishedDigestInterface::MISMATCH_ACTION,
			fields: [
				'fileId' => $record->getFileId(),
				'objectUuid' => $record->getObjectUuid(),
				'recorded' => $record->getSha256(),
				'current' => $current,
				'publishedAuditRow' => $record->getAuditTrailUuid(),
			],
			uuid: (string)Uuid::v4()
		);
	}//end recordMismatch()

	/**
	 * Stamp the open publication's digest on the file's metadata.
	 *
	 * @param int    $fileId The file id.
	 * @param string $sha256 The digest.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-a-files-digest-is-recorded-and-sealed-when-it-becomes-public-req-pfd-001
	 */
	public function stampMetadata(int $fileId, string $sha256): void {
		$metadata = $this->metadataManager->getMetadata($fileId, true);
		$metadata->setString(PublishedDigestInterface::METADATA_KEY, $sha256);
		$this->metadataManager->saveMetadata($metadata);
	}//end stampMetadata()

	/**
	 * Remove the digest from the file's metadata, if it carries one.
	 *
	 * @param int $fileId The file id.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-a-files-digest-is-recorded-and-sealed-when-it-becomes-public-req-pfd-001
	 */
	public function removeMetadata(int $fileId): void {
		try {
			$metadata = $this->metadataManager->getMetadata($fileId);
		} catch (FilesMetadataNotFoundException $e) {
			return;
		}

		if ($metadata->hasKey(PublishedDigestInterface::METADATA_KEY) === false) {
			return;
		}

		$metadata->unset(PublishedDigestInterface::METADATA_KEY);
		$this->metadataManager->saveMetadata($metadata);
	}//end removeMetadata()
}//end class
