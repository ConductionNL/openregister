<?php

/**
 * OpenRegister BulkTableRefusals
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

use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;

/**
 * The answers of the whole-table delete endpoints and the refusal of an id that
 * is not numeric. Split out of BulkRefusals so fewer modules depend on one
 * class; none of them need state.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class BulkTableRefusals {

	/**
	 * The 200 answer of a schema-wide delete.
	 *
	 * @param array $result     The service's delete outcome.
	 * @param bool  $hardDelete Whether the objects were hard-deleted.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public static function schemaDeleteResponse(array $result, bool $hardDelete): JSONResponse {
		return new JSONResponse(
			data: [
				'success' => true,
				'message' => 'Schema objects deletion completed successfully',
				'deleted_count' => $result['deleted_count'],
				'deleted_uuids' => $result['deleted_uuids'],
				'schema_id' => $result['schema_id'],
				'hard_delete' => $hardDelete,
			]
		);
	}//end schemaDeleteResponse()

	/**
	 * The 400 for an id that is not numeric.
	 *
	 * @param string $what What the id names: `schema` or `register`.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public static function invalidId(string $what): JSONResponse {
		return new JSONResponse(
			data: ['error' => 'Invalid ' . $what . ' ID. Must be numeric.'],
			statusCode: Http::STATUS_BAD_REQUEST
		);
	}//end invalidId()

	/**
	 * The 200 answer of a delete of every object of one register and schema.
	 *
	 * @param array $result     The service's delete outcome, with the resolved `register_id`.
	 * @param bool  $hardDelete Whether the objects were hard-deleted.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public static function schemaObjectsDeleteResponse(array $result, bool $hardDelete): JSONResponse {
		return new JSONResponse(
			data: [
				'success' => true,
				'message' => 'Objects deletion completed successfully',
				'deleted_count' => $result['deleted_count'],
				'deleted_uuids' => $result['deleted_uuids'],
				'register_id' => $result['register_id'],
				'schema_id' => $result['schema_id'],
				'hard_delete' => $hardDelete,
			]
		);
	}//end schemaObjectsDeleteResponse()

	/**
	 * The 200 answer of a register-wide delete.
	 *
	 * @param array $result     The service's delete outcome.
	 * @param bool  $hardDelete Whether the objects were hard-deleted.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public static function registerDeleteResponse(array $result, bool $hardDelete): JSONResponse {
		return new JSONResponse(
			data: [
				'success' => true,
				'message' => 'Register objects deletion completed successfully',
				'deleted_count' => $result['deleted_count'],
				'deleted_uuids' => $result['deleted_uuids'],
				'register_id' => $result['register_id'],
				'hard_delete' => $hardDelete,
			]
		);
	}//end registerDeleteResponse()
}//end class
