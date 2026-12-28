<?php

/**
 * OpenRegister reveal relation sources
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

use OCA\OpenRegister\Kernel\Contracts\Core\RevealInterface;

/**
 * The magic tables and the reveal rules the reveal-withholding step decides with.
 *
 * @spec openspec/specs/authorization-rbac/spec.md
 */
final readonly class RevealRelationSources {
	/**
	 * Bundle the collaborators.
	 *
	 * @param RevealRelationTables $tables The magic tables and the connection.
	 * @param RevealInterface      $reveal Names the explicit-reveal properties of a schema.
	 *
	 * @spec openspec/specs/authorization-rbac/spec.md
	 */
	public function __construct(
		public RevealRelationTables $tables,
		public RevealInterface $reveal,
	) {
	}//end __construct()
}//end class
