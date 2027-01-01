<?php
/**
 * TextSignatureStoreInterface: the text signature of an extracted file.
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
 * Stores and forgets the text signature of a file, as text extraction does after it writes or drops a
 * file's chunks.
 *
 * Search owns the signatures (TextSignatureStore, bound in SearchWiring); file storage asks through this contract.
 *
 * @spec openspec/specs/duplicate-detection/spec.md#requirement-every-extracted-file-carries-a-text-signature-req-ndt-001
 */
interface TextSignatureStoreInterface {

	/**
	 * Compute the signature of a file's text and store it in place of any earlier one.
	 *
	 * @param int    $fileId The Nextcloud file id.
	 * @param string $text   The file's extracted text.
	 *
	 * @return bool Whether the row was stored.
	 *
	 * @spec openspec/specs/duplicate-detection/spec.md#requirement-every-extracted-file-carries-a-text-signature-req-ndt-001
	 */
	public function store(int $fileId, string $text): bool;

	/**
	 * Remove the signature of a file whose chunks are replaced or removed.
	 *
	 * @param int $fileId The Nextcloud file id.
	 *
	 * @return bool Whether the delete ran.
	 *
	 * @spec openspec/specs/duplicate-detection/spec.md#requirement-every-extracted-file-carries-a-text-signature-req-ndt-001
	 */
	public function forget(int $fileId): bool;
}//end interface
