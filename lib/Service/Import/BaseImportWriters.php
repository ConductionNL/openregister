<?php

/**
 * BaseImportWriters: what writes a confirmed base's register, schemas and tables.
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

use OCA\OpenRegister\Db\ConfigurationMapperInterface;
use OCA\OpenRegister\Db\ImportPreviewRowMapperInterface;
use OCA\OpenRegister\Service\ConfigurationTransferInterface;

/**
 * The writers of a whole-base import: the configuration import for the register and schemas,
 * the configuration record that tracks them, and the preview that commits each table.
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-a-whole-base-from-another-product-is-imported-as-one-job-req-ipc-006
 */
final class BaseImportWriters {

	/**
	 * Constructor.
	 *
	 * @param ConfigurationTransferInterface  $transfer       Writes the register and schemas.
	 * @param ConfigurationMapperInterface    $configurations Tracks what the import wrote.
	 * @param ImportPreviewServiceInterface   $previews       Previews and commits each table.
	 * @param ImportPreviewRowMapperInterface $rows           Reads which object each row became.
	 */
	public function __construct(
		public readonly ConfigurationTransferInterface $transfer,
		public readonly ConfigurationMapperInterface $configurations,
		public readonly ImportPreviewServiceInterface $previews,
		public readonly ImportPreviewRowMapperInterface $rows,
	) {
	}//end __construct()
}//end class
