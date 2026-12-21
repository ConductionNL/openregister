<?php

/**
 * AccessScope: which access checks an object read or write applies.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Value
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Value;

/**
 * Which access checks an object read or write applies.
 *
 * Replaces the `bool $_rbac, bool $_multitenancy` pair on the object contracts
 * (`Kernel\Contracts\Objects\*`): one named value instead of two flags, so a
 * caller says what it means (`AccessScope::System`) rather than
 * `_rbac: false, _multitenancy: false`.
 *
 * - Caller: RBAC and multitenancy both apply (the default).
 * - SkipRbac: multitenancy applies, RBAC does not.
 * - SkipTenancy: RBAC applies, multitenancy does not.
 * - System: neither applies; for system jobs, migrations and seeds.
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */
enum AccessScope {
	case Caller;
	case SkipRbac;
	case SkipTenancy;
	case System;

	/**
	 * Whether this scope applies RBAC permission checks.
	 *
	 * @return bool True for Caller and SkipTenancy.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function appliesRbac(): bool {
		return $this === self::Caller || $this === self::SkipTenancy;
	}//end appliesRbac()

	/**
	 * Whether this scope applies multitenancy (organisation) filtering.
	 *
	 * @return bool True for Caller and SkipRbac.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function appliesMultitenancy(): bool {
		return $this === self::Caller || $this === self::SkipRbac;
	}//end appliesMultitenancy()
}//end enum
