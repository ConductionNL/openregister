<?php

/**
 * SurvivorshipWinnerPicker
 *
 * This file is part of the OpenRegister app for Nextcloud.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Survivorship;

use DateTimeImmutable;

/**
 * Picks the winning candidate of one attribute and reads a record's freshness anchor.
 *
 * @spec openspec/changes/mdm-survivorship-engine/tasks.md#2.1
 */
class SurvivorshipWinnerPicker {
	/**
	 * The freshness anchor date of a record, null without an anchor field or a readable date.
	 *
	 * @param array<string, mixed> $record      The source record.
	 * @param string               $anchorField Field holding the freshness anchor date.
	 *
	 * @return DateTimeImmutable|null The anchor.
	 *
	 * @spec openspec/changes/mdm-survivorship-engine/tasks.md#2.1
	 */
	public function anchorOf(array $record, string $anchorField): ?DateTimeImmutable {
		$anchorValue = null;
		if ($anchorField !== '') {
			$anchorValue = ($record[$anchorField] ?? null);
		}

		return SurvivorshipDate::parse(value: $anchorValue);
	}//end anchorOf()

	/**
	 * Pick the winning candidate for one attribute: highest tier rank, then
	 * (on a tie) the most recently updated source, compared as a parsed date.
	 *
	 * @param array<int, array<string, mixed>> $options Candidate options for one attribute.
	 * @param SurvivorshipRun $run The run's tiers and trust engine (for tierRank).
	 *
	 * @return array<string, mixed>|null The winning candidate, or null when none are eligible.
	 *
	 * @spec openspec/changes/mdm-survivorship-engine/tasks.md#2.1
	 */
	public function pick(array $options, SurvivorshipRun $run): ?array {
		$winner   = null;
		$standing = new CandidateStanding(rank: -1, date: null);

		foreach ($options as $option) {
			$candidate = $this->standingOf(option: $option, run: $run);
			if ($candidate !== null && $this->displaces(candidate: $candidate, winner: $standing) === true) {
				$winner   = $option;
				$standing = $candidate;
			}
		}

		return $winner;
	}//end pick()

	/**
	 * The standing of one option, null when its tier is not eligible.
	 *
	 * @param array<string, mixed> $option The candidate option.
	 * @param SurvivorshipRun      $run    The run's tiers and trust engine.
	 *
	 * @return CandidateStanding|null The standing.
	 *
	 * @spec openspec/changes/mdm-survivorship-engine/tasks.md#2.1
	 */
	private function standingOf(array $option, SurvivorshipRun $run): ?CandidateStanding {
		$rank = $run->trust->trustResolver->tierRank(tier: (string)$option['trustTier'], tierOrder: $run->policy->tierOrder);
		if ($rank < 0) {
			return null;
		}

		return new CandidateStanding(rank: $rank, date: SurvivorshipDate::parse(value: ($option['lastUpdated'] ?? null)));
	}//end standingOf()

	/**
	 * Whether an eligible candidate displaces the current winner: a higher
	 * tier rank, or (on a tie) a strictly more recent date. With no winner
	 * yet the winner rank is -1, which every eligible rank (>= 0) beats.
	 *
	 * @param CandidateStanding $candidate The candidate's tier rank (>= 0) and parsed date.
	 * @param CandidateStanding $winner    The current winner's standing, rank -1 without a winner.
	 *
	 * @return bool True when the candidate becomes the winner.
	 *
	 * @spec openspec/changes/mdm-survivorship-engine/tasks.md#2.1
	 */
	private function displaces(CandidateStanding $candidate, CandidateStanding $winner): bool {
		return $candidate->rank > $winner->rank
			|| ($candidate->rank === $winner->rank && $this->isMoreRecent(candidate: $candidate->date, current: $winner->date) === true);
	}//end displaces()

	/**
	 * Compare two (possibly absent) parsed dates chronologically. An absent
	 * date never counts as more recent — this is the date-correct
	 * replacement for pipelinq's lexical `(string) $a > (string) $b` compare.
	 *
	 * @param DateTimeImmutable|null $candidate Candidate's parsed anchor date.
	 * @param DateTimeImmutable|null $current Current winner's parsed anchor date.
	 *
	 * @return bool True when `$candidate` is strictly more recent than `$current`.
	 *
	 * @spec openspec/changes/mdm-survivorship-engine/tasks.md#2.1
	 */
	private function isMoreRecent(?DateTimeImmutable $candidate, ?DateTimeImmutable $current): bool {
		if ($candidate === null) {
			return false;
		}

		if ($current === null) {
			return true;
		}

		return $candidate->getTimestamp() > $current->getTimestamp();
	}//end isMoreRecent()
}//end class
