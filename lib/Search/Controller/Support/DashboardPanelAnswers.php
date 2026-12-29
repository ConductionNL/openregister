<?php

/**
 * Dashboard Panel Answers
 *
 * Picks the dashboard panels a caller asked for and runs their reads into
 * `{panel: {status, data}}`, for DashboardController::getPanels, and maps a
 * failed size calculation to its answer (404 for a missing register or schema,
 * 500 otherwise), for DashboardController::calculate.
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
 * The panel selection and the panel answers of the dashboard's panels endpoint.
 *
 * @spec openspec/specs/built-in-dashboards/spec.md
 */
final class DashboardPanelAnswers {

	/**
	 * The panel reads a caller asked for.
	 *
	 * A page that shows only the charts (register and schema details) asks for
	 * those four and is not made to wait for the statistics it does not show.
	 * No list (or an empty one) asks for every panel; a key that names no panel
	 * is left out.
	 *
	 * @param array<string, \Closure(): JSONResponse> $reads  The panel reads by key.
	 * @param string|null                             $panels Comma-separated panel keys, or null.
	 *
	 * @return array<string, \Closure(): JSONResponse>
	 *
	 * @spec openspec/specs/built-in-dashboards/spec.md
	 */
	public function only(array $reads, ?string $panels): array {
		$wanted = array_filter(array_map('trim', explode(',', (string) $panels)), static fn (string $key): bool => $key !== '');
		if ($wanted === []) {
			return $reads;
		}

		return array_intersect_key($reads, array_flip($wanted));
	}//end only()

	/**
	 * The status and body of each panel read, by panel key.
	 *
	 * A read that throws although its endpoint catches (a bad date) answers 500
	 * with the message, like the endpoint's own failure answer.
	 *
	 * @param array<string, \Closure(): JSONResponse> $reads The panel reads by key.
	 *
	 * @return array<string, array{status: int, data: mixed}>
	 */
	public function of(array $reads): array {
		$answers = [];
		foreach ($reads as $key => $read) {
			try {
				$response = $read();
				$answers[$key] = ['status' => $response->getStatus(), 'data' => $response->getData()];
			} catch (\Exception $e) {
				$answers[$key] = ['status' => 500, 'data' => ['error' => $e->getMessage()]];
			}
		}

		return $answers;
	}//end of()


	/**
	 * The answer of a failed calculation: 404 for a missing register or schema, 500 otherwise.
	 *
	 * @param \Exception $error The failure.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/built-in-dashboards/spec.md
	 */
	public function calculationFailure(\Exception $error): JSONResponse {
		$missing = $this->missingEntity(error: $error);
		if ($missing !== null) {
			return new JSONResponse(data: ['error' => $missing], statusCode: 404);
		}

		return $this->serverError(error: $error);
	}//end calculationFailure()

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
