<?php

/**
 * PublishedDigestService
 *
 * Records and seals the SHA-256 of a file at the moment it becomes public.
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

use Closure;
use DateTime;
use Exception;
use OCA\OpenRegister\Db\FileDigest;
use OCA\OpenRegister\Db\FileDigestMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCP\Files\File;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;
use Symfony\Component\Uid\Uuid;
use Throwable;

/**
 * Records a published file's digest and seals it into the audit chain.
 *
 * Publishing is one unit of work. The digest row, the file's metadata, the
 * `file.published` audit row and the public share are written in one database
 * transaction, with the share last. When any of them cannot be written, the
 * transaction is rolled back and the file stays private: no seal, no
 * publication. The digest itself is computed before the transaction opens,
 * by streaming the file, so a large file neither sits in memory nor holds a
 * transaction open while it is read.
 *
 * @category Service
 * @package  OCA\OpenRegister
 * @author   Conduction <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 *
 * @spec openspec/specs/file-actions/spec.md#requirement-a-files-digest-is-recorded-and-sealed-when-it-becomes-public-req-pfd-001
 */
class PublishedDigestService {

	/**
	 * The audit action of a publication.
	 *
	 * @var string
	 */
	public const ACTION = 'file.published';

	/**
	 * The files metadata key carrying the digest of the open publication.
	 *
	 * This is the file-metadata form of `published.sha256`. It is namespaced
	 * like the app's other files metadata key (`openregister-risk-level`)
	 * because the files metadata keys are shared by every app on the instance.
	 *
	 * @var string
	 */
	public const METADATA_KEY = 'openregister-published-sha256';

	/**
	 * The audit action of a published file whose bytes no longer match its digest.
	 *
	 * @var string
	 */
	public const MISMATCH_ACTION = 'file.digest-mismatch';

	/**
	 * The verdict when the file still has the published bytes.
	 *
	 * @var string
	 */
	public const IDENTICAL = 'identical';

	/**
	 * The verdict when the file's bytes changed since publication.
	 *
	 * @var string
	 */
	public const CHANGED = 'changed';

	/**
	 * How many bytes one read of the file hashes.
	 *
	 * @var int
	 */
	private const CHUNK_BYTES = 1048576;

