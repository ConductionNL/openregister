<?php

/**
 * OpenRegister tables seed sources
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Repair
 * @package  OCA\OpenRegister\Repair\Support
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

namespace OCA\OpenRegister\Repair\Support;

use OCA\OpenRegister\Service\ObjectSource\TablesCatalogueInterface;
use OCA\OpenRegister\Service\ObjectSource\TablesSchemaReconcilerInterface;

/**
 * The Tables catalogue and the schema reconciler the virtual-schema seed reads and writes with.
 *
 * @spec openspec/specs/tables-virtual-register/spec.md
 */
final readonly class TablesSeedSources {
	/**
	 * Bundle the collaborators.
	 *
	 * @param TablesCatalogueInterface        $reader      Guarded gateway to Tables services.
	 * @param TablesSchemaReconcilerInterface $syncService Schema reconcile logic.
	 *
	 * @spec openspec/specs/tables-virtual-register/spec.md
	 */
	public function __construct(
		public TablesCatalogueInterface $reader,
		public TablesSchemaReconcilerInterface $syncService,
	) {
	}//end __construct()
}//end class
