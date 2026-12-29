<?php

/**
 * OpenRegister BulkSchemaRefusals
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
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Rbac\SchemaManageGateInterface;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;

/**
 * The refusals of a bulk write or delete the caller may not make on a schema.
 *
 * Each method answers the refusal, or null when the request may go ahead.
 * Who may manage a schema is the gate's call: default-SECURE, so a schema
 * without a `manage` rule is for administrators only.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class BulkSchemaRefusals {

	/**
	 * Constructor.
	 *
	 * @param SchemaMapperInterface     $schemaMapper Finds the schema a single-schema batch names.
	 * @param SchemaManageGateInterface $gate         Who may manage a schema.
	 */
	public function __construct(
		private readonly SchemaMapperInterface $schemaMapper,
		private readonly SchemaManageGateInterface $gate,
	) {
	}//end __construct()

	/**
	 * The refusal of a single-schema bulk write the caller may not manage, or null.
	 *
	 * Mixed-schema (0) batches name their schema per row and are checked by
	 * {@see self::forRowSchemas()} once the rows are read.
	 *
	 * @param int $schemaId The resolved schema id, 0 for mixed-schema.
	 *
	 * @return JSONResponse|null 404 or 403, or null when the write may go ahead.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function forSchema(int $schemaId): ?JSONResponse {
		if ($schemaId === 0) {
			return null;
		}

		try {
			$schema = $this->schemaMapper->find($schemaId);
		} catch (\Throwable $e) {
			return new JSONResponse(data: ['error' => 'Schema not found'], statusCode: Http::STATUS_NOT_FOUND);
		}

		if ($this->gate->mayManage(schema: $schema) === false) {
			return BulkRefusals::forbidden(error: 'User does not have permission to bulk-write objects on this schema');
		}

		return null;
	}//end forSchema()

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
	public function forRowSchemas(bool $isMixedSchema, array $objects): ?JSONResponse {
		if ($isMixedSchema === false) {
			return null;
		}

		$unmanageable = $this->gate->firstUnmanageableRowSchema(objects: $objects);
		if ($unmanageable === null) {
			return null;
		}

		if ($unmanageable === SchemaManageGateInterface::NO_SCHEMA) {
			return BulkRefusals::rowWithoutSchema();
		}

		return BulkRefusals::forbidden(error: 'User does not have permission to bulk-write objects on schema ' . $unmanageable);
	}//end forRowSchemas()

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
	public function forWholeTableDelete(): ?JSONResponse {
		if ($this->gate->callerIsAdministrator() === true) {
			return null;
		}

		return new JSONResponse(
			data: ['error' => 'Deleting every object of a schema or register is for administrators.'],
			statusCode: Http::STATUS_FORBIDDEN
		);
	}//end forWholeTableDelete()
}//end class