	/**
	 * Constructor.
	 *
	 * @param FileDigestMapper     $digests The digest records.
	 * @param PublishedDigestTrail $trail   The audit seal and the files metadata stamp.
	 * @param IDBConnection        $db      The connection the publication is one transaction on.
	 * @param LoggerInterface      $logger  The logger.
	 */
	public function __construct(
		private readonly FileDigestMapper $digests,
		private readonly PublishedDigestTrail $trail,
		private readonly IDBConnection $db,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Make a file public with its digest recorded and sealed, or not at all.
	 *
	 * Order inside the transaction: the digest row (closing the record of an
	 * earlier publication), the file's metadata, the audit row, and only then
	 * `$makePublic`. A failure at any step rolls all of them back, so the
	 * share is never created without its seal, and a seal is never kept for a
	 * share that could not be created.
	 *
	 * @param ObjectEntity $object     The object the file belongs to.
	 * @param File         $file       The file being published.
	 * @param Closure      $makePublic Creates the public share; throws when it cannot.
	 *
	 * @return FileDigest The record of this publication.
	 *
	 * @throws Exception When the digest cannot be computed, recorded or sealed, or the share cannot be created.
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-a-files-digest-is-recorded-and-sealed-when-it-becomes-public-req-pfd-001
	 */
	public function publishSealed(ObjectEntity $object, File $file, Closure $makePublic): FileDigest {
		$record = $this->newRecord(object: $object, file: $file);
		$record->setAuditTrailUuid($this->trail->newSealUuid());

		$this->db->beginTransaction();
		try {
			$record = $this->recordDigest(record: $record);
			$this->trail->sealPublication(object: $object, record: $record);
			$makePublic();
			$this->db->commit();
		} catch (Throwable $e) {
			$this->abandonPublication(record: $record, error: $e);
		}

		return $record;
	}//end publishSealed()

	/**
	 * Roll back a publication that failed, log why the file stays private and rethrow.
	 *
	 * @param FileDigest $record The record that was being written.
	 * @param Throwable  $error  Why the publication failed.
	 *
	 * @return void
	 *
	 * @throws Throwable Always: the error it was given.
	 */
	private function abandonPublication(FileDigest $record, Throwable $error): void {
		$this->db->rollBack();
		$this->logger->error(
			message: '[PublishedDigestService] The file stays private: ' . $error->getMessage(),
			context: ['fileId' => $record->getFileId(), 'objectUuid' => $record->getObjectUuid()]
		);
		throw $error;
	}//end abandonPublication()

	/**
	 * Close the open record of a file that stopped being public.
	 *
	 * Called after the share is gone. A failure here is logged, not thrown:
	 * the file is already private, which is the safe state, and refusing the
	 * unpublication would only keep the caller from learning that.
	 *
	 * @param int $fileId The Nextcloud file id.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-a-files-digest-is-recorded-and-sealed-when-it-becomes-public-req-pfd-001
	 */
	public function closePublication(int $fileId): void {
		try {
			$this->digests->closeOpenForFile(fileId: $fileId, moment: new DateTime());
			$this->trail->removeMetadata(fileId: $fileId);
		} catch (Throwable $e) {
			$this->logger->error(
				message: '[PublishedDigestService] Could not close the digest record of an unpublished file: ' . $e->getMessage(),
				context: ['fileId' => $fileId]
			);
		}
	}//end closePublication()

	/**
	 * The SHA-256 and byte count of a file, read as a stream in fixed chunks.
	 *
	 * @param File $file The file.
	 *
	 * @return array{sha256: string, size: int} The lowercase hex digest and the bytes it covers.
	 *
	 * @throws Exception When the file cannot be read.
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-a-files-digest-is-recorded-and-sealed-when-it-becomes-public-req-pfd-001
	 */
	public function digestOf(File $file): array {
		$handle = self::readHandle(file: $file);
		try {
			$context = hash_init('sha256');
			$size = 0;
			do {
				$read = hash_update_stream($context, $handle, self::CHUNK_BYTES);
				$size += $read;
			} while ($read > 0);

			return ['sha256' => hash_final($context), 'size' => $size];
		} finally {
			fclose($handle);
		}
	}//end digestOf()

	/**
	 * Open a file for reading, for its digest.
	 *
	 * @param File $file The file.
	 *
	 * @return resource The open handle.
	 *
	 * @throws Exception When the file cannot be opened for reading.
	 */
	private static function readHandle(File $file) {
		try {
			$handle = $file->fopen('r');
		} catch (Throwable $e) {
			throw new Exception('The file was not published: its digest could not be computed: ' . $e->getMessage(), 0, $e);
		}

		if (is_resource($handle) === false) {
			throw new Exception('The file was not published: its digest could not be computed: the file cannot be opened for reading');
		}

		return $handle;
	}//end readHandle()

	/**
	 * Check a published file against its record.
	 *
	 * An unchanged etag and size mean unchanged bytes, so the digest is not
	 * recomputed; otherwise the file is read again and the digests compared.
	 *
	 * @param FileDigest $record The open record.
	 * @param File       $file   The file now.
	 *
	 * @return array{verdict: string, recorded: string, current: string} The verdict and both digests.
	 *
	 * @throws Exception When the file cannot be read.
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-a-published-file-is-checked-against-its-digest-when-it-is-read-req-pfd-002
	 */
	public function verify(FileDigest $record, File $file): array {
		$recorded = (string)$record->getSha256();
		if ((string)$record->getEtag() !== '' && $file->getEtag() === $record->getEtag() && $file->getSize() === $record->getSize()) {
			return ['verdict' => self::IDENTICAL, 'recorded' => $recorded, 'current' => $recorded];
		}

		$current = $this->digestOf(file: $file)['sha256'];
		$verdict = self::CHANGED;
		if (hash_equals($recorded, $current) === true) {
			$verdict = self::IDENTICAL;
		}

		return ['verdict' => $verdict, 'recorded' => $recorded, 'current' => $current];
	}//end verify()

	/**
	 * The uuid and the chain hashes of the audit row that sealed a publication.
	 *
	 * @param FileDigest $record The record.
	 *
	 * @return array{uuid: string|null, hash: string|null, previousHash: string|null} The seal; the hashes null when the row cannot be read.
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-a-published-file-is-checked-against-its-digest-when-it-is-read-req-pfd-002
	 */
	public function sealOf(FileDigest $record): array {
		return $this->trail->sealOf(record: $record);
	}//end sealOf()

	/**
	 * Mark the open record of a published file whose bytes changed, for the operations console.
	 *
	 * Written apart from the audit row, and before it, so the console still
	 * lists the file when the audit write fails or the object is gone.
	 *
	 * @param FileDigest $record  The open record.
	 * @param string     $current The digest the file has now, '' when it is gone or unreadable.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-a-published-file-is-checked-against-its-digest-when-it-is-read-req-pfd-002
	 */
	public function flagMismatch(FileDigest $record, string $current): void {
		$found = new FileDigest();
		$found->setId((int)$record->getId());
		$found->setMismatchAt(new DateTime());
		$found->setMismatchSha256($current);
		$this->digests->flagMismatch(found: $found);
	}//end flagMismatch()

	/**
	 * Write the audit row of a published file whose bytes changed.
	 *
	 * @param ObjectEntity                               $object   The object the file belongs to.
	 * @param array{record: FileDigest, current: string} $mismatch The open record, and the digest the file has now
	 *                                                             ('' when it is gone).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-a-published-file-is-checked-against-its-digest-when-it-is-read-req-pfd-002
	 */
	public function recordMismatch(ObjectEntity $object, array $mismatch): void {
		$this->trail->recordMismatch(object: $object, record: $mismatch['record'], current: $mismatch['current']);
	}//end recordMismatch()

	/**
	 * A new, unsaved record of a publication happening now.
	 *
	 * @param ObjectEntity $object The object the file belongs to.
	 * @param File         $file   The file.
	 *
	 * @return FileDigest The record.
	 *
	 * @throws Exception When the file cannot be read.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) Uuid::v4 is the standard Symfony UID pattern.
	 */
	private function newRecord(ObjectEntity $object, File $file): FileDigest {
		$digest = $this->digestOf(file: $file);

		$record = new FileDigest();
		$record->setUuid(Uuid::v4()->toRfc4122());
		$record->setFileId((int)$file->getId());
		$record->setObjectUuid($object->getUuid());
		$record->setSha256($digest['sha256']);
		$record->setSize($digest['size']);
		$record->setEtag($file->getEtag());
		$record->setPublishedAt(new DateTime());

		return $record;
	}//end newRecord()

	/**
	 * Insert the record, close the earlier open ones, and write the file's metadata.
	 *
	 * @param FileDigest $record The new record.
	 *
	 * @return FileDigest The inserted record.
	 *
	 * @throws Exception When any of it cannot be written.
	 */
	private function recordDigest(FileDigest $record): FileDigest {
		try {
			$record = $this->digests->insert(entity: $record);
			$this->digests->closeOthersThan(kept: $record);

			$this->trail->stampMetadata(fileId: (int)$record->getFileId(), sha256: (string)$record->getSha256());
		} catch (Throwable $e) {
			throw new Exception('The file was not published: its digest could not be recorded: ' . $e->getMessage(), 0, $e);
		}

		return $record;
	}//end recordDigest()
}//end class
