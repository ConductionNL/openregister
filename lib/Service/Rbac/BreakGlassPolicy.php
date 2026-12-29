<?php

/**
 * How long a new emergency take lasts, and when taking it again is refused.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use OCA\OpenRegister\Exception\NotAuthorizedException;

/**
 * Pure: the clock is passed in, so a test can stand four hours later.
 *
 * A TAKE GRANTS EXACTLY THE DECLARED PERIOD. The caller never names a duration:
 * the schema's `maxDuration` is the period, so the grant cannot be asked to be
 * longer than the declaration allows.
 *
 * TAKING IT AGAIN DOES NOT RESTART THE CLOCK. While a take still holds, a new
 * take belongs to the same run, and a run may not reach beyond its first take
 * plus the administered limit. With no limit administered the limit IS the
 * declared period, so a second take while the first still holds is refused:
 * the grant cannot be extended at all unless an administrator allows it. A
 * limit shorter than the declared period cannot shorten a first take; the
 * declaration governs that, the limit governs only extension.
 *
 * Once a run has ended, a new take starts a new run. That is a fresh emergency,
 * announced and reasoned again, which is exactly what the trail should show.
 *
 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md#requirement-emergency-self-granted-access-is-declared-bounded-and-announced-req-gsr-004
 */
final class BreakGlassPolicy {

	/**
	 * Constructor.
	 *
	 * @param int|null $limitSeconds The administered limit on one run; null means the declared period.
	 *
	 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md#requirement-emergency-self-granted-access-is-declared-bounded-and-announced-req-gsr-004
	 */
	public function __construct(
		private readonly ?int $limitSeconds=null,
	) {
	}//end __construct()

	/**
	 * The take a principal may have now.
	 *
	 * @param BreakGlassDeclaration $declaration The schema's declaration.
	 * @param BreakGlassHistory     $history     Who takes it, their earlier takes on this record and the moment.
	 *
	 * @return BreakGlassTake The new take.
	 *
	 * @throws NotAuthorizedException When the run has reached its limit.
	 *
	 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md#requirement-emergency-self-granted-access-is-declared-bounded-and-announced-req-gsr-004
	 */
	public function take(BreakGlassDeclaration $declaration, BreakGlassHistory $history): BreakGlassTake {
		$current = $this->currentRun(history: $history);
		$fresh   = self::freshTake(declaration: $declaration, history: $history);
		if ($current === null) {
			return $fresh;
		}

		return $this->extended(fresh: $fresh, current: $current);
	}//end take()

	/**
	 * The take as if no run held: from now until now plus the declared duration, starting a run.
	 *
	 * @param BreakGlassDeclaration $declaration The schema's declaration.
	 * @param BreakGlassHistory     $history     Who takes it and the moment.
	 *
	 * @return BreakGlassTake The fresh take.
	 */
	private static function freshTake(BreakGlassDeclaration $declaration, BreakGlassHistory $history): BreakGlassTake {
		return new BreakGlassTake(
			grantee: $history->grantee,
			verbs: $declaration->verbs,
			moments: new BreakGlassMoments(takenAt: $history->now, until: $history->now + $declaration->durationSeconds, chainStart: $history->now)
		);
	}//end freshTake()

	/**
	 * A take that extends the grantee's current run, capped at the run's limit from its start.
	 *
	 * The limit is the administered one, or the declared duration (the fresh take's length) when that is longer.
	 *
	 * @param BreakGlassTake $fresh   The take as if no run held: now until now plus the declared duration.
	 * @param BreakGlassTake $current The run that still holds.
	 *
	 * @return BreakGlassTake The extended take, keeping the run's start.
	 *
	 * @throws NotAuthorizedException When the run has reached its limit.
	 */
	private function extended(BreakGlassTake $fresh, BreakGlassTake $current): BreakGlassTake {
		$until = $this->cappedUntil(fresh: $fresh, current: $current);
		if ($until <= $current->until) {
			throw new NotAuthorizedException(
				message: 'Emergency access is already held on this record and cannot be extended beyond the administered limit'
			);
		}

		return new BreakGlassTake(
			grantee: $fresh->grantee,
			verbs: $fresh->verbs,
			moments: new BreakGlassMoments(takenAt: $fresh->takenAt, until: $until, chainStart: $current->chainStart)
		);
	}//end extended()

	/**
	 * The end of a fresh take, capped at the current run's start plus the run limit.
	 *
	 * @param BreakGlassTake $fresh   The take as if no run held.
	 * @param BreakGlassTake $current The run that still holds.
	 *
	 * @return int The capped end, as a Unix timestamp.
	 */
	private function cappedUntil(BreakGlassTake $fresh, BreakGlassTake $current): int {
		$limit = max(($this->limitSeconds ?? 0), $fresh->until - $fresh->takenAt);

		return min($fresh->until, $current->chainStart + $limit);
	}//end cappedUntil()

	/**
	 * The take of this grantee that still holds now, the one ending last, or null.
	 *
	 * @param BreakGlassHistory $history The grantee, the earlier takes and the moment.
	 *
	 * @return BreakGlassTake|null The take holding now.
	 *
	 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md#requirement-emergency-self-granted-access-is-declared-bounded-and-announced-req-gsr-004
	 */
	public function currentRun(BreakGlassHistory $history): BreakGlassTake|null {
		$current = null;
		foreach ($history->priorTakes as $take) {
			if (self::holdsFor(take: $take, history: $history) === true && self::endsLater(take: $take, current: $current) === true) {
				$current = $take;
			}
		}

		return $current;
	}//end currentRun()

	/**
	 * Whether an earlier take is this grantee's and still holds at the history's moment.
	 *
	 * @param mixed             $take    One entry of the earlier takes.
	 * @param BreakGlassHistory $history The grantee, the earlier takes and the moment.
	 *
	 * @return bool True when the take is the grantee's and holds now.
	 *
	 * @psalm-assert-if-true BreakGlassTake $take
	 */
	private static function holdsFor(mixed $take, BreakGlassHistory $history): bool {
		return ($take instanceof BreakGlassTake) === true && $take->grantee === $history->grantee && $take->holdsAt(now: $history->now) === true;
	}//end holdsFor()

	/**
	 * Whether a take ends after the one found so far, or is the first found.
	 *
	 * @param BreakGlassTake      $take    The take being considered.
	 * @param BreakGlassTake|null $current The take ending last so far, or null.
	 *
	 * @return bool True when the take replaces the current one.
	 */
	private static function endsLater(BreakGlassTake $take, BreakGlassTake|null $current): bool {
		return $current === null || $take->until > $current->until;
	}//end endsLater()
}//end class
