<?php

/**
 * OpenRegister schema import update services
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

use OCA\OpenRegister\Service\Schema\SchemaVersioningService;
use OCA\OpenRegister\Service\SchemaImport\Check\ReimportAnswer;

/**
 * The services that update an imported schema from its source.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
 */
final class SchemaImportUpdateServices {
	/**
	 * Bundle the services.
	 *
	 * @param ?SchemaVersioningService $versioning       Classifies, versions and logs a merged definition change (#4102).
	 * @param ?ReimportAnswer          $providerReimport Answers the reimport of a provider-imported schema through its provider.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
	 */
	public function __construct(
		public readonly ?SchemaVersioningService $versioning = null,
		public readonly ?ReimportAnswer $providerReimport = null,
	) {
	}//end __construct()
}//end class
