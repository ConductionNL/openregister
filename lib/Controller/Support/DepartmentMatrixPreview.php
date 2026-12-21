<?php

/**
 * OpenRegister department matrix preview
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;


use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Object\PermissionHandlerInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IUser;

/**
 * The answers of the administrator's preview of a schema's department matrix
 * for one user: 403, 404, or the compiled scopes.
 *
 * @spec openspec/changes/archive/2026-11-30-rbac-department-role-matrix/tasks.md
 */
final class DepartmentMatrixPreview {
	/**
	 * Constructor.
	 *
	 * @param SchemaMapperInterface      $schemaMapper      Schema lookup.
	 * @param PermissionHandlerInterface $permissionHandler Compiles the matrix for a user.
	 *
	 * @spec openspec/changes/archive/2026-11-30-rbac-department-role-matrix/tasks.md
	 */
	public function __construct(
		private readonly SchemaMapperInterface $schemaMapper,
		private readonly PermissionHandlerInterface $permissionHandler,
	) {
	}//end __construct()

	/**
	 * The 403 for a caller who is not an administrator.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-11-30-rbac-department-role-matrix/tasks.md
	 */
	public function forbidden(): JSONResponse {
		return new JSONResponse(['error' => 'Only an administrator can preview a rights matrix'], Http::STATUS_FORBIDDEN);
	}//end forbidden()

	/**
	 * The preview for one user, or 404 for an unknown user or schema.
	 *
	 * A matrix row the compiler cannot use compiles to nothing, as it does on
	 * the authorization path, so the preview shows exactly what enforcement
	 * will do.
	 *
	 * @param string     $id     The schema (id|uuid|slug).
	 * @param IUser|null $target The user previewed; null when not found.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-11-30-rbac-department-role-matrix/tasks.md
	 */
	public function forUser(string $id, ?IUser $target): JSONResponse {
		if ($target === null) {
			return new JSONResponse(['error' => 'User not found'], Http::STATUS_NOT_FOUND);
		}

		try {
			// Stays global: the matrix preview route names only the schema and the user.
			$schema = $this->schemaMapper->find($id);
		} catch (DoesNotExistException | MultipleObjectsReturnedException) {
			return new JSONResponse(['error' => 'Schema not found'], Http::STATUS_NOT_FOUND);
		}

		$preview = $this->permissionHandler->previewDepartmentMatrix($schema, $target);

		return new JSONResponse(['schema' => $schema->getId(), 'user' => $target->getUID()] + $preview);
	}//end forUser()
}//end class
