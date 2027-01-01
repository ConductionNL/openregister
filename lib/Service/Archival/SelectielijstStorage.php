<?php

/**
 * Where the selectielijst lives, and how its rows are read and written.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Archival
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Archival;

use OCA\OpenRegister\Kernel\Contracts\Compliance\ArchivalSettingsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterSchemaCatalogInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectWriterInterface;

/**
 * The selectielijst store: the settings that name its register, schema and
 * version in use, the catalog its rows are read through, and the writer that
 * stores a row.
 *
 * An ADR-011 Rule 4 aggregate, autowired. Its consumers are
 * SelectielijstResolver, SelectielijstImportService and SelectionListSeeder.
 *
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 */
final class SelectielijstStorage {
	/**
	 * Bundle the collaborators.
	 *
	 * @param ArchivalSettingsInterface       $settings Names the selectielijst register, schema and version in use.
	 * @param RegisterSchemaCatalogInterface          $catalog  The register, schema and object mappers.
	 * @param ObjectWriterInterface           $writer   Stores a row.
	 */
	public function __construct(
		public readonly ArchivalSettingsInterface $settings,
		public readonly RegisterSchemaCatalogInterface $catalog,
		public readonly ObjectWriterInterface $writer,
	) {
	}//end __construct()
}//end class
