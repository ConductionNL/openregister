<?php

/**
 * ExampleSetStepRuns: the setup wizard's example-set step, over the admin example-set service.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author	Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/example-set-admin-http/specs/example-sets/spec.md#requirement-openregisters-own-wizard-loads-example-sets
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Service\ExampleSet\ExampleSetAdminServiceInterface;
use OCP\AppFramework\Http;

/**
 * Lists the example sets for the step and queues one run per posted set.
 *
 * @spec openspec/changes/example-set-admin-http/specs/example-sets/spec.md#requirement-openregisters-own-wizard-loads-example-sets
 */
final class ExampleSetStepRuns {
	/**
	 * HTTP status per service outcome; anything else is a bad request.
	 */
	private const STATUS = [
		'queued'	  => Http::STATUS_ACCEPTED,
		'busy'		=> Http::STATUS_CONFLICT,
		'unknown-set' => Http::STATUS_NOT_FOUND,
	];

	/**
	 * Constructor.
	 *
	 * @param ExampleSetAdminServiceInterface $exampleSets Lists and starts the story example sets.
	 */
	public function __construct(
		private readonly ExampleSetAdminServiceInterface $exampleSets,
	) {
	}//end __construct()

	/**
	 * The example sets for the step, each with the `name` the step shows.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/changes/example-set-admin-http/specs/example-sets/spec.md#requirement-openregisters-own-wizard-loads-example-sets
	 */
	public function rows(): array
	{
		$rows = $this->exampleSets->sets();
		foreach ($rows as $index => $row) {
			$rows[$index]['name'] = ($row['name'] ?? ucfirst((string) $row['id']));
		}

		return $rows;
	}//end rows()

	/**
	 * Queue one run per set and build the step's answer.
	 *
	 * @param string			 $action One of the admin service's actions: `check`, `install` or `remove`.
	 * @param array<int, string> $sets   The set ids, without blanks or repeats.
	 * @param array<int, string> $adopt  Existing account ids an install or check may use.
	 *
	 * @return array{status: int, data: array<string, mixed>} 202 when every set is queued, else the first refusal.
	 *
	 * @spec openspec/changes/example-set-admin-http/specs/example-sets/spec.md#requirement-openregisters-own-wizard-loads-example-sets
	 */
	public function run(string $action, array $sets, array $adopt=[]): array
	{
		$collected = [
			'messages' => [],
			'runs'     => [],
		];
		$status    = Http::STATUS_ACCEPTED;
		foreach ($sets as $set) {
			$outcome                    = $this->exampleSets->start(action: $action, set: $set, adopt: $adopt);
			$collected['messages'][]    = $outcome['message'];
			$collected['runs'][$set]    = $outcome['run'];
			$status                     = $this->nextStatus(status: $status, outcome: $outcome['outcome']);
		}

		return $this->answer(status: $status, collected: $collected);
	}//end run()

	/**
	 * The status after one more set: the first refusal wins, a queued set keeps it.
	 *
	 * @param int    $status  The status so far.
	 * @param string $outcome The set's outcome.
	 *
	 * @return int The status to carry on with.
	 *
	 * @spec openspec/changes/example-set-admin-http/specs/example-sets/spec.md#requirement-openregisters-own-wizard-loads-example-sets
	 */
	private function nextStatus(int $status, string $outcome): int
	{
		if ($outcome === 'queued' || $status !== Http::STATUS_ACCEPTED) {
			return $status;
		}

		return (self::STATUS[$outcome] ?? Http::STATUS_BAD_REQUEST);
	}//end nextStatus()

	/**
	 * The step's answer for the collected messages and runs.
	 *
	 * @param int                  $status    The overall status.
	 * @param array<string, mixed> $collected The `messages` and the `runs` keyed by set id.
	 *
	 * @return array{status: int, data: array<string, mixed>} The answer.
	 *
	 * @spec openspec/changes/example-set-admin-http/specs/example-sets/spec.md#requirement-openregisters-own-wizard-loads-example-sets
	 */
	private function answer(int $status, array $collected): array
	{
		$runs = $collected['runs'];
		return [
			'status' => $status,
			'data'   => [
				'success' => ($status === Http::STATUS_ACCEPTED),
				'message' => implode(' ', $collected['messages']),
				'preview' => $collected['messages'],
				'runs'    => $runs,
				// Kept for callers that post one `set` and read its run.
				'run'     => ($runs[array_key_first($runs) ?? ''] ?? null),
			],
		];
	}//end answer()
}//end class
