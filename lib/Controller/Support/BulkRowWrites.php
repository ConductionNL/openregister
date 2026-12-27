<?php

/**
 * The row routes of the bulk API: save a batch of objects, delete objects by uuid.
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

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use OCA\OpenRegister\Controller\Trait\ResolvesRegisterAndSchemaTrait;
use OCA\OpenRegister\Exception\RegisterNotFoundException;
use OCA\OpenRegister\Exception\SchemaNotFoundException;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;

/**
 * Resolves the register and schema of a row route (slug or id) and runs it.
 *
 * A register or schema that does not resolve answers 404. Any other failure
 * is thrown for the controller to translate.
 */
final class BulkRowWrites {
	use ResolvesRegisterAndSchemaTrait;

	/**
	 * Bundle the services, the gate and the save writer.
	 *
	 * @param BulkControllerServices $services The services the bulk routes run on.
	 * @param BulkSchemaGate         $gate     Who may write to which schema.
	 * @param BulkSaveWriter         $writer   Writes the batch atomic, streamed or checked.
	 */
	public function __construct(
		private readonly BulkControllerServices $services,
		private readonly BulkSchemaGate $gate,
		private readonly BulkSaveWriter $writer,
	) {
	}//end __construct()

	/**
	 * Save a batch of objects into a register and schema.
	 *
	 * @param string $register The register slug or id.
	 * @param string $schema   The schema slug or id, 0 for a mixed-schema batch.
	 * @param array  $data     The request parameters.
	 *
	 * @return JSONResponse The bulk-save response, a refusal, a 404 or a 409 for a uuid conflict.
	 */
	public function save(string $register, string $schema, array $data): JSONResponse {
		try {
			$resolved = $this->resolve(register: $register, schema: $schema);
			if ($resolved instanceof JSONResponse) {
				return $resolved;
			}

			return $this->saveResolved(resolved: $resolved, data: $data);
		} catch (UniqueConstraintViolationException $e) {
			return BulkSaveResponses::uuidConflict(exception: $e);
		}
	}//end save()

	/**
	 * Delete objects of a register and schema by uuid.
	 *
	 * @param string $register The register slug or id.
	 * @param string $schema   The schema slug or id.
	 * @param array  $data     The request parameters.
	 *
	 * @return JSONResponse The bulk-delete response, a 400 without uuids, or a 404.
	 */
	public function delete(string $register, string $schema, array $data): JSONResponse {
		$resolved = $this->resolve(register: $register, schema: $schema);
		if ($resolved instanceof JSONResponse) {
			return $resolved;
		}

		$uuids = $data['uuids'] ?? [];
		if (empty($uuids) === true || is_array($uuids) === false) {
			return BulkRefusals::arrayRequired(field: 'uuids');
		}

		// Deduplicate before counting: naming one object twice is one deletion, so
		// counting the raw list would leave requested = deleted + skipped unsatisfiable.
		$uuids   = array_values(array_unique($uuids));
		$objects = $this->services->store->objectService;
		$objects->setRegister((string) $resolved['register']);
		$objects->setSchema((string) $resolved['schema']);
		$result = $objects->deleteObjects($uuids);

		return BulkRefusals::bulkDeleteResponse(uuids: $uuids, result: $result);
	}//end delete()

	/**
	 * Gate and write a batch whose register and schema resolved.
	 *
	 * @param array $resolved The resolved register and schema ids.
	 * @param array $data     The request parameters.
	 *
	 * @return JSONResponse The bulk-save response or a refusal.
	 */
	private function saveResolved(array $resolved, array $data): JSONResponse {
		$refused = $this->gate->refusedSchema(schemaId: (int) $resolved['schema']);
		if ($refused !== null) {
			return $refused;
		}

		$objects = $data['objects'] ?? [];
		if (empty($objects) === true || is_array($objects) === false) {
			return BulkRefusals::arrayRequired(field: 'objects');
		}

		$data['objects'] = $this->gate->scopedRows(objects: $objects, resolved: $resolved);
		$refused         = $this->gate->refusedRowSchemas(isMixedSchema: ($resolved['schema'] === 0), objects: $data['objects']);
		if ($refused !== null) {
			return $refused;
		}

		return $this->writer->write(data: $data, resolved: $resolved);
	}//end saveResolved()

	/**
	 * The numeric register and schema ids, or a 404 when one does not resolve.
	 *
	 * The object service is left anchored on the resolved numeric ids, because
	 * the bulk handlers downstream read its current register and schema.
	 *
	 * @param string $register The register slug or id.
	 * @param string $schema   The schema slug or id.
	 *
	 * @return array|JSONResponse The ids under `register` and `schema`, or a 404.
	 */
	public function resolve(string $register, string $schema): array|JSONResponse {
		$objects = $this->services->store->objectService;
		try {
			$resolved = $this->resolveRegisterSchemaRef(
				ref: new RegisterSchemaRef(register: $register, schema: $schema),
				objectService: $objects
			);
			$objects->setRegister(register: (string) $resolved['register'])
				->setSchema(schema: (string) $resolved['schema']);
		} catch (RegisterNotFoundException|SchemaNotFoundException $e) {
			return new JSONResponse(data: ['error' => $e->getMessage()], statusCode: Http::STATUS_NOT_FOUND);
		}

		return ['register' => $resolved['register'], 'schema' => $resolved['schema']];
	}//end resolve()
}//end class
