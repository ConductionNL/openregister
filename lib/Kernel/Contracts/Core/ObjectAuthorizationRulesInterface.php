<?php

/**
 * ObjectAuthorizationRulesInterface: the authorization block of a schema or object, its matrix and the groups it names per action.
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
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;

/**
 * The authorization block of a schema or object, its matrix and the groups it names per action.
 *
 * A role of ObjectAccessInterface; type a caller against the role it uses instead of the whole interface.
 */
interface ObjectAuthorizationRulesInterface {

	/**
	 * The authorization-block key that holds a department matrix
	 * (`DepartmentMatrixCompiler::KEY`, asserted equal by a unit test).
	 *
	 * @var string
	 */
	public const MATRIX_KEY = 'matrix';

	/**
	 * The matrix key naming the provider its rows come from
	 * (`DepartmentMatrixValidator::ROWS_FROM_KEY`, asserted equal by a unit test).
	 *
	 * @var string
	 */
	public const MATRIX_ROWS_FROM_KEY = 'rowsFrom';

	/**
	 * The authorization-block key that names an object's owning group
	 * (`ObjectScopeResolverInterface::OWNER_GROUP_KEY`, asserted equal by a unit test).
	 *
	 * @var string
	 */
	public const OWNER_GROUP_KEY = 'ownerGroup';

	/**
	 * The effective authorization block of a schema, for one object when given.
	 *
	 * @param Schema        $schema The schema.
	 * @param ?ObjectEntity $object The object, when the rules depend on it.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function resolveAuthorization(Schema $schema, ?ObjectEntity $object=null): ?array;

	/**
	 * The authorization block as declared, before the matrix is compiled, expiries applied or a token narrows it.
	 *
	 * @param Schema        $schema The schema.
	 * @param ?ObjectEntity $object The object, whose own block layers on top.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @throws \Exception When the register cascade cannot be resolved; callers deny.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function resolveDeclaredAuthorization(Schema $schema, ?ObjectEntity $object=null): ?array;

	/**
	 * A schema's declared department matrix with the rows its providing apps contribute.
	 *
	 * @param Schema               $schema The schema whose matrix this is.
	 * @param array<string, mixed> $matrix The declared matrix.
	 *
	 * @return array<string, mixed> The matrix as the checks compile it.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function matrixWithAppRows(Schema $schema, array $matrix): array;

	/**
	 * The group entries an authorization block grants an action to; empty means every group.
	 *
	 * @param array<string, mixed>|null $authorization The schema's authorization block.
	 * @param string                    $action        The action.
	 *
	 * @return array<int, mixed>
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function getAuthorizedGroups(?array $authorization, string $action): array;

	/**
	 * The parent property of the hierarchy a schema declares, the one access inheritance travels along; null without one.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return string|null The parent property, or null without a hierarchy.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function hierarchyParentOf(Schema $schema): ?string;
}//end interface
