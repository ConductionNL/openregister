<?php
/**
 * TextSignatureWritesInterface: the writes to the stored text signatures of files.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

/**
 * Stores and removes the text signature row of a file, as the signature store does after an extraction.
 *
 * Core owns the rows (TextSignatureMapper); the search area's store writes through this contract.
 *
 * @spec openspec/specs/duplicate-detection/spec.md#requirement-every-extracted-file-carries-a-text-signature-req-ndt-001
 */
interface TextSignatureWritesInterface {

	/**
	 * Store a file's signature record in place of any earlier one, so a file holds exactly one.
	 *
	 * @param int                                                                      $fileId The file id.
	 * @param array{signature: list<int>|null, shingleCount: int, textSha256: string} $record The record from the signature service.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/duplicate-detection/spec.md#requirement-every-extracted-file-carries-a-text-signature-req-ndt-001
	 */
	public function storeRecord(int $fileId, array $record): void;

	/**
	 * Remove the signature row of a file.
	 *
	 * @param int $fileId The file id.
	 *
	 * @return int The number of rows deleted.
	 *
	 * @spec openspec/specs/duplicate-detection/spec.md#requirement-every-extracted-file-carries-a-text-signature-req-ndt-001
	 */
	public function deleteByFileId(int $fileId): int;
}//end interface
