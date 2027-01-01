<?php

/**
 * Writes an archival nomination onto a record's retention block.
 *
 * The nomination block, the derived retention facts and the nomination history, and a
 * record's own category assignment. Split out of ArchivalNominationService, which decides
 * what is written.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Archival
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/retention-management/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Archival;

use DateTimeImmutable;

/**
 * Writes nomination blocks, derived facts and category assignments onto a record.
 *
 * @spec openspec/specs/retention-management/spec.md
 */
class NominationRecordWriter {
	/**
	 * Which derived value is written to which retention key, in write order.
	 *
	 * @var array<string, string>
	 */
	private const DERIVED_RETENTION_KEYS = [
		'period' => 'bewaartermijn',
		'disposalDate' => 'archiefactiedatum',
		'classification' => 'classification',
		'source' => 'selectielijstBron',
		'selectionListRow' => 'selectielijstRow',
	];

	/**
	 * The start of a nomination block: what, when, why and by whom.
	 *
	 * @param string          $status The derived status.
	 * @param NominationCause $cause  What caused this, and for a recomputation who asked and why.
	 *
	 * @return array<string, mixed> The block so far.
	 *
	 * @spec openspec/specs/retention-management/spec.md
	 */
	public function openBlock(string $status, NominationCause $cause): array {
		$block = [
			'status' => $status,
			'at' => (new DateTimeImmutable())->format('c'),
			'trigger' => $cause->trigger,
		];

		foreach (['actor' => $cause->actor, 'reason' => $cause->reason] as $key => $value) {
			if ($value !== null) {
				$block[$key] = $value;
			}
		}

		return $block;
	}//end openBlock()

	/**
	 * Name the rule that decided, and the selectielijst row when one did.
	 *
	 * @param array<string, mixed> $block   The nomination block so far.
	 * @param array<string, mixed> $derived The derivation.
	 *
	 * @return array<string, mixed> The block.
	 *
	 * @spec openspec/specs/retention-management/spec.md
	 */
	public function withRule(array $block, array $derived): array {
		$block['rule'] = $derived['rule'];
		if ($derived['selectionListRow'] !== null) {
			$block['selectionListRow'] = $derived['selectionListRow'];
		}

		return $block;
	}//end withRule()

	/**
	 * Write the derivation and the nomination block onto the record.
	 *
	 * The history is appended to rather than replaced: a recomputation that
	 * overwrote the nomination it replaced would take away the one thing that
	 * explains why a disposal date moved.
	 *
	 * @param NominationRun        $run   The record, and the derivation to write (empty when nothing was derived).
	 * @param array<string, mixed> $block The nomination block.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/retention-management/spec.md
	 */
	public function write(NominationRun $run, array $block): void {
		$retention = ($run->object->getRetention() ?? []);
		if (is_array($retention) === false) {
			$retention = [];
		}

		if ($run->derived !== []) {
			$retention = $this->withDerivation(retention: $retention, derived: $run->derived);
		}

		$retention['nomination'] = $block;
		$run->object->setRetention($this->withHistory(retention: $retention, block: $block));
	}//end write()

	/**
	 * Append the nomination to the history rather than replacing what it replaced.
	 *
	 * @param array<string, mixed> $retention The retention block.
	 * @param array<string, mixed> $block     The nomination block.
	 *
	 * @return array<string, mixed> The retention block.
	 */
	private function withHistory(array $retention, array $block): array {
		$history = ($retention['nominationHistory'] ?? []);
		if (is_array($history) === false) {
			$history = [];
		}

		$history[] = $block;
		$retention['nominationHistory'] = $history;

		return $retention;
	}//end withHistory()

	/**
	 * Write the derived appraisal, state and whichever derived facts are known.
	 *
	 * @param array<string, mixed> $retention The stored retention block.
	 * @param array<string, mixed> $derived   The derivation.
	 *
	 * @return array<string, mixed> The retention block.
	 */
	private function withDerivation(array $retention, array $derived): array {
		$retention['archiefnominatie'] = $derived['appraisal'];
		$retention['archiefstatus'] = RecordState::SEMI_STATIC;

		foreach (self::DERIVED_RETENTION_KEYS as $from => $to) {
			if ($derived[$from] !== null) {
				$retention[$to] = $derived[$from];
			}
		}

		return $retention;
	}//end withDerivation()

	/**
	 * Give one record its own selectielijst category, or take it away.
	 *
	 * The category is kept in the retention block under
	 * ClassificationOverride::ASSIGNMENT_KEY, with who assigned it, when and why.
	 * A null category removes the assignment. The record is mutated, not persisted.
	 *
	 * @param NominationRecompute $request        The record, who asked and why.
	 * @param string|null         $classification The category to assign, or null to remove the assignment.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/retention-management/spec.md
	 */
	public function assignClassification(NominationRecompute $request, ?string $classification): void {
		$retention = ($request->object->getRetention() ?? []);
		if (is_array($retention) === false) {
			$retention = [];
		}

		unset($retention[ClassificationOverride::ASSIGNMENT_KEY]);
		if ($classification !== null) {
			$retention[ClassificationOverride::ASSIGNMENT_KEY] = self::assignment(request: $request, classification: $classification);
		}

		$request->object->setRetention($retention);
	}//end assignClassification()

	/**
	 * The stored record of a classification assigned by hand: what, by whom, why and when.
	 *
	 * @param NominationRecompute $request        The recompute request, carrying the actor and the reason.
	 * @param string              $classification The assigned classification.
	 *
	 * @return array{classification: string, actor: string|null, reason: string|null, at: string} The assignment.
	 */
	private static function assignment(NominationRecompute $request, string $classification): array {
		return [
			'classification' => $classification,
			'actor' => $request->actor,
			'reason' => $request->reason,
			'at' => (new DateTimeImmutable())->format('c'),
		];
	}//end assignment()
}//end class
