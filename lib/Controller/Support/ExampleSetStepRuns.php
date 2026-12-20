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
		$messages = [];
		$runs	 = [];
		$status   = Http::STATUS_ACCEPTED;
		foreach ($sets as $set) {
			$outcome	= $this->exampleSets->start(action: $action, set: $set, adopt: $adopt, refresh: false);
			$messages[] = $outcome['message'];
			$runs[$set] = $outcome['run'];
			if ($outcome['outcome'] !== 'queued' && $status === Http::STATUS_ACCEPTED) {
				$status = (self::STATUS[$outcome['outcome']] ?? Http::STATUS_BAD_REQUEST);
			}
		}

		return [
			'status' => $status,
			'data'   => [
				'success' => ($status === Http::STATUS_ACCEPTED),
				'message' => implode(' ', $messages),
				'preview' => $messages,
				'runs'	=> $runs,
				// Kept for callers that post one `set` and read its run.
				'run'	 => ($runs[($sets[0] ?? '')] ?? null),
			],
		];
	}//end run()
}//end class
