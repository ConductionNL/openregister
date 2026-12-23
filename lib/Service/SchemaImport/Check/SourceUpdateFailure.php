<?php

/**
 * OpenRegister Schema Import — SourceUpdateFailure.
 *
 * The error body of a failed update check or reimport; a reference gone upstream says how to relink.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\SchemaImport\Check
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\SchemaImport\Check;

use OCA\OpenRegister\Exception\SchemaImportException;

/**
 * Error bodies for the source-update check and the reimport.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
 */
final class SourceUpdateFailure {

	/**
	 * The error body: reference_not_found with the relink hint for a 404, else source_update_failed.
	 *
	 * @param SchemaImportException $exception The failure.
	 *
	 * @return array{error: string, message: string, detail: array<string, mixed>}
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
	 */
	public function body(SchemaImportException $exception): array {
		if ($exception->getHttpStatus() !== 404) {
			return ['error' => 'source_update_failed', 'message' => $exception->getMessage(), 'detail' => []];
		}

		$message = 'The provider no longer has this reference. Relink the schema to another reference of the same provider; your properties stay.';
		return ['error' => 'reference_not_found', 'message' => $message, 'detail' => ['action' => 'relink', 'reason' => $exception->getMessage()]];
	}//end body()

}//end class
