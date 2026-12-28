<?php

/**
 * RecordNotFoundError: the NOT_FOUND error GraphQL raises for a missing record.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

use GraphQL\Error\Error;

/**
 * Builds the one NOT_FOUND error the resolver raises and the error formatter hands out,
 * so both read the same message and extension code without naming each other.
 *
 * @spec openspec/specs/graphql-api/spec.md#requirement-graphql-must-enforce-schema-level-rbac-via-permissionhandler
 */
final class RecordNotFoundError {

	/**
	 * The NOT_FOUND error for a record of a type.
	 *
	 * @param string $type The object type.
	 * @param string $id   The requested id.
	 *
	 * @return Error The GraphQL error, with extension code NOT_FOUND.
	 *
	 * @spec openspec/specs/graphql-api/spec.md#requirement-graphql-must-enforce-schema-level-rbac-via-permissionhandler
	 */
	public static function of(string $type, string $id): Error {
		return new Error(
			"$type with ID '$id' not found",
			null,
			null,
			[],
			null,
			null,
			['code' => 'NOT_FOUND']
		);
	}//end of()
}//end class
