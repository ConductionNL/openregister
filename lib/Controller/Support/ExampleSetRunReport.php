<?php

/**
 * OpenRegister example set run report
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

use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;

/**
 * Collects the runs started for the posted example sets and answers the wizard step.
 *
 * @spec openspec/changes/example-set-admin-http/specs/example-sets/spec.md#requirement-an-administrator-can-run-an-example-set-over-http
 */
final class ExampleSetRunReport {

	/**
	 * The step's status for a set that was not queued, by its start outcome; any other outcome is a 400.
	 *
	 * @var array<string, int>
	 */
	private const STATUS = [
		'busy'        => Http::STATUS_CONFLICT,
		'unknown-set' => Http::STATUS_NOT_FOUND,
	];

	/**
	 * Start one run per set, collecting each answer, and the status of the first set that was not queued.
	 *
	 * @param array<int, string>                    $sets  The set ids, at least one.
	 * @param callable(string): array<string, mixed> $start Starts the run of one set.
	 *
	 * @return array{messages: array<int, string>, runs: array<string, mixed>, code: int}
	 */
	public function collect(array $sets, callable $start): array {
		$started = ['messages' => [], 'runs' => [], 'code' => Http::STATUS_ACCEPTED];
		foreach ($sets as $set) {
			$outcome = $start($set);
			$started['messages'][] = $outcome['message'];
			$started['runs'][$set] = $outcome['run'];
			$started['code']       = $this->statusAfter(code: $started['code'], outcome: $outcome['outcome']);
		}

		return $started;

	}//end collect()

	/**
	 * The step's status after one more set: the first set that was not queued decides it.
	 *
	 * @param integer $code    The status so far.
	 * @param string  $outcome The outcome of this set's start.
	 *
	 * @return integer The status.
	 */
	private function statusAfter(int $code, string $outcome): int {
		if ($outcome === 'queued' || $code !== Http::STATUS_ACCEPTED) {
			return $code;
		}

		return (self::STATUS[$outcome] ?? Http::STATUS_BAD_REQUEST);

	}//end statusAfter()

	/**
	 * The wizard step's answer to the started example sets.
	 *
	 * @param array{messages: array<int, string>, runs: array<string, mixed>, code: int} $started The started runs.
	 *
	 * @return JSONResponse `{ success, message, preview, runs, run }`.
	 */
	public function response(array $started): JSONResponse {
		$runs = $started['runs'];

		return new JSONResponse(
			data: [
				'success' => ($started['code'] === Http::STATUS_ACCEPTED),
				'message' => implode(' ', $started['messages']),
				'preview' => $started['messages'],
				'runs'    => $runs,
				// Kept for callers that post one `set` and read its run.
				'run'     => ($runs[array_key_first($runs)] ?? null),
			],
			statusCode: $started['code'],
		);

	}//end response()

}//end class
