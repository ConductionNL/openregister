<?php

/**
 * Dashboard Calculation Failure
 *
 * The answer of a failed size calculation on the dashboard: 404 naming the
 * register or schema that does not exist, otherwise 500 with the message and a
 * timestamp.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Controller
 * @package   OCA\OpenRegister\Search\Controller\Support
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.OpenRegister.app
 *
 * @spec openspec/specs/built-in-dashboards/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Controller\Support;

use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http\JSONResponse;

/**
 * Maps a failed dashboard size calculation to its HTTP answer.
 *
 * @spec openspec/specs/built-in-dashboards/spec.md
 */
final class DashboardCalculationFailure {

	/**
	 * The answer of a failed calculation: 404 for a missing register or schema, 500 otherwise.
	 *
	 * @param \Exception $error The failure.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/built-in-dashboards/spec.md
	 */
	public function answer(\Exception $error): JSONResponse {
		$missing = $this->missingEntity(error: $error);
		if ($missing !== null) {
			return new JSONResponse(data: ['error' => $missing], statusCode: 404);
		}

		return $this->serverError(error: $error);
	}//end answer()

	/**
	 * Which named register or schema a failed calculation could not find, if that was the cause.
	 *
	 * An unknown id is the caller's mistake, not a server failure: it answers 404 like every other
	 * read of a register or schema that does not exist.
	 *
	 * @param \Exception $error The failure.
	 *
	 * @return string|null 'Register not found' or 'Schema not found', or null for any other failure.
	 */
	private function missingEntity(\Exception $error): string|null {
		$wrapper = null;
		for ($cause = $error; $cause !== null; $cause = $cause->getPrevious()) {
			if ($cause instanceof DoesNotExistException) {
				if ($wrapper !== null && str_starts_with($wrapper->getMessage(), 'Register not found') === true) {
					return 'Register not found';
				}

				return 'Schema not found';
			}

			$wrapper = $cause;
		}

		return null;
	}//end missingEntity()

	/**
	 * The 500 answer of a failed size calculation, with a timestamp for debugging.
	 *
	 * @param \Exception $error The failure.
	 *
	 * @return JSONResponse
	 *
	 * @psalm-return JSONResponse<500, array{status: 'error', message: string, timestamp: string}, array{}>
	 */
	private function serverError(\Exception $error): JSONResponse {
		return new JSONResponse(
			data: [
				'status' => 'error',
				'message' => $error->getMessage(),
				'timestamp' => date('c'),
			],
			statusCode: 500
		);
	}//end serverError()
}//end class
