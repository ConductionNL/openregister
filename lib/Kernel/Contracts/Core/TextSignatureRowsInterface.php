<?php
/**
 * TextSignatureRowsInterface: the stored text signatures of a set of files.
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
 * Reads the stored text signature rows of files, as near-duplicate grouping does before it compares them.
 *
 * Core owns the rows (TextSignatureMapper); the search area's grouping asks through this contract.
 *
 * @spec openspec/specs/duplicate-detection/spec.md#requirement-near-identical-documents-are-grouped-by-their-text-req-ndt-002
 */
interface TextSignatureRowsInterface {

	/**
	 * The stored signature row of each of these files that has one, keyed by file id.
	 *
	 * @param list<int> $fileIds The file ids.
	 *
	 * @return array<int, \OCA\OpenRegister\Db\TextSignature> The rows; a file without a row is absent.
	 *
	 * @spec openspec/specs/duplicate-detection/spec.md#requirement-near-identical-documents-are-grouped-by-their-text-req-ndt-002
	 */
	public function findByFileIds(array $fileIds): array;
}//end interface
