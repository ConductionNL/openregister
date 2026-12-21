<?php

/**
 * The JSON answers TasksController gives for a failed task call.
 *
 * A listing without a VTODO calendar answers an empty page with
 * `calendarMissing`; other listing failures answer 500; write failures
 * answer 400, or 404 when the failure carries code 404. Split out of
 * TasksController.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Controller
 * @package   OCA\OpenRegister\Controller\Support
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 *
 * @spec openspec/specs/object-interactions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use Exception;
use OCA\OpenRegister\Exception\NoVtodoCalendarException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;

/**
 * Failure answers for the object task endpoints.
 *
 * @spec openspec/specs/object-interactions/spec.md
 */
final class TaskFailureResponses {

	/**
	 * The listing's failure mapping: no VTODO calendar is an empty list that says so (#977), else 500.
	 *
	 * @param Exception $e The failure.
	 *
	 * @return JSONResponse The response.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function listFailure(Exception $e): JSONResponse {
		if ($e instanceof NoVtodoCalendarException) {
			// No VTODO calendar = no tasks; the flag lets the Tasks tab offer to create a list.
			return new JSONResponse(data: ['results' => [], 'total' => 0, 'calendarMissing' => true]);
		}

		return $this->failure(e: $e, status: Http::STATUS_INTERNAL_SERVER_ERROR);
	}//end listFailure()

	/**
	 * The write verbs' failure mapping: 404 when the failure says so, else 400.
	 *
	 * @param Exception $e The failure.
	 *
	 * @return JSONResponse The response.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function writeFailure(Exception $e): JSONResponse {
		$status = Http::STATUS_BAD_REQUEST;
		if ($e->getCode() === 404) {
			$status = Http::STATUS_NOT_FOUND;
		}

		return $this->failure(e: $e, status: $status);
	}//end writeFailure()

	/**
	 * A failure answered with its message.
	 *
	 * @param Exception $e      The failure.
	 * @param int       $status The status.
	 *
	 * @return JSONResponse The response.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function failure(Exception $e, int $status): JSONResponse {
		return new JSONResponse(data: ['error' => $e->getMessage()], statusCode: $status);
	}//end failure()

	/**
	 * The 404 an absent object gets.
	 *
	 * @return JSONResponse The refusal.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function objectNotFound(): JSONResponse {
		return new JSONResponse(data: ['error' => 'Object not found'], statusCode: Http::STATUS_NOT_FOUND);
	}//end objectNotFound()
}//end class
