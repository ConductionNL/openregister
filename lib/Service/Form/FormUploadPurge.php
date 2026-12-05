<?php

/**
 * Purging the upload store: expired records with their bytes, expired claims, and bytes whose record was never written.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Form
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/form-destination-validator/specs/form-destination/spec.md#requirement-upload-tokens-must-hold-bytes-only-and-expire
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Form;

use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\SimpleFS\ISimpleFile;
use OCP\Files\SimpleFS\ISimpleFolder;

/**
 * One pass over the upload store folder.
 *
 * @spec openspec/changes/form-destination-validator/specs/form-destination/spec.md#requirement-upload-tokens-must-hold-bytes-only-and-expire
 */
final class FormUploadPurge {

	/**
	 * Constructor.
	 *
	 * @param ITimeFactory $time The clock, for the claims an expired record leaves.
	 */
	public function __construct(
		private readonly ITimeFactory $time,
	) {

	}//end __construct()

	/**
	 * Purge the store folder: every expired token, expired claim and orphaned upload.
	 *
	 * @param ISimpleFolder $folder The store folder.
	 *
	 * @return int How many tokens were deleted.
	 *
	 * @spec openspec/changes/form-destination-validator/specs/form-destination/spec.md#requirement-upload-tokens-must-hold-bytes-only-and-expire
	 */
	public function run(ISimpleFolder $folder): int {
		return $this->purgeFolder(run: new FormUploadPurgeRun(folder: $folder, now: $this->time->getTime()));
	}//end run()

	/**
	 * Purge the store folder, file by file in listing order.
	 *
	 * @param FormUploadPurgeRun $run The purge.
	 *
	 * @return int How many files were deleted.
	 *
	 * @spec openspec/changes/form-destination-validator/specs/form-destination/spec.md#requirement-upload-tokens-must-hold-bytes-only-and-expire
	 */
	private function purgeFolder(FormUploadPurgeRun $run): int {
		$deleted = 0;
		foreach ($run->folder->getDirectoryListing() as $file) {
			[$count, $token] = $this->purgeFile(run: $run, file: $file);
			$deleted += $count;
			if ($token !== null) {
				$run->gone[$token] = true;
			}
		}

		return $deleted;
	}//end purgeFolder()

	/**
	 * Purge one file of the store: an expired record with its bytes, an expired claim, or orphaned bytes.
	 *
	 * @param FormUploadPurgeRun $run  The purge.
	 * @param ISimpleFile        $file A file of the folder.
	 *
	 * @return array{0: int, 1: string|null} How many were deleted, and the token deleted with its record.
	 */
	private function purgeFile(FormUploadPurgeRun $run, ISimpleFile $file): array {
		$name = $file->getName();
		if (str_ends_with($name, '.json') === true) {
			return $this->purgeRecord(run: $run, token: substr($name, 0, -5));
		}

		if (str_ends_with($name, FormUploadClaims::SUFFIX) === true) {
			return [(new FormUploadClaims(time: $this->time))->purgeIfExpired(file: $file), null];
		}

		if ($this->isOrphanedBytes(run: $run, file: $file) === true) {
			$file->delete();

			return [1, null];
		}

		return [0, null];
	}//end purgeFile()

	/**
	 * Delete a token whose record expired or cannot be read.
	 *
	 * @param FormUploadPurgeRun $run   The purge.
	 * @param string             $token The token.
	 *
	 * @return array{0: int, 1: string|null} 1 and the token when deleted, else 0 and null.
	 */
	private function purgeRecord(FormUploadPurgeRun $run, string $token): array {
		$meta = (new FormUploadTokenFiles(folder: $run->folder))->record(token: $token);
		if ($meta !== null && $meta['expiresAt'] > $run->now) {
			return [0, null];
		}

		(new FormUploadTokenFiles(folder: $run->folder))->delete(token: $token);

		return [1, $token];
	}//end purgeRecord()

	/**
	 * Whether a file is the bytes of an upload whose record was never written, and old enough not to be in flight.
	 * issue() writes the bytes first, so a failed second write leaves a `.bin`
	 * nothing else lists. One younger than a token's lifetime may still be an
	 * upload in flight, and is left alone.
	 *
	 * @param FormUploadPurgeRun $run  The purge, with the tokens it already deleted.
	 * @param ISimpleFile        $file A file of the folder.
	 *
	 * @return bool True when the purge deletes it.
	 */
	private function isOrphanedBytes(FormUploadPurgeRun $run, ISimpleFile $file): bool {
		$name = $file->getName();
		if (str_ends_with($name, '.bin') === false) {
			return false;
		}

		$token = substr($name, 0, -4);

		return isset($run->gone[$token]) === false
			&& $run->folder->fileExists($token . '.json') === false
			&& ($file->getMTime() + FormUploadStore::TTL) <= $run->now;
	}//end isOrphanedBytes()
}//end class
