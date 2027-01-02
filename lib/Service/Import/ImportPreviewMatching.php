<?php

/**
 * OpenRegister Import Preview Matching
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

use OCA\OpenRegister\Kernel\Contracts\Core\Import\MatchLookupInterface;
use OCA\OpenRegister\Service\ImportService;
use OCA\OpenRegister\Service\MigrationPack\MappingEngine;
use OCA\OpenRegister\Service\MigrationPackService;

/**
 * How a source row becomes a candidate object: the match lookup, the saved column mapping and the row transform.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
final readonly class ImportPreviewMatching {

	/**
	 * The saved column mapping.
	 *
	 * @var MappingEngine
	 */
	public MappingEngine $mappingEngine;

	/**
	 * Saved mappings.
	 *
	 * @var MigrationPackService
	 */
	public MigrationPackService $packService;

	/**
	 * Bundle the collaborators.
	 *
	 * @param MatchLookupInterface        $matchResolver The match lookup.
	 * @param ImportSavedMappings         $mappings      The saved column mappings and the engine that applies them.
	 * @param ImportService               $importService The row transform the write path uses.
	 * @param ImportProvenanceLedger|null $provenance    Which object a migration record became (#4167).
	 */
	public function __construct(
		public MatchLookupInterface $matchResolver,
		ImportSavedMappings $mappings,
		public ImportService $importService,
		public ?ImportProvenanceLedger $provenance=null,
	) {
		$this->mappingEngine = $mappings->mappingEngine;
		$this->packService   = $mappings->packService;
	}//end __construct()
}//end class
