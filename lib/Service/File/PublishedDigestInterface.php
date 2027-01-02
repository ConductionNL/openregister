<?php

/**
 * PublishedDigestInterface
 *
 * The published-file digest operations and constants that callers outside the file component use.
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
 *
 * @spec openspec/specs/file-actions/spec.md#requirement-a-files-digest-is-recorded-and-sealed-when-it-becomes-public-req-pfd-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\File;

use Closure;
use Exception;
use OCA\OpenRegister\Db\FileDigest;
use OCA\OpenRegister\Db\ObjectEntity;
use OCP\Files\File;

/**
 * What PublishedDigestService does for its callers. Callers depend on this interface, not on the class.
 *
 * The constants are declared here and PublishedDigestService inherits them, so
 * PublishedDigestService::IDENTICAL and the others still resolve.
 */
interface PublishedDigestInterface {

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
	 * Make a file public with its digest recorded and sealed, or not at all.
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
	public function publishSealed(ObjectEntity $object, File $file, Closure $makePublic): FileDigest;

	/**
	 * Close the open record of a file that stopped being public.
	 *
	 * @param int $fileId The Nextcloud file id.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-a-files-digest-is-recorded-and-sealed-when-it-becomes-public-req-pfd-001
	 */
	public function closePublication(int $fileId): void;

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
	public function digestOf(File $file): array;

	/**
	 * Check a published file against its record.
	 *
	 * @param FileDigest $record The open record.
	 * @param File       $file   The file now.
	 *
	 * @return array{verdict: string, recorded: string, current: string} The verdict and both digests.
	 *
	 * @throws Exception When the file cannot be read.
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-a-files-digest-is-recorded-and-sealed-when-it-becomes-public-req-pfd-001
	 */
	public function verify(FileDigest $record, File $file): array;

	/**
	 * The uuid and the chain hashes of the audit row that sealed a publication.
	 *
	 * @param FileDigest $record The record.
	 *
	 * @return array{uuid: string|null, hash: string|null, previousHash: string|null} The seal; the hashes null when the row cannot be read.
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-a-files-digest-is-recorded-and-sealed-when-it-becomes-public-req-pfd-001
	 */
	public function sealOf(FileDigest $record): array;

	/**
	 * Mark the open record of a published file whose bytes changed, for the operations console.
	 *
	 * @param FileDigest $record  The open record.
	 * @param string     $current The digest the file has now, '' when it is gone or unreadable.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-a-files-digest-is-recorded-and-sealed-when-it-becomes-public-req-pfd-001
	 */
	public function flagMismatch(FileDigest $record, string $current): void;

	/**
	 * Write the audit row of a published file whose bytes changed.
	 *
	 * @param ObjectEntity                               $object   The object the file belongs to.
	 * @param array{record: FileDigest, current: string} $mismatch The open record, and the digest the file has now.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-a-files-digest-is-recorded-and-sealed-when-it-becomes-public-req-pfd-001
	 */
	public function recordMismatch(ObjectEntity $object, array $mismatch): void;
}//end interface
