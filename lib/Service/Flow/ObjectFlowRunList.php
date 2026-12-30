<?php

/**
 * OpenRegister ObjectFlowRunList
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

/**
 * The flow runs that changed one object, built from its audit trail rows.
 *
 * Every row a run wrote names the run, the node and the step. A run that
 * retention has removed is still listed from those identifiers, marked as no
 * longer kept, so the row never links to a run that is gone.
 *
 * @spec openspec/changes/archive/2026-11-30-flow-object-attribution/tasks.md#7-frontend
 */
class ObjectFlowRunList {

	/**
	 * The listed runs, newest first.
	 *
	 * @param array<int, array<string, mixed>>                          $rows The audit trail rows of the object.
	 * @param array<string, array{flowName: string, status: string}> $kept The runs that still exist, by run uuid.
	 *
	 * @return array<int, array<string, mixed>> The runs.
	 *
	 * @spec openspec/changes/archive/2026-11-30-flow-object-attribution/tasks.md#7-frontend
	 */
	public function listRuns(array $rows, array $kept): array {
		$runs = [];
		foreach ($rows as $row) {
			$run = $this->textOf(value: ($row['flowRun'] ?? null));
			if ($run === '') {
				continue;
			}

			$runs[$run] = $this->withRow(entry: ($runs[$run] ?? $this->emptyEntry(run: $run, kept: $kept)), row: $row);
		}

		$list = array_values($runs);
		usort($list, static fn(array $first, array $second): int => strcmp($second['lastAt'], $first['lastAt']));

		return $list;
	}//end listRuns()

	/**
	 * A run with no rows counted yet.
	 *
	 * @param string                                                     $run  The run uuid.
	 * @param array<string, array{flowName: string, status: string}> $kept The runs that still exist.
	 *
	 * @return array<string, mixed> The empty entry.
	 */
	private function emptyEntry(string $run, array $kept): array {
		$known = $kept[$run] ?? null;

		return [
			'run'      => $run,
			'flowName' => ($known['flowName'] ?? ''),
			'status'   => ($known['status'] ?? ''),
			'kept'     => $known !== null,
			'nodes'    => [],
			'step'     => null,
			'lastAt'   => '',
			'changes'  => 0,
		];
	}//end emptyEntry()

	/**
	 * A value when it is text, trimmed, else the empty string.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string The text.
	 */
	private function textOf(mixed $value): string {
		if (is_string($value) === false) {
			return '';
		}

		return trim($value);
	}//end textOf()

	/**
	 * The run entry with one more audit row counted in.
	 *
	 * @param array<string, mixed> $entry The entry so far.
	 * @param array<string, mixed> $row   The audit trail row.
	 *
	 * @return array<string, mixed> The entry with the row's node, step and time.
	 */
	private function withRow(array $entry, array $row): array {
		$entry['changes']++;

		$node = $this->textOf(value: ($row['flowNode'] ?? null));
		if ($node !== '' && in_array($node, $entry['nodes'], true) === false) {
			$entry['nodes'][] = $node;
		}

		$step = ($row['flowStep'] ?? null);
		if (is_int($step) === true && ($entry['step'] === null || $step < $entry['step'])) {
			$entry['step'] = $step;
		}

		$created = $this->textOf(value: ($row['created'] ?? null));
		if ($created > $entry['lastAt']) {
			$entry['lastAt'] = $created;
		}

		return $entry;
	}//end withRow()
}//end class
