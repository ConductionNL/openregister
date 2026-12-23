<?php

/**
 * OpenRegister schema providers controller services
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Service\SchemaImport\ProviderImportService;
use OCA\OpenRegister\Service\SchemaImport\ProviderSchemaImport;

/**
 * The read and import services of the schema providers API.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-004
 */
final class SchemaProviderImports {
	/**
	 * Bundle the services.
	 *
	 * @param ProviderImportService $providerImport Probe and browse per provider.
	 * @param ProviderSchemaImport  $schemaImport   Preview and import of one reference.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-004
	 */
	public function __construct(
		public readonly ProviderImportService $providerImport,
		public readonly ProviderSchemaImport $schemaImport,
	) {
	}//end __construct()
}//end class
