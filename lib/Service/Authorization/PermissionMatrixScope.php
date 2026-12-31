<?php

/**
 * OpenRegister PermissionMatrixScope
 *
 * The level a permission matrix export was read at and the deny enforcement mode it was read under.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Authorization
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/rbac-scopes/spec.md#requirement-an-administrator-exports-the-full-authorisation-matrix-with-provenance-req-rah-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Authorization;

/**
 * How the rows of an export were read: at which level and under which deny mode.
 *
 * @spec openspec/specs/rbac-scopes/spec.md#requirement-an-administrator-exports-the-full-authorisation-matrix-with-provenance-req-rah-001
 */
final class PermissionMatrixScope {

	/**
	 * Constructor.
	 *
	 * @param string $level           `group` or `user`.
	 * @param string $denyEnforcement The deny enforcement mode the rows were read under.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-an-administrator-exports-the-full-authorisation-matrix-with-provenance-req-rah-001
	 */
	public function __construct(
		public readonly string $level,
		public readonly string $denyEnforcement,
	) {
	}//end __construct()
}//end class
