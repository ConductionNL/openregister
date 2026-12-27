<?php

/**
 * Pure helpers that map a run's places, steps, streams and timers onto the target definition.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-definition-versioning/spec.md#requirement-a-run-can-be-migrated-to-another-version-explicitly-and-validated
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use DateTime;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowStream;
use OCA\OpenRegister\Db\FlowTimer;


/**
 * Pure helpers that map a run's places, steps, streams and timers onto the target definition.
 *
 * @spec openspec/specs/flow-definition-versioning/spec.md#requirement-a-run-can-be-migrated-to-another-version-explicitly-and-validated
 */
class FlowRunMigrationMapping {

	/**
	 * A by-place map with each mapped node's key renamed, a join place's edge suffix kept.
	 *
	 * @param array<string, mixed>  $byPlace Values keyed by place.
	 * @param array<string, string> $mapping Old node id to new node id.
	 *
	 * @return array<string, mixed> The same values under their new places.
	 *
	 * @spec openspec/specs/flow-definition-versioning/spec.md#requirement-a-run-can-be-migrated-to-another-version-explicitly-and-validated
	 */
	public function rekeyed(array $byPlace, array $mapping): array {
		$moved = [];
		foreach ($byPlace as $place => $value) {
			[$nodeId, $suffix] = $this->splitPlace(place: (string)$place);
			$target = (string)($mapping[$nodeId] ?? $nodeId);
			$moved[explode(FlowGraph::PLACE_JOIN, $target, 2)[0] . $suffix] = $value;
		}

		return $moved;
	}//end rekeyed()

	/**
	 * A place split into its node id and a join place's edge suffix ('' when it is no join place).
	 *
	 * @param string $place The place.
	 *
	 * @return array{0: string, 1: string} [nodeId, suffix]
	 *
	 * @spec openspec/specs/flow-definition-versioning/spec.md#requirement-a-run-can-be-migrated-to-another-version-explicitly-and-validated
	 */
	public function splitPlace(string $place): array {
		$joinAt = strpos($place, FlowGraph::PLACE_JOIN);
		if ($joinAt === false) {
			return [$place, ''];
		}

		return [substr($place, 0, $joinAt), substr($place, $joinAt)];
	}//end splitPlace()

	/**
	 * The step a mapping moves a node to, without a join place's edge suffix; '' when it does not move it.
	 *
	 * @param string                $nodeId  The task's step.
	 * @param array<string, string> $mapping Old node id to new node id.
	 *
	 * @return string The new step, or '' when the mapping leaves the node where it is.
	 *
	 * @spec openspec/specs/flow-definition-versioning/spec.md#requirement-a-run-can-be-migrated-to-another-version-explicitly-and-validated
	 */
	public function mappedStep(string $nodeId, array $mapping): string {
		if ($nodeId === '' || array_key_exists($nodeId, $mapping) === false) {
			return '';
		}

		$target = explode(FlowGraph::PLACE_JOIN, (string)$mapping[$nodeId], 2)[0];
		if ($target === $nodeId) {
			return '';
		}

		return $target;
	}//end mappedStep()

	/**
	 * Whether a timer's node is one the mapping moves.
	 *
	 * @param FlowTimer             $timer   The open timer.
	 * @param array<string, string> $mapping Old node id to new node id.
	 *
	 * @return boolean True when the timer's node is mapped.
	 *
	 * @spec openspec/specs/flow-definition-versioning/spec.md#requirement-a-run-can-be-migrated-to-another-version-explicitly-and-validated
	 */
	public function nodeMoved(FlowTimer $timer, array $mapping): bool {
		$nodeId = trim((string)$timer->getNodeId());

		return $nodeId !== '' && array_key_exists($nodeId, $mapping) === true;
	}//end nodeMoved()

	/**
	 * The place a live stream moves to; null for a terminal or unplaced stream, or one the mapping leaves where it is.
	 *
	 * @param FlowStream            $stream  One of the run's streams.
	 * @param array<string, string> $mapping Old node id to new node id.
	 *
	 * @return string|null The new place, or null when the stream stays.
	 *
	 * @spec openspec/specs/flow-definition-versioning/spec.md#requirement-a-run-can-be-migrated-to-another-version-explicitly-and-validated
	 */
	public function streamTarget(FlowStream $stream, array $mapping): ?string {
		$place = (string)$stream->getPlace();
		if ($stream->isTerminal() === true || $place === '') {
			return null;
		}

		$target = (string)array_key_first($this->rekeyed(byPlace: [$place => true], mapping: $mapping));
		if ($target === $place) {
			return null;
		}

		return $target;
	}//end streamTarget()

	/**
	 * Whether a listed row is a run on this version in a status a migration may move.
	 *
	 * @param mixed $run     A row of the listing.
	 * @param int   $version The version the runs must be on.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/flow-definition-versioning/spec.md#requirement-a-run-can-be-migrated-to-another-version-explicitly-and-validated
	 */
	public function migratableOn(mixed $run, int $version): bool {
		return $run instanceof FlowRun
			&& (int)$run->getFlowVersion() === $version
			&& in_array((string)$run->getStatus(), FlowRunMigrationValidator::MIGRATABLE_STATUSES, true) === true;
	}//end migratableOn()

	/**
	 * The `migrated` log entry: both versions, the mapping, the reason, the actor and the moment.
	 *
	 * @param FlowRun          $run       The run, still on the version it leaves.
	 * @param FlowRunMigration $migration The version it joins, mapping, reason and actor.
	 *
	 * @return array<string, mixed> The entry.
	 *
	 * @spec openspec/specs/flow-definition-versioning/spec.md#requirement-a-run-can-be-migrated-to-another-version-explicitly-and-validated
	 */
	public function logEntry(FlowRun $run, FlowRunMigration $migration): array {
		return [
			'type' => FlowRunMigrationService::LOG_ENTRY,
			'fromVersion' => $run->getFlowVersion(),
			'toVersion' => $migration->targetVersion,
			'mapping' => $migration->mapping(),
			'reason' => $migration->reason,
			'actor' => $migration->actor,
			'at' => (new DateTime())->format('Y-m-d\TH:i:sP'),
		];
	}//end logEntry()
}//end class
