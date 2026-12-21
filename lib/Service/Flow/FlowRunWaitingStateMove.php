<?php

/**
 * The by-place side of a run migration: waiting state, places and steps renamed under the node mapping.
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
 * @spec openspec/specs/flow-definition-versioning/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowStream;

/**
 * Rename what a run keeps by place when a migration maps its nodes onto new ids.
 *
 * Pure: it reads and returns values and writes only to the run it is handed.
 * Split from FlowRunMigrationService so the service keeps the order of writes
 * and this class keeps the arithmetic of places and join suffixes.
 *
 * @spec openspec/specs/flow-definition-versioning/spec.md
 */
final class FlowRunWaitingStateMove {

	/**
	 * Move what waits at a place along with its token: the items held there and the node's resume state.
	 *
	 * The marking says where the tokens are; `placeItems` holds the items each
	 * place carries and `context.resumeState` what a parked node needs to
	 * resume (the task it asked, when, with which budget). Both are keyed by
	 * place, so a renamed node left them under its old name and the resumed run
	 * found nothing at the new one: it stayed suspended after its task was done.
	 *
	 * @param FlowRun               $run     The run being moved.
	 * @param array<string, string> $mapping Old node id to new node id.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-definition-versioning/spec.md#requirement-a-run-can-be-migrated-to-another-version-explicitly-and-validated
	 */
	public function moveWaitingState(FlowRun $run, array $mapping): void {
		if ($mapping === []) {
			return;
		}

		$placeItems = $run->getPlaceItems();
		if (is_array($placeItems) === true) {
			$run->setPlaceItems($this->rekeyed(byPlace: $placeItems, mapping: $mapping));
		}

		$context = $run->getContext();
		if (is_array($context) === true && is_array($context['resumeState'] ?? null) === true) {
			$context['resumeState'] = $this->rekeyed(byPlace: $context['resumeState'], mapping: $mapping);
			$run->setContext($context);
		}
	}//end moveWaitingState()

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
	 * A place split into its node id and a join place's edge suffix ('' when it is no join place).
	 *
	 * @param string $place The place.
	 *
	 * @return array{0: string, 1: string} [nodeId, suffix]
	 */
	private function splitPlace(string $place): array {
		$joinAt = strpos($place, FlowGraph::PLACE_JOIN);
		if ($joinAt === false) {
			return [$place, ''];
		}

		return [substr($place, 0, $joinAt), substr($place, $joinAt)];
	}//end splitPlace()
}//end class
