<?php

/**
 * The Tables gateway and the reconciler occ openregister:tables:sync works with.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Command
 * @package  OCA\OpenRegister\Command
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/tables-virtual-register/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Command;

use OCA\OpenRegister\Kernel\Contracts\Core\TablesCatalogueInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\TablesSchemaReconcilerInterface;

/**
 * The Tables gateway and the reconciler occ openregister:tables:sync works with.
 *
 * @spec openspec/specs/tables-virtual-register/spec.md
 */
final class TablesSyncServices {
	/**
	 * Bundle the services.
	 *
	 * @param TablesCatalogueInterface        $reader     Guarded gateway to Tables services.
	 * @param TablesSchemaReconcilerInterface $reconciler Schema reconcile logic.
	 *
	 * @spec openspec/specs/tables-virtual-register/spec.md
	 */
	public function __construct(
		public readonly TablesCatalogueInterface $reader,
		public readonly TablesSchemaReconcilerInterface $reconciler,
	) {
	}//end __construct()
}//end class
