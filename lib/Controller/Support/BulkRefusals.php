<?php

/**
 * OpenRegister BulkRefusals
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

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;

/**
 * The answers of the bulk delete endpoints and the refusals every bulk
 * endpoint shares, none of which need state. Extracted from BulkController
 * so the controller keeps the request flow only (phpmd
 * ExcessiveClassLength).
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class BulkRefusals {

	/**
	 * The 400 refusal of a mixed-schema batch with a row that names no schema.
	 *
	 * @return JSONResponse The refusal.
	 */
	public static function rowWithoutSchema(): JSONResponse {
		return new JSONResponse(
			data: ['error' => 'Every object of a mixed-schema bulk write must name its schema in @self.schema.'],
			statusCode: Http::STATUS_BAD_REQUEST
		);
	}//end rowWithoutSchema()

	/**
	 * Build the bulk-delete answer, reporting any refused rows.
	 *
	 * @param array $uuids  The deduplicated uuids the caller asked to delete.
	 * @param array $result The service's delete outcome.
	 *
	 * @return JSONResponse The 200 answer.
	 */
	public static function bulkDeleteResponse(array $uuids, array $result): JSONResponse {
		$deletedUuids = $result['deleted_uuids'];
		$skippedUuids = $result['skipped_uuids'];

		// `success` REPORTS THE SHORTFALL, as the bulk save path already does
		// (see bulkSaveResponse()). A row this endpoint refused is a row the caller
		// still believes it deleted, and a constant `true` said exactly that:
		// the live symptom of the filter bug was a 200 reading `success: true,
		// requested_count: 1, deleted_count: 0` over an untouched object.
		return new JSONResponse(
			data: [
				'success' => empty($skippedUuids),
				'message' => self::bulkDeleteMessage(skippedUuids: $skippedUuids, requestedCount: count($uuids)),
				'deleted_count' => count($deletedUuids),
				'deleted_uuids' => $deletedUuids,
				'requested_count' => count($uuids),
			] + self::bulkDeleteSkippedAndCascade(result: $result)
		);
	}//end bulkDeleteResponse()

	/**
	 * The second half of the bulk-delete answer: the refused rows, the cascade and the total.
	 *
	 * @param array $result The service's delete outcome.
	 *
	 * @return array<string, mixed> The skipped rows with their reasons, the cascade count and the total affected.
	 */
	private static function bulkDeleteSkippedAndCascade(array $result): array {
		$skippedUuids = $result['skipped_uuids'];
		$cascadeCount = $result['cascade_count'];

		return [
			'skipped_count' => count($skippedUuids),
			'skipped_uuids' => $skippedUuids,
			'skipped_reasons' => ($result['skipped_reasons'] ?? []),
			'cascade_count' => $cascadeCount,
			'total_affected' => count($result['deleted_uuids']) + $cascadeCount,
		];
	}//end bulkDeleteSkippedAndCascade()

	/**
	 * The bulk-delete message: success, or how many of the requested rows were refused.
	 *
	 * @param array $skippedUuids   The refused uuids.
	 * @param int   $requestedCount The rows the caller asked to delete.
	 *
	 * @return string
	 */
	private static function bulkDeleteMessage(array $skippedUuids, int $requestedCount): string {
		if (empty($skippedUuids) === true) {
			return 'Bulk delete operation completed successfully';
		}

		return sprintf(
			'Bulk delete completed with %d of %d objects refused; see skipped_reasons.',
			count($skippedUuids),
			$requestedCount
		);
	}//end bulkDeleteMessage()

	/**
	 * The 400 answer for a request without the array it needs.
	 *
	 * @param string $field The missing array's name.
	 *
	 * @return JSONResponse
	 */
	public static function arrayRequired(string $field): JSONResponse {
		return new JSONResponse(
			data: ['error' => 'Invalid input. "' . $field . '" array is required.'],
			statusCode: Http::STATUS_BAD_REQUEST
		);
	}//end arrayRequired()

	/**
	 * A 403 answer.
	 *
	 * @param string $error Why the caller is refused.
	 *
	 * @return JSONResponse
	 */
	public static function forbidden(string $error): JSONResponse {
		return new JSONResponse(data: ['error' => $error], statusCode: Http::STATUS_FORBIDDEN);
	}//end forbidden()
}//end class
