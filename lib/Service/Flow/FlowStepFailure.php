<?php

/**
 * What a failed step does next: retry after a delay, branch its items, or follow its terminal policy.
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
 * @spec openspec/changes/flow-error-branch-and-step-retry/specs/flow-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use DateTime;
use DateTimeImmutable;
use Throwable;

/**
 * The decision both walks take on a failed step, made in one place.
 *
 * A step that declares `retry` and has tries left is RETRYING: the run
 * suspends until the delay has passed (design D-1), the failed attempt is
 * counted on the resume state, and the walk resumes on the same transition
 * with the same items. Only the last try's failure reaches the `onError`
 * policy: under `branch` the step is BRANCHED and hands on the items
 * {@see FlowErrorBranch} builds; otherwise it is FAILED and the walk applies
 * its policy as it always did.
 *
 * The log entry is the step's failed entry; a retrying step adds its
 * `attempt` and `outcome`, a branched one its `outcome` and the count of
 * items it branched. A step without `retry` or `branch` keeps today's entry
 * byte for byte.
 *
 * @spec openspec/changes/flow-error-branch-and-step-retry/specs/flow-engine/spec.md
 */
final class FlowStepFailure {
	public const RETRYING = 'retrying';
	public const BRANCHED = 'branched';
	public const FAILED   = 'failed';

	/**
	 * Constructor.
	 *
	 * @param string               $outcome    RETRYING, BRANCHED or FAILED.
	 * @param array<string, mixed> $entry      The log entry of this failure.
	 * @param FlowSuspension|null  $suspension The wait before the next try, when retrying.
	 * @param list<mixed>          $items      The items the step hands on, when branched.
	 */
	private function __construct(
		public readonly string $outcome,
		public readonly array $entry,
		public readonly ?FlowSuspension $suspension=null,
		public readonly array $items=[],
	) {
	}//end __construct()

	/**
	 * Decide what one failed hop does.
	 *
	 * @param FlowHop                $hop   The failed hop.
	 * @param Throwable              $error The failure.
	 * @param FlowResumeState|null   $state The run's resume state; without one a retry cannot be remembered, so none is made.
	 * @param DateTimeImmutable|null $now   The moment of the failure (now when null).
	 *
	 * @return self The decision.
	 *
	 * @spec openspec/changes/flow-error-branch-and-step-retry/specs/flow-engine/spec.md
	 */
	public static function of(FlowHop $hop, Throwable $error, FlowResumeState|null $state, DateTimeImmutable|null $now=null): self {
		$now     = ($now ?? new DateTimeImmutable());
		$step    = $hop->name();
		$before  = self::failedBefore(state: $state, step: $step);
		$attempt = ($before + 1);
		$retry   = FlowStepRetry::for(step: $hop->step);
		$entry   = $hop->failedEntry(error: $error) + self::attemptField(retry: $retry, attempt: $attempt);

		if ($state !== null && $retry?->allowsAnother(made: $before) === true) {
			FlowStepAttempts::record(state: $state, step: $step, failed: $attempt);
			$resumeAt = DateTime::createFromImmutable($now->modify('+'.$retry->delayBefore(attempt: $attempt).' seconds'));

			return new self(
				outcome: self::RETRYING,
				entry: $entry + ['outcome' => self::RETRYING, 'retryAt' => $resumeAt->format(DATE_ATOM)],
				suspension: new FlowSuspension(
					resumeAt: $resumeAt,
					reason: sprintf('retrying after failed attempt %d of %d: %s', $attempt, ($retry->attempts + 1), $error->getMessage())
				)
			);
		}

		self::clearAttempts(state: $state, step: $step);
		if (FlowErrorPolicy::branches(step: $hop->step) === true) {
			$branch = (new FlowErrorBranch(step: $step, attempt: $attempt, at: $now))->itemsAfter(itemsIn: $hop->itemsIn, error: $error);

			return new self(
				outcome: self::BRANCHED,
				entry: $entry + ['outcome' => self::BRANCHED, 'itemsBranched' => $branch['failed']],
				items: $branch['items']
			);
		}

		return new self(outcome: self::FAILED, entry: $entry);
	}//end of()

	/**
	 * The failed attempts the resume state remembers for a step; none without a state.
	 *
	 * @param FlowResumeState|null $state The run's resume state.
	 * @param string               $step  The step name.
	 *
	 * @return int
	 */
	private static function failedBefore(?FlowResumeState $state, string $step): int {
		if ($state === null) {
			return 0;
		}

		return FlowStepAttempts::failed(state: $state, step: $step);
	}//end failedBefore()

	/**
	 * The `attempt` a step with a retry policy adds to its failed entry; nothing without one.
	 *
	 * @param FlowStepRetry|null $retry   The step's retry policy.
	 * @param int                $attempt The attempt that failed, numbered from 1.
	 *
	 * @return array<string, int>
	 */
	private static function attemptField(?FlowStepRetry $retry, int $attempt): array {
		if ($retry === null) {
			return [];
		}

		return ['attempt' => $attempt];
	}//end attemptField()

	/**
	 * Forget a step's failed attempts once no retry follows; nothing to forget without a state.
	 *
	 * @param FlowResumeState|null $state The run's resume state.
	 * @param string               $step  The step name.
	 *
	 * @return void
	 */
	private static function clearAttempts(?FlowResumeState $state, string $step): void {
		if ($state !== null) {
			FlowStepAttempts::clear(state: $state, step: $step);
		}
	}//end clearAttempts()
}//end class
