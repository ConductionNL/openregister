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
 * The refusals of the bulk routes: schema manage rights, deletes that empty
 * whole tables, and a schema that does not exist.
 *
 * Bulk-writing objects is a high-impact write, so it is gated on the manage
 * right of the target schema (default secure: administrators only when no
 * manage rule exists). Mixed-schema batches name their schema per row, and
 * every schema the rows name passes the same gate.
 *
 * @spec openspec/specs/object-lifecycle/spec.md#requirement-the-mixed-schema-bulk-route-checks-every-schema-its-rows-name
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
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function callerIsAdministrator(): bool {
		return $this->manageGate()->callerIsAdministrator();
	}//end callerIsAdministrator()

	/**
	 * The refusal of a whole-table delete for anyone but an administrator, or null.
	 *
	 * @return JSONResponse|null A 403, or null for an administrator.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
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
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function refusedSchema(int $schemaId): ?JSONResponse {
		if ($schemaId === 0) {
			return null;
		}

		try {
			// Plumbing read: the schema is loaded to evaluate its own write authorization, not returned to the reader (register-schema-read-rbac).
			$schema = $this->services->store->schemaMapper->find(id: $schemaId, _rbac: false);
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
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-the-mixed-schema-bulk-route-checks-every-schema-its-rows-name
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
	 *
	 * @spec openspec/specs/schema-slug-resolution/spec.md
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

}//end class
