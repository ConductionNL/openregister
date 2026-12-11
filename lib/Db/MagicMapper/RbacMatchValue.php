<?php

/**
 * OpenRegister RbacMatchValue
 *
 * Whether a resolved RBAC match value is compared for equality.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Db\MagicMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/auth-system/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

/**
 * Whether a resolved RBAC match value is compared for equality.
 *
 * A pure function with no state and no collaborators, reached by name from the
 * QueryBuilder match compiler (listed in phpmd.xml StaticAccess). Split out of
 * RbacMatchSql, whose isEqualityValue() delegates here, so the raw-SQL and the
 * QueryBuilder compilers keep one answer.
 *
 * @category Service
 * @package  OCA\OpenRegister\Db\MagicMapper
 *
 * @spec openspec/specs/auth-system/spec.md
 * @spec openspec/changes/openregister-legacy-quality-cleanup/tasks.md
 */
final class RbacMatchValue {

	/**
	 * Whether a resolved match value is compared for equality.
	 *
	 * @param mixed $value The resolved value.
	 *
	 * @return bool True for a string, a number or a boolean.
	 * @spec openspec/changes/openregister-legacy-quality-cleanup/tasks.md
	 */
	public static function isEquality(mixed $value): bool {
		return is_string($value) === true || is_numeric($value) === true || is_bool($value) === true;
	}//end isEquality()
}//end class
