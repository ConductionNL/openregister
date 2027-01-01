<?php

/**
 * The contract callers of DenyResolver type against.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

/**
 * The unconditional and conditional denials for a question, and the SQL that leaves denied rows out.
 */
interface DenyDecisionsInterface {

	/**
	 * The first denial that removes the verb outright, whatever the object.
	 *
	 * @param array|null   $authorization The resolved authorization block.
	 * @param DenyQuestion $question      The verb being decided and the caller's principal names.
	 *
	 * @return array{rule: mixed, principal: string, action: string, conditional: bool}|null The denial, or null.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function unconditionalDenial(?array $authorization, DenyQuestion $question): ?array;

	/**
	 * The denials that only bite on the rows their `match` clause selects.
	 *
	 * @param array|null   $authorization The resolved authorization block.
	 * @param DenyQuestion $question      The verb being decided and the caller's principal names.
	 *
	 * @return array<int, array{rule: mixed, principal: string, action: string, conditional: bool}> The conditional denials.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function conditionalDenials(?array $authorization, DenyQuestion $question): array;

	/**
	 * One platform-appropriate predicate for "this row is NOT denied to this caller".
	 *
	 * @param DenyRowTest $test       The `_authorization` column (qualified by the caller), the verb and the platform.
	 * @param string[]    $principals The caller's principal names.
	 *
	 * @return string A SQL predicate true for rows this caller is not denied.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function notDeniedRowSql(DenyRowTest $test, array $principals): string;
}//end interface
