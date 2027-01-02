<?php

/**
 * BaseImportTarget: the register and the per-table schemas a base import writes into.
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
 * The register written and the schema written per table.
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-a-whole-base-from-another-product-is-imported-as-one-job-req-ipc-006
 */
final class BaseImportTarget {

	/**
	 * Constructor.
	 *
	 * @param int                $registerId The register written.
	 * @param array<string, int> $schemaIds  The schema written per table.
	 */
	public function __construct(
		public readonly int $registerId,
		public readonly array $schemaIds,
	) {
	}//end __construct()
}//end class
