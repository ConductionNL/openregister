<?php

/**
 * BaseImportUpload: who confirms a whole-base import, and the export they uploaded.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Import
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-a-whole-base-from-another-product-is-imported-as-one-job-req-ipc-006
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Import;

/**
 * The confirming administrator and the uploaded export of a whole-base import.
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-a-whole-base-from-another-product-is-imported-as-one-job-req-ipc-006
 */
final class BaseImportUpload {

	/**
	 * Constructor.
	 *
	 * @param string $uid      The administrator confirming.
	 * @param string $format   The product format.
	 * @param string $filePath The uploaded export's temp path.
	 */
	public function __construct(
		public readonly string $uid,
		public readonly string $format,
		public readonly string $filePath,
	) {
	}//end __construct()
}//end class
