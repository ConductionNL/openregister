<?php

/**
 * OpenRegister RoleGain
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
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\Schema;

/**
 * The actions one role gains when a register's role definitions are replaced.
 *
 * @spec openspec/specs/rbac-scopes/spec.md#requirement-nobody-grants-a-right-they-do-not-hold-req-rah-002
 */
final class RoleGain {

	/**
	 * Constructor.
	 *
	 * @param string             $role    The role that gains actions.
	 * @param array<int, string> $actions The gained actions.
	 */
	public function __construct(
		public readonly string $role,
		public readonly array $actions,
	) {
	}//end __construct()

	/**
	 * The gained actions on some schemas, for the grant ceiling.
	 *
	 * @param array<int, Schema> $schemas The schemas the role reaches.
	 *
	 * @return CeilingGrants The grants to judge.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-nobody-grants-a-right-they-do-not-hold-req-rah-002
	 */
	public function onSchemas(array $schemas): CeilingGrants {
		return new CeilingGrants(actions: $this->actions, schemas: $schemas);
	}//end onSchemas()
}//end class
