<?php

/**
 * ObjectAccess: which access scoping an object read or write applies, in place of the `_rbac` and `_multitenancy` flags.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Objects
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Objects;

/**
 * The access scoping of an object call: role-based access, organisation (tenant) scoping, both or neither.
 *
 * The object contracts take a `_rbac` and a `_multitenancy` flag today. Callers
 * pass them as runtime values, so the pair cannot become two method names; this
 * enum names the four combinations instead.
 */
enum ObjectAccess {
	// Role-based access and organisation scoping both apply: what a user may see.
	case Scoped;

	// Only role-based access applies; objects of every organisation are in reach.
	case RbacOnly;

	// Only organisation scoping applies; role-based access is not checked.
	case TenancyOnly;

	// Neither applies: a system read or write.
	case Unscoped;

	/**
	 * The access a legacy `_rbac` and `_multitenancy` pair stands for.
	 *
	 * @param bool $rbac         Whether role-based access applies.
	 * @param bool $multitenancy Whether organisation scoping applies.
	 *
	 * @return self
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) This is the one bridge from the legacy flag pair.
	 */
	public static function fromFlags(bool $rbac, bool $multitenancy): self {
		return match ([$rbac, $multitenancy]) {
			[true, true] => self::Scoped,
			[true, false] => self::RbacOnly,
			[false, true] => self::TenancyOnly,
			default => self::Unscoped,
		};
	}//end fromFlags()

	/**
	 * Whether role-based access applies.
	 *
	 * @return bool
	 */
	public function checksRbac(): bool {
		return $this === self::Scoped || $this === self::RbacOnly;
	}//end checksRbac()

	/**
	 * Whether organisation scoping applies.
	 *
	 * @return bool
	 */
	public function scopesTenancy(): bool {
		return $this === self::Scoped || $this === self::TenancyOnly;
	}//end scopesTenancy()
}//end enum
