<?php

/**
 * OpenRegister bulk write gates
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
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Rbac\RbacCollaborators;
use OCA\OpenRegister\Service\Rbac\SchemaManageGateInterface;
use OCA\OpenRegister\Service\Schemas\RowSchemaRefsInRegister;
use OCA\OpenRegister\Service\Schemas\SchemaRefInRegister;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IGroupManager;
use OCP\IUserSession;
/**
 * Who may bulk-write or delete: the schema manage gate, the row schemas of a
 * mixed-schema batch and the administrator-only whole-table deletes.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class BulkGates {

	/**
	 * Constructor.
	 *
	 * @param SchemaMapperInterface        $schemaMapper     Finds the schema a write targets.
	 * @param RegisterMapperInterface      $registerMapper   Finds the register a row's schema belongs to.
	 * @param IUserSession                 $userSession      The caller.
	 * @param IGroupManager                $groupManager     The caller's groups.
	 * @param SchemaManageGateInterface|null $schemaManageGate The gate, or null to build the default one.
	 */
	public function __construct(
		private readonly SchemaMapperInterface $schemaMapper,
		private readonly RegisterMapperInterface $registerMapper,
		private readonly IUserSession $userSession,
		private readonly IGroupManager $groupManager,
		private readonly ?SchemaManageGateInterface $schemaManageGate,
	) {
	}//end __construct()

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
	 * The refusal of a single-schema bulk write the caller may not manage, or null.
	 *
	 * Mixed-schema (0) batches name their schema per row and are checked against
	 * {@see SchemaManageGateInterface::firstUnmanageableRowSchema()} once the rows are read.
	 *
	 * @param int $schemaId The resolved schema id, 0 for mixed-schema.
	 *
	 * @return JSONResponse|null 404 or 403, or null when the write may go ahead.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function refusedSchemaGate(int $schemaId): ?JSONResponse {
		if ($schemaId === 0) {
			return null;
		}

		try {
			$schema = $this->schemaMapper->find($schemaId);
		} catch (\Throwable $e) {
			return new JSONResponse(data: ['error' => 'Schema not found'], statusCode: Http::STATUS_NOT_FOUND);
		}

		if ($this->manageGate()->mayManage(schema: $schema) === false) {
			return BulkRefusals::forbidden(error: 'User does not have permission to bulk-write objects on this schema');
		}

		return null;
	}//end refusedSchemaGate()

	/**
	 * The refusal of a mixed-schema batch naming a schema the caller may not manage, or a row naming none, or null.
	 *
	 * @param bool         $isMixedSchema Whether the batch names its schema per row.
	 * @param array<mixed> $objects       The rows.
	 *
	 * @return JSONResponse|null 400 for a row without @self.schema, 403, or null when every row
	 *                           names a schema that passes or the batch is single-schema.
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
	 * The rows of a batch, a mixed-schema row's slug pinned to the register's own schema.
	 *
	 * Pinned once, so the rights check and the save read the same schema. A
	 * single-schema batch is returned as it is.
	 *
	 * @param array $objects  The rows.
	 * @param array $resolved The resolved register and schema ids.
	 *
	 * @return array The rows.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function scopedRows(array $objects, array $resolved): array {
		if ($resolved['schema'] !== 0) {
			return $objects;
		}

		return $this->rowSchemaRefs()->scope(objects: $objects, register: $resolved['register']);
	}//end scopedRows()

	/**
	 * The refusal of a delete that empties whole tables, or null for an administrator.
	 *
	 * These deletes filter on register and schema only, so they reach the rows of every
	 * organisation in the table. A `manage` rule answers for the schema's definition, not
	 * for those rows.
	 *
	 * @return JSONResponse|null The refusal, or null when the caller is an administrator.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function wholeTableDeleteRefusal(): ?JSONResponse {
		if ($this->manageGate()->callerIsAdministrator() === true) {
			return null;
		}

		return new JSONResponse(
			data: ['error' => 'Deleting every object of a schema or register is for administrators.'],
			statusCode: Http::STATUS_FORBIDDEN
		);
	}//end wholeTableDeleteRefusal()

	/**
	 * The pass that pins a mixed-schema row's slug to the register's own schema.
	 *
	 * @return RowSchemaRefsInRegister The pass.
	 *
	 * @spec openspec/specs/schema-slug-resolution/spec.md
	 */
	private function rowSchemaRefs(): RowSchemaRefsInRegister {
		return new RowSchemaRefsInRegister(
			lookup: new SchemaRefInRegister(schemas: $this->schemaMapper, registers: $this->registerMapper)
		);
	}//end rowSchemaRefs()

	/**
	 * The schema manage gate, built from this controller's collaborators when none was injected.
	 *
	 * @return SchemaManageGateInterface The gate.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) RbacCollaborators is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function manageGate(): SchemaManageGateInterface {
		return ($this->schemaManageGate ?? RbacCollaborators::schemaManageGate(
			userSession: $this->userSession,
			groupManager: $this->groupManager,
			schemaMapper: $this->schemaMapper
		));
	}//end manageGate()
}//end class
