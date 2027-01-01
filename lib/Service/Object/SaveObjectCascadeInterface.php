<?php

/**
 * The cascade scope in which SaveObject creates related objects.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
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

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\NotAuthorizedException;

/**
 * Enters and leaves a cascade, and refuses a cascade create the caller may not make.
 *
 * Every method is described on the implementation of SaveObjectInterface.
 */
interface SaveObjectCascadeInterface {

	/**
	 * Record the permission mode of a save whose cascades are about to run.
	 *
	 * Paired with leaveCascadeScope() in a finally. A nested object created
	 * inside the scope is checked for create rights unless an enclosing save
	 * runs with RBAC off.
	 *
	 * @param bool $_rbac Whether the enclosing save applies RBAC.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) RBAC flag follows the save API
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function enterCascadeScope(bool $_rbac): void;

	/**
	 * Close the scope opened by the matching enterCascadeScope().
	 *
	 * @return void
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function leaveCascadeScope(): void;

	/**
	 * Refuse a nested object the caller may not create.
	 *
	 * A cascade creates every nested inline object as a new row of the
	 * property's target schema, so the caller needs create rights there,
	 * just as for a direct create. Skipped only when an enclosing save runs
	 * with RBAC off. With no enclosing save the check runs.
	 *
	 * @param Schema      $schema   The schema the nested object is created in.
	 * @param string|null $register The register it is created in, when known.
	 *
	 * @return void
	 *
	 * @throws NotAuthorizedException When the caller may not create objects in the schema.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function assertMayCascadeCreate(Schema $schema, ?string $register = null): void;
}//end interface
