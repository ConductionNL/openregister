<?php

/**
 * OpenRegister DismissedPairFilter
 *
 * The pair fingerprint and the filter that drops pairs a person already ruled
 * out, as long as their judgement still describes the data.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Quality
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Quality;

/**
 * Fingerprints a pair and drops the pairs whose dismissal still matches it.
 *
 * Built by {@see DuplicateDetectionService} over the same rule resolver and
 * payload comparator it scores with, so a dismissal is recorded and checked
 * against exactly what the scorer compared. Two implementations of "what was
 * compared" is how a dismissal silently stops matching itself.
 *
 * @spec openspec/specs/duplicate-detection/spec.md#requirement-a-reviewed-pair-is-recorded-as-not-a-duplicate-and-stops-being-offered-req-dmd-003
 */
final class DismissedPairFilter {
	/**
	 * Wire collaborators.
	 *
	 * @param DedupRuleResolver  $ruleResolver The rule resolver the scorer uses.
	 * @param PayloadComparator  $comparator   The payload comparator the scorer uses.
	 * @param DismissedPairStore $dismissals   Pairs a person has already ruled out.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly DedupRuleResolver $ruleResolver,
		private readonly PayloadComparator $comparator,
		private readonly DismissedPairStore $dismissals,
	) {
	}//end __construct()

	/**
	 * The order-independent fingerprint of two payloads under the given rules.
	 *
	 * The rules are sanitised first, the same way the scorer sanitises them.
	 *
	 * @param array{0: array<string, mixed>, 1: array<string, mixed>} $payloads The two payloads.
	 * @param array<int, array<string, mixed>>                         $rules    The match rules that were compared.
	 *
	 * @return string A hex digest, or an empty string when no rule survives sanitising.
	 *
	 * @spec openspec/specs/duplicate-detection/spec.md#requirement-a-reviewed-pair-is-recorded-as-not-a-duplicate-and-stops-being-offered-req-dmd-003
	 */
	public function fingerprint(array $payloads, array $rules): string {
		$rules = $this->ruleResolver->sanitise(rules: $rules);
		if (count($rules) === 0) {
			return '';
		}

		$sides = [
			$this->comparator->fingerprintSide(data: $payloads[0], rules: $rules),
			$this->comparator->fingerprintSide(data: $payloads[1], rules: $rules),
		];
		sort($sides, SORT_STRING);

		return hash('sha256', implode('||', $sides));
	}//end fingerprint()

	/**
	 * Drop the pairs a person has already ruled out, and only while their
	 * judgement still describes the data.
	 *
	 * A dismissal is compared by FINGERPRINT, not by pair alone. Two objects
	 * somebody looked at last month and called different people are not the
	 * same question once one of them changes a compared value, and a
	 * dismissal that outlived its evidence would hide a real duplicate
	 * forever.
	 *
	 * @param array<int, array<string, mixed>> $pairs The scored pairs.
	 * @param DedupRun                         $run   The run, to read values and rules back from.
	 *
	 * @return array<int, array<string, mixed>> The pairs still worth offering.
	 *
	 * @spec openspec/specs/duplicate-detection/spec.md#requirement-a-reviewed-pair-is-recorded-as-not-a-duplicate-and-stops-being-offered-req-dmd-003
	 */
	public function withoutDismissed(array $pairs, DedupRun $run): array {
		$dismissals = $this->activeDismissals(pairs: $pairs, run: $run);
		if (count($dismissals) === 0) {
			return $pairs;
		}

		$offered = function (array $pair) use ($dismissals, $run): bool {
			$print = $this->dismissedFingerprint(pair: $pair, dismissals: $dismissals);
			return $print === null || $this->currentFingerprint(pair: $pair, run: $run) !== $print;
		};

		return array_values(array_filter($pairs, $offered));
	}//end withoutDismissed()

	/**
	 * The fingerprint a pair was dismissed with, or null when it was not dismissed.
	 *
	 * A pair whose values moved since the judgement is a new question, and is offered again.
	 *
	 * @param array<string, mixed>                $pair       The scored pair.
	 * @param array<string, array<string, mixed>> $dismissals Dismissal rows by pair key.
	 *
	 * @return string|null
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) `DismissedPairStore::key()` is a pure
	 *   function of two uuids with nothing to inject, and it has to be the SAME
	 *   function the store writes with: a second implementation of the canonical
	 *   order is a dismissal looked up under a key nothing ever stored it at.
	 */
	private function dismissedFingerprint(array $pair, array $dismissals): ?string {
		$dismissal = ($dismissals[DismissedPairStore::key(first: (string) $pair['objectA'], second: (string) $pair['objectB'])] ?? null);
		if ($dismissal === null) {
			return null;
		}

		return (string) ($dismissal['fingerprint'] ?? '');
	}//end dismissedFingerprint()

	/**
	 * The active dismissals of the run's register/schema; none are looked up when there are no pairs.
	 *
	 * @param array<int, array<string, mixed>> $pairs The scored pairs.
	 * @param DedupRun                         $run   The run.
	 *
	 * @return array<string, array<string, mixed>> Dismissal rows by pair key.
	 */
	private function activeDismissals(array $pairs, DedupRun $run): array {
		if (count($pairs) === 0) {
			return [];
		}

		[$registerSlug, $schemaSlug] = $this->ruleResolver->scopeSlugs(register: $run->register, schema: $run->schema);

		return $this->dismissals->activeFor(registerSlug: $registerSlug, schemaSlug: $schemaSlug);
	}//end activeDismissals()

	/**
	 * The fingerprint of a scored pair as its objects read now.
	 *
	 * @param array<string, mixed> $pair The scored pair.
	 * @param DedupRun             $run  The run, with the payloads and rules.
	 *
	 * @return string
	 */
	private function currentFingerprint(array $pair, DedupRun $run): string {
		return $this->fingerprint(
			payloads: [($run->getPayloads()[$pair['objectA']] ?? []), ($run->getPayloads()[$pair['objectB']] ?? [])],
			rules: $run->getRules()
		);
	}//end currentFingerprint()
}//end class
