<?php

/**
 * OpenRegister Import Saved Mappings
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
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Import;

use OCA\OpenRegister\Service\MigrationPack\MappingEngine;
use OCA\OpenRegister\Service\MigrationPackService;

/**
 * The saved column mappings and the engine that applies one to a source row.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
final readonly class ImportSavedMappings {

	/**
	 * Bundle the two.
	 *
	 * @param MappingEngine        $mappingEngine Applies a saved column mapping.
	 * @param MigrationPackService $packService   Saved mappings.
	 */
	public function __construct(
		public MappingEngine $mappingEngine,
		public MigrationPackService $packService,
	) {
	}//end __construct()
}//end class
