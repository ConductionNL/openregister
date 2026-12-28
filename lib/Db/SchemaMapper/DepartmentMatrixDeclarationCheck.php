<?php

/**
 * DepartmentMatrixDeclarationCheck: the save-time check of a schema's `authorization.matrix`.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\SchemaMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\SchemaMapper;

use Exception;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\Schema\DeclaredActions;
use OCA\OpenRegister\Service\Rbac\DepartmentMatrixCompiler;
use OCA\OpenRegister\Service\Rbac\DepartmentMatrixValidator;

/**
 * Refuses a department matrix that would compile to a dropped predicate.
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */
final class DepartmentMatrixDeclarationCheck {

	/**
	 * Refuse a broken `authorization.matrix` at save (row B13).
	 *
	 * THIS ONE THROWS for the same reason the hierarchy validator does: the
	 * block decides who reaches which objects, and every way of getting it
	 * wrong is silent afterwards. A matrix on `afdeling` where the schema
	 * declares `department` compiles to a condition on a column that does not
	 * exist, which the SQL builder answers by DROPPING the predicate, and a
	 * rule meant to narrow a group to its own department becomes an
	 * unconditional grant to the whole group. There is no error anywhere on
	 * that path; there is only a group that can suddenly read everything.
	 *
	 * @param Schema $schema The schema being saved.
	 *
	 * @return void
	 *
	 * @throws Exception When the matrix cannot be compiled.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function check(Schema $schema): void {
		$authorization = $schema->getAuthorization();
		if (is_array($authorization) === false || array_key_exists(DepartmentMatrixCompiler::KEY, $authorization) === false) {
			return;
		}

		$findings = (new DepartmentMatrixValidator(declaredActions: (new DeclaredActions())->names(configuration: $schema->getConfiguration())))->validate(
			properties: $schema->getProperties(),
			authorization: $authorization
		);
		if (count($findings) > 0) {
			$messages = array_map(static fn (array $finding) => $finding['message'], $findings);
			throw new Exception('authorization.matrix: ' . implode(' ', $messages));
		}
	}//end check()
}//end class
