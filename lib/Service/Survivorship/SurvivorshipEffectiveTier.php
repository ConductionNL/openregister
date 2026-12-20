<?php

/**
 * OpenRegister SurvivorshipEffectiveTier
 *
 * The tier one source's value of one attribute competes at in a golden-record
 * resolution: the trust row's tier (or the default tier), after freshness
 * decay. Split from SurvivorshipResolver, which picks the winners.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Survivorship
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

namespace OCA\OpenRegister\Service\Survivorship;

/**
 * Resolves the effective trust tier of one attribute claim. Pure: no I/O.
 *
 * @spec openspec/changes/mdm-survivorship-engine/tasks.md#2.1
 */
final class SurvivorshipEffectiveTier {

	/**
	 * The tier one source's value of one attribute competes at, after freshness decay.
	 *
	 * @param AttributeClaim  $claim The attribute and the source supplying it.
	 * @param SurvivorshipRun $run   The run's tiers and trust lookup.
	 *
	 * @return string The effective tier.
	 *
	 * @spec openspec/changes/mdm-survivorship-engine/tasks.md#2.1
	 */
	public function of(AttributeClaim $claim, SurvivorshipRun $run): string {
		$trust    = $run->trust;
		$source   = $claim->source;
		$tuple    = new TrustTuple(entityType: $trust->entityType, attribute: $claim->attribute, sourceSystem: $source->sourceSystem);
		$baseline = $this->baselineTier(tuple: $tuple, run: $run);

		return $trust->trustResolver->applyFreshnessDecay(
			position: new TierPosition(tier: $baseline['tier'], tierOrder: $run->policy->tierOrder),
			freshness: new SourceFreshness(decayDays: $baseline['decayDays'], anchor: $source->anchor, asOf: $trust->asOf)
		);
	}//end of()

	/**
	 * The tier one tuple competes at before freshness decay, and its decay window.
	 *
	 * A tuple with no trust row takes the default tier and does not decay.
	 *
	 * @param TrustTuple      $tuple The (entityType, attribute, sourceSystem) tuple.
	 * @param SurvivorshipRun $run   The run's tiers and trust lookup.
	 *
	 * @return array{tier: string, decayDays: int|null}
	 *
	 * @spec openspec/changes/mdm-survivorship-engine/tasks.md#2.1
	 */
	private function baselineTier(TrustTuple $tuple, SurvivorshipRun $run): array {
		$trust = $run->trust;
		$tier  = $trust->trustResolver->resolveTier(tuple: $tuple, trustRows: $trust->trustRows, asOf: $trust->asOf);

		if ($tier === null) {
			return ['tier' => $run->policy->defaultTier, 'decayDays' => null];
		}

		return ['tier' => $tier, 'decayDays' => $this->decayDaysFor(trustRows: $trust->trustRows, tuple: $tuple)];
	}//end baselineTier()

	/**
	 * Look up the `freshnessDecayDays` declared on the matching trust row(s)
	 * for a tuple. Mirrors the match used by `TrustTierResolver::resolveTier()`
	 * without duplicating its effectiveFrom-ranking logic — this reads the
	 * decay window off the same row set the tier itself was resolved from.
	 *
	 * @param array<int, mixed> $trustRows Candidate trust-configuration rows; entries are
	 *                                     untrusted external data and are re-validated as
	 *                                     arrays below.
	 * @param TrustTuple $tuple The (entityType, attribute, sourceSystem) tuple to match.
	 *
	 * @return int|null The decay window in days, or null when undeclared/unmatched.
	 */
	private function decayDaysFor(array $trustRows, TrustTuple $tuple): ?int {
		foreach ($trustRows as $row) {
			if ($this->rowMatchesTuple(row: $row, tuple: $tuple) === false) {
				continue;
			}

			$days = ($row['freshnessDecayDays'] ?? null);
			if (is_numeric($days) === true) {
				return (int)$days;
			}
		}

		return null;
	}//end decayDaysFor()

	/**
	 * Whether a trust row is an array matching the tuple on entity type,
	 * attribute and source system.
	 *
	 * @param mixed      $row   Candidate trust row (untrusted).
	 * @param TrustTuple $tuple The tuple to match.
	 *
	 * @return bool True when the row matches.
	 */
	private function rowMatchesTuple(mixed $row, TrustTuple $tuple): bool {
		if (is_array($row) === false) {
			return false;
		}

		return (string)($row['entityType'] ?? '') === $tuple->entityType
			&& (string)($row['attribute'] ?? '') === $tuple->attribute
			&& (string)($row['sourceSystem'] ?? '') === $tuple->sourceSystem;
	}//end rowMatchesTuple()
}//end class
