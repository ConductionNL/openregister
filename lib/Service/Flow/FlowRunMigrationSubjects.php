<?php

/**
 * What a subject-wide flow run migration answers: refusals and the outcome.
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

use OCA\OpenRegister\Db\FlowRun;


/**
 * What a subject-wide flow run migration answers: refusals and the outcome.
 *
 * @spec openspec/specs/flow-definition-versioning/spec.md#requirement-a-run-can-be-migrated-to-another-version-explicitly-and-validated
 */
class FlowRunMigrationSubjects {

	/**
	 * The answer for a subject whose runs are not moved one by one, or null when they are.
	 *
	 * @param array<int, FlowRun>|null $live                The live runs, or null when unreadable.
	 * @param string                   $targetDefinitionRef The target version, as a number, or a flow uuid.
	 *
	 * @return array{migrated: bool, reason: string, runs: array<int, array<string, mixed>>}|null The answer.
	 *
	 * @spec openspec/specs/flow-definition-versioning/spec.md#requirement-a-run-can-be-migrated-to-another-version-explicitly-and-validated
	 */
	public function subjectRefusal(?array $live, string $targetDefinitionRef): ?array {
		if ($live === null) {
			// An unreadable run store is NOT "no runs". Saying so lets the
			// caller stop rather than proceed on an answer nobody checked.
			return ['migrated' => false, 'reason' => 'The flow runs of this object could not be read, so nothing was migrated.', 'runs' => []];
		}

		return $this->liveRunsRefusal(live: $live, targetDefinitionRef: $targetDefinitionRef);
	}//end subjectRefusal()

	/**
	 * Why the readable live runs of a subject are not migrated, or null when they are.
	 *
	 * @param array<int, FlowRun> $live                The subject's live runs.
	 * @param string              $targetDefinitionRef The requested target.
	 *
	 * @return array<string, mixed>|null The answer, or null to proceed.
	 *
	 * @spec openspec/specs/flow-definition-versioning/spec.md#requirement-a-run-can-be-migrated-to-another-version-explicitly-and-validated
	 */
	public function liveRunsRefusal(array $live, string $targetDefinitionRef): ?array {
		if ($live === []) {
			return ['migrated' => true, 'reason' => 'This object has no flow run in progress, so there was nothing to migrate.', 'runs' => []];
		}

		// A version NUMBER is the only reference this change can act on.
		// Anything else names another flow, and this does not move a run
		// between flows.
		if (ctype_digit($targetDefinitionRef) === false) {
			return ['migrated' => false, 'reason' => $this->otherFlowReason(count: count($live)), 'runs' => []];
		}

		return null;
	}//end liveRunsRefusal()

	/**
	 * Why runs on a subject are not moved onto another flow.
	 *
	 * @param int $count How many runs are in progress.
	 *
	 * @return string The reason.
	 *
	 * @spec openspec/specs/flow-definition-versioning/spec.md#requirement-a-run-can-be-migrated-to-another-version-explicitly-and-validated
	 */
	public function otherFlowReason(int $count): string {
		$livePlural = 's';
		if ($count === 1) {
			$livePlural = '';
		}

		return 'This object has ' . $count . ' flow run'
			. $livePlural . ' in progress on a different process. '
			. 'A run is moved between VERSIONS of one flow, never between flows, because two flows '
			. 'share no steps to map a token onto. Finish or stop the run first.';
	}//end otherFlowReason()

	/**
	 * The subject's answer once each of its runs has been asked to move.
	 *
	 * @param array<int, array<string, mixed>> $outcomes            One outcome per run.
	 * @param string                           $targetDefinitionRef The target version, as given.
	 *
	 * @return array{migrated: bool, reason: string, runs: array<int, array<string, mixed>>} The answer.
	 *
	 * @spec openspec/specs/flow-definition-versioning/spec.md#requirement-a-run-can-be-migrated-to-another-version-explicitly-and-validated
	 */
	public function subjectOutcome(array $outcomes, string $targetDefinitionRef): array {
		$allMoved = (in_array(false, array_column($outcomes, 'migrated'), true) === false);
		$outcomeReason = ($outcomes[0]['reason'] ?? 'A run of this object could not be moved.');
		if ($allMoved === true) {
			$outcomeReason = 'Every run of this object moved to version ' . $targetDefinitionRef . '.';
		}

		return ['migrated' => $allMoved, 'reason' => $outcomeReason, 'runs' => $outcomes];
	}//end subjectOutcome()
}//end class
