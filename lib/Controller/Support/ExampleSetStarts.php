<?php

/**
 * OpenRegister example set starts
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
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;

/**
 * Starts the runs of the posted example sets and answers with their status.
 *
 * @spec openspec/changes/example-set-admin-http/specs/example-sets/spec.md#requirement-an-administrator-can-run-an-example-set-over-http
 */
final class ExampleSetStarts {
	/**
	 * The step's status for a set that was not queued, by its start outcome; any other outcome is a 400.
	 *
	 * @var array<string, int>
	 */
	private const EXAMPLE_SET_STATUS = [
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
	 *
	 * @spec openspec/changes/example-set-admin-http/specs/example-sets/spec.md#requirement-an-administrator-can-run-an-example-set-over-http
	 */
	public function start(array $sets, callable $start): array {
		$started = ['messages' => [], 'runs' => [], 'code' => Http::STATUS_ACCEPTED];
		foreach ($sets as $set) {
			$outcome = $start($set);
			$started['messages'][] = $outcome['message'];
			$started['runs'][$set] = $outcome['run'];
			$started['code']       = $this->status(code: $started['code'], outcome: $outcome['outcome']);
		}

		return $started;

	}//end start()

	/**
	 * The wizard step's answer to the started example sets.
	 *
	 * @param array{messages: array<int, string>, runs: array<string, mixed>, code: int} $started The started runs.
	 *
	 * @return JSONResponse `{ success, message, preview, runs, run }`.
	 *
	 * @spec openspec/changes/example-set-admin-http/specs/example-sets/spec.md#requirement-an-administrator-can-run-an-example-set-over-http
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

	/**
	 * The step's status after one more set: the first set that was not queued decides it.
	 *
	 * @param integer $code    The status so far.
	 * @param string  $outcome The outcome of this set's start.
	 *
	 * @return integer The status.
	 *
	 * @spec openspec/changes/example-set-admin-http/specs/example-sets/spec.md#requirement-an-administrator-can-run-an-example-set-over-http
	 */
	private function status(int $code, string $outcome): int {
		if ($outcome === 'queued' || $code !== Http::STATUS_ACCEPTED) {
			return $code;
		}

		return (self::EXAMPLE_SET_STATUS[$outcome] ?? Http::STATUS_BAD_REQUEST);

	}//end status()
}//end class
