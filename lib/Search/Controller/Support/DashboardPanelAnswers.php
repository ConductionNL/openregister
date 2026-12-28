<?php

/**
 * Dashboard Panel Answers
 *
 * Picks the dashboard panels a caller asked for and runs their reads into
 * `{panel: {status, data}}`, for DashboardController::getPanels.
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
}//end class
