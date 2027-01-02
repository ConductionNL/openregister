<?php

/**
 * OpenRegister reveal relation tables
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

use OCA\OpenRegister\Command\MagicTableSelection;
use OCP\IDBConnection;

/**
 * The magic tables and the connection the reveal-withholding step rewrites rows through.
 *
 * @spec openspec/specs/authorization-rbac/spec.md
 */
final readonly class RevealRelationTables {
	/**
	 * Bundle the collaborators.
	 *
	 * @param MagicTableSelection $selection The magic tables.
	 * @param IDBConnection       $db        The connection.
	 *
	 * @spec openspec/specs/authorization-rbac/spec.md
	 */
	public function __construct(
		public MagicTableSelection $selection,
		public IDBConnection $db,
	) {
	}//end __construct()
}//end class
