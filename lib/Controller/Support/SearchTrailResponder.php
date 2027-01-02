<?php

/**
 * OpenRegister search trail responder
 *
 * The JSON response of a search-trail endpoint: the data its builder returns, or the
 * error response when the builder throws. Split out of SearchTrailController.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http\JSONResponse;

/**
 * Turns a search-trail builder into its JSON response.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-search-trail-analytics-and-audit-api
 */
final class SearchTrailResponder {
	/**
	 * An error response.
	 *
	 * @param string $message The error message.
	 * @param int    $status  The HTTP status.
	 *
	 * @return JSONResponse The error response.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-search-trail-analytics-and-audit-api
	 */
	public function failure(string $message, int $status = 500): JSONResponse {
		return new JSONResponse(data: ['error' => $message], statusCode: $status);
	}//end failure()

	/**
	 * The response with the data a builder returns, or the error response when it throws.
	 *
	 * @param callable $build   Builds the response data.
	 * @param string   $failure The error message prefix, followed by the exception message.
	 *
	 * @return JSONResponse The response.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-search-trail-analytics-and-audit-api
	 */
	public function respond(callable $build, string $failure): JSONResponse {
		try {
			return new JSONResponse(data: $build());
		} catch (\Exception $e) {
			return $this->failure(message: $failure . $e->getMessage());
		}
	}//end respond()

	/**
	 * The response with the data a builder returns, 404 when it hits a missing search trail, or the error response.
	 *
	 * @param callable $build   Builds the response data.
	 * @param string   $failure The error message prefix, followed by the exception message.
	 *
	 * @return JSONResponse The response.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-search-trail-analytics-and-audit-api
	 */
	public function respondOrNotFound(callable $build, string $failure): JSONResponse {
		try {
			return new JSONResponse(data: $build());
		} catch (DoesNotExistException $e) {
			return $this->failure(message: 'Search trail not found', status: 404);
		} catch (\Exception $e) {
			return $this->failure(message: $failure . $e->getMessage());
		}
	}//end respondOrNotFound()

	/**
	 * The response with the data a builder returns, or an unsuccessful error response when it throws.
	 *
	 * @param callable $build   Builds the response data.
	 * @param string   $failure The error message prefix, followed by the exception message.
	 *
	 * @return JSONResponse The response, with `success: false` before the error when the builder throws.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-search-trail-analytics-and-audit-api
	 */
	public function respondUnsuccessful(callable $build, string $failure): JSONResponse {
		try {
			return new JSONResponse(data: $build());
		} catch (\Exception $e) {
			return new JSONResponse(data: ['success' => false, 'error' => $failure . $e->getMessage()], statusCode: 500);
		}
	}//end respondUnsuccessful()
}//end class
