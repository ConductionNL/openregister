<?php

/**
 * Who may run a bulk operation on which schema.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/data-import-export/spec.md
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Service\Rbac\RbacCollaborators;
use OCA\OpenRegister\Service\Rbac\SchemaManageGateInterface;
use OCA\OpenRegister\Service\Schemas\RowSchemaRefsInRegister;
use OCA\OpenRegister\Service\Schemas\SchemaRefInRegister;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;

/**
 * The refusals of the bulk routes: schema manage rights, administrator-only
 * operations, and a register or schema that does not exist.
 *
 * Bulk-writing objects is a high-impact write, so it is gated on the manage
 * right of the target schema (default secure: administrators only when no
 * manage rule exists). Mixed-schema batches name their schema per row, and
 * every schema the rows name passes the same gate.
 */
final class BulkSchemaGate {
	/**
	 * The services the bulk routes run on.
	 *
	 * @var BulkControllerServices
	 */
	private readonly BulkControllerServices $services;

	/**
	 * Bundle the bulk services.
	 *
	 * @param BulkControllerServices $services The services the bulk routes run on.
	 */
	public function __construct(BulkControllerServices $services) {
		$this->services = $services;
	}//end __construct()

	/**
	 * The manage gate: the injected one, or one built from the session.
	 *
	 * @return SchemaManageGateInterface The gate.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) RbacCollaborators is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function manageGate(): SchemaManageGateInterface {
		return ($this->services->store->schemaManageGate ?? RbacCollaborators::schemaManageGate(
			userSession: $this->services->platform->userSession,
			groupManager: $this->services->platform->groupManager,
			schemaMapper: $this->services->store->schemaMapper
		));
	}//end manageGate()

	/**
	 * Whether the caller is an administrator.
	 *
	 * @return bool True for an administrator.
	 */
	public function callerIsAdministrator(): bool {
		return $this->manageGate()->callerIsAdministrator();
	}//end callerIsAdministrator()

	/**
	 * The refusal of an administrator-only operation for anyone else, or null.
	 *
	 * @param string $error The message of the refusal.
	 *
	 * @return JSONResponse|null A 403, or null for an administrator.
	 */
	public function adminOnly(string $error): ?JSONResponse {
		if ($this->callerIsAdministrator() === true) {
			return null;
		}

		return BulkRefusals::forbidden(error: $error);
	}//end adminOnly()

	/**
	 * The refusal of a whole-table delete for anyone but an administrator, or null.
	 *
	 * @return JSONResponse|null A 403, or null for an administrator.
	 */
	public function wholeTableDeleteRefusal(): ?JSONResponse {
		if ($this->callerIsAdministrator() === true) {
			return null;
		}

		return new JSONResponse(
			data: ['error' => 'Deleting every object of a schema or register is for administrators.'],
			statusCode: Http::STATUS_FORBIDDEN
		);
	}//end wholeTableDeleteRefusal()

	/**
	 * The refusal of a single-schema bulk write the caller may not manage, or null.
	 *
	 * Mixed-schema (0) batches are checked per row by refusedRowSchemas().
	 *
	 * @param int $schemaId The resolved schema id, 0 for a mixed-schema batch.
	 *
	 * @return JSONResponse|null A 404 or 403, or null when the write may go ahead.
	 */
	public function refusedSchema(int $schemaId): ?JSONResponse {
		if ($schemaId === 0) {
			return null;
		}

		try {
			$schema = $this->services->store->schemaMapper->find($schemaId);
		} catch (\Throwable $e) {
			return new JSONResponse(data: ['error' => 'Schema not found'], statusCode: Http::STATUS_NOT_FOUND);
		}

		if ($this->manageGate()->mayManage(schema: $schema) === false) {
			return BulkRefusals::forbidden(error: 'User does not have permission to bulk-write objects on this schema');
		}

		return null;
	}//end refusedSchema()

	/**
	 * The refusal of a mixed-schema batch with a row the caller may not manage, or null.
	 *
	 * @param bool  $isMixedSchema Whether the batch names its schema per row.
	 * @param array $objects       The rows, already scoped to the register.
	 *
	 * @return JSONResponse|null A 400 or 403, or null when every row may be written.
	 */
	public function refusedRowSchemas(bool $isMixedSchema, array $objects): ?JSONResponse {
		if ($isMixedSchema === false) {
			return null;
		}

		$unmanageable = $this->manageGate()->firstUnmanageableRowSchema(objects: $objects);
		if ($unmanageable === null) {
			return null;
		}

		if ($unmanageable === SchemaManageGateInterface::NO_SCHEMA) {
			return BulkRefusals::rowWithoutSchema();
		}

		return BulkRefusals::forbidden(error: 'User does not have permission to bulk-write objects on schema ' . $unmanageable);
	}//end refusedRowSchemas()

	/**
	 * The rows of a mixed-schema batch with their schema references scoped to the register.
	 *
	 * @param array $objects  The rows as sent.
	 * @param array $resolved The resolved register and schema ids.
	 *
	 * @return array The rows, unchanged for a single-schema batch.
	 */
	public function scopedRows(array $objects, array $resolved): array {
		if ($resolved['schema'] !== 0) {
			return $objects;
		}

		$refs = new RowSchemaRefsInRegister(
			lookup: new SchemaRefInRegister(schemas: $this->services->store->schemaMapper, registers: $this->services->store->registerMapper)
		);

		return $refs->scope(objects: $objects, register: $resolved['register']);
	}//end scopedRows()

	/**
	 * A 404 when the schema does not exist, or null.
	 *
	 * @param mixed $schemaId The schema id.
	 *
	 * @return JSONResponse|null A 404, or null when it exists.
	 */
	public function schemaNotFound(mixed $schemaId): ?JSONResponse {
		try {
			$this->services->store->schemaMapper->find($schemaId);
		} catch (\Throwable $e) {
			return new JSONResponse(data: ['error' => 'Schema not found'], statusCode: Http::STATUS_NOT_FOUND);
		}

		return null;
	}//end schemaNotFound()

	/**
	 * A 404 when the register does not exist, or null.
	 *
	 * @param int $registerId The register id.
	 *
	 * @return JSONResponse|null A 404, or null when it exists.
	 */
	public function registerNotFound(int $registerId): ?JSONResponse {
		try {
			$this->services->store->registerMapper->find($registerId);
		} catch (\Throwable $e) {
			return new JSONResponse(data: ['error' => 'Register not found'], statusCode: Http::STATUS_NOT_FOUND);
		}

		return null;
	}//end registerNotFound()
}//end class
