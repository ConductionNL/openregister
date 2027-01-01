<?php

/**
 * Parks a run that is waiting for a person to allow its delegation, and
 * releases it when they answer.
 *
 * WHY PARK RATHER THAN REFUSE
 *
 * {@see FlowDelegationCheck} refuses a run whose delegation has been withdrawn,
 * and that is right: somebody decided, and the answer was no. A run whose
 * delegation is merely UNANSWERED is a different situation with the same
 * surface. Refusing it throws away work that is about to become legal the moment
 * a person reads their notifications — and, worse, does so silently enough that
 * the requester learns nothing except that their flow did not run.
 *
 * WHY ITS OWN RUN STATE
 *
 * `awaiting_consent` is deliberately not `suspended`. The two are waiting on
 * different KINDS of thing, and every sweep in the system treats them
 * differently:
 *
 *  - `suspended` with a `resume_at` is waiting on a clock, and resumes on it.
 *  - `suspended` without one is waiting on machinery — a webhook, a child run —
 *    and the abandoned-signal reaper eventually FAILS it, on the reasoning that
 *    a signal which has not arrived in hours is not going to.
 *
 * That reasoning is wrong for a person. Somebody who has not read their
 * notifications in two hours has not declined; they are at lunch. Parking such a
 * run in `suspended` would hand it to the reaper and fail it while its prompt sat
 * unread — reporting "nobody answered" about a question nobody had yet seen.
 *
 * WHAT RELEASES IT
 *
 * The GRANT RECORD, re-resolved. Not a timer and not a signal: the answer is a
 * state change on a row, so this sweep asks the resolver again and acts on what
 * it says. That also makes one answer release every run it unblocks, which is
 * the other half of the dedup — one request, one decision, N runs freed.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/delegation-grants/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use DateTime;
use DateTimeImmutable;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowRunMapperInterface;
use OCA\OpenRegister\Service\Delegation\DelegationRequest;
use OCA\OpenRegister\Kernel\Contracts\Core\DelegationVerdictInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\DelegationVerdictsInterface;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Holds runs whose delegation is unanswered, and frees or fails them.
 *
 * @spec openspec/specs/delegation-grants/spec.md
 */
class FlowConsentParking implements FlowConsentSweepInterface {

	/**
	 * The context key recording WHO the run is waiting on.
	 *
	 * Written onto the run so "why is this stuck" is answerable from the run
	 * itself. A parked run whose only record of the reason lived in a log would
	 * make an operator correlate two tables to learn something the row could
	 * simply have said.
	 *
	 * @var string
	 */
	public const CONTEXT_KEY = 'awaitingConsent';

	/**
	 * Maximum parked runs one sweep considers.
	 *
	 * @var integer
	 */
	private const SWEEP_LIMIT = 25;

	/**
	 * Constructor.
	 *
	 * @param FlowRunMapperInterface     $runs       Reads and writes runs.
	 * @param DelegationVerdictsInterface $delegation Re-resolves the grant.
	 * @param LoggerInterface   $logger     Records releases and failures.
	 */
	public function __construct(
		private readonly FlowRunMapperInterface $runs,
		private readonly DelegationVerdictsInterface $delegation,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * A parking that resolves the delegation service from the container.
	 *
	 * Lets a caller outside the delegation area build a parking without naming
	 * the Core delegation service itself.
	 *
	 * @param FlowRunMapperInterface $runs      Reads and writes runs.
	 * @param ContainerInterface     $container Resolves the delegation verdicts port.
	 * @param LoggerInterface        $logger    Records releases and failures.
	 *
	 * @return self
	 *
	 * @spec openspec/specs/delegation-grants/spec.md
	 */
	public static function resolved(FlowRunMapperInterface $runs, ContainerInterface $container, LoggerInterface $logger): self {
		return new self(runs: $runs, delegation: $container->get(DelegationVerdictsInterface::class), logger: $logger);
	}//end resolved()

	/**
	 * Park a run until `$declaredBy` is allowed to act as `$runAs`.
	 *
	 * The run is WRITTEN, not discarded — that is the point. Its context records
	 * both parties and the reason, so the row answers "waiting for X to allow Y
	 * to act as them" without anybody joining it to the grant store.
	 *
	 * @param FlowRun    $run The run to park.
	 * @param ConsentAsk $ask Who must allow whom, and why.
	 *
	 * @return FlowRun The parked run.
	 *
	 * @spec openspec/specs/delegation-grants/spec.md
	 */
	public function parkFor(FlowRun $run, ConsentAsk $ask): FlowRun {
		$context = ($run->getContext() ?? []);
		$context[self::CONTEXT_KEY] = [
			'principal' => $ask->parties->declaredBy,
			'actingAs' => $ask->parties->runAs,
			'reason' => $ask->reason,
			'since' => (new DateTime())->format('c'),
		];

		$run->setContext($context);
		$run->setStatus(FlowRun::STATUS_AWAITING_CONSENT);
		// NO resume_at. A consent does not arrive on a clock, and giving it one
		// would hand the run to the timed-resume sweep, which would start it
		// before anybody had answered.
		$run->setResumeAt(null);
		$run->setError(sprintf('Waiting for "%s" to allow "%s" to act as them.', $ask->parties->runAs, $ask->parties->declaredBy));

		return $this->runs->update($run);
	}//end parkFor()

	/**
	 * Release or fail every parked run whose answer has arrived.
	 *
	 * @param DateTime $now       The moment to judge liveness and waiting at.
	 * @param integer  $waitHours How long a run may wait before it is failed.
	 *
	 * @return array{released: int, failed: int} What the pass did.
	 *
	 * @spec openspec/specs/delegation-grants/spec.md
	 */
	#[\Override]
	public function sweep(DateTime $now, int $waitHours = self::DEFAULT_WAIT_HOURS): array {
		$released = 0;
		$failed = 0;
		$wait = new ConsentWait(now: $now, hours: $waitHours);

		foreach ($this->runs->findAwaitingConsent(limit: self::SWEEP_LIMIT) as $run) {
			$outcome = $this->settle(run: $run, wait: $wait);
			if ($outcome === 'released') {
				$released++;
			}

			if ($outcome === 'failed') {
				$failed++;
			}
		}

		return ['released' => $released, 'failed' => $failed];
	}//end sweep()

	/**
	 * Decide what happens to one parked run.
	 *
	 * @param FlowRun     $run  The parked run.
	 * @param ConsentWait $wait The moment and how long it may wait.
	 *
	 * @return string `released`, `failed` or `waiting`.
	 */
	private function settle(FlowRun $run, ConsentWait $wait): string {
		$unreleasable = $this->unreleasableReason(run: $run);
		if ($unreleasable !== null) {
			return $this->fail(run: $run, message: $unreleasable);
		}

		return $this->settleByVerdict(run: $run, wait: $wait);
	}//end settle()

	/**
	 * Release, keep or fail a parked run whose record names both parties, by its delegation's answer.
	 *
	 * @param FlowRun     $run  The parked run.
	 * @param ConsentWait $wait The moment and how long it may wait.
	 *
	 * @return string `released`, `failed` or `waiting`.
	 */
	private function settleByVerdict(FlowRun $run, ConsentWait $wait): string {
		$request = $this->parkedRequest(run: $run, wait: $wait);
		$verdict = $this->readVerdict(run: $run, request: $request);
		if ($verdict === null) {
			return 'waiting';
		}

		if ($verdict->permitted() === true) {
			return $this->release(run: $run);
		}

		if ($verdict->reason() === DelegationVerdictInterface::REASON_PENDING) {
			return $this->expireIfOverdue(run: $run, wait: $wait);
		}

		// Denied, revoked, expired, out-of-scope, or the request vanished. All of
		// these are answers, and none of them is yes.
		return $this->fail(run: $run, message: $this->refusal(request: $request, verdict: $verdict));
	}//end settleByVerdict()

	/**
	 * Why nothing can ever release this parked run, or null when its record names both parties.
	 *
	 * @param FlowRun $run The parked run.
	 *
	 * @return string|null The failure message, or null.
	 */
	private function unreleasableReason(FlowRun $run): ?string {
		$parked = (($run->getContext() ?? [])[self::CONTEXT_KEY] ?? null);
		if (is_array($parked) === false) {
			// A run in this state with no record of what it waits for cannot be
			// resolved by anyone, and leaving it would make the state itself
			// untrustworthy. Fail it and say exactly that.
			return 'This run was parked awaiting consent but records no delegation, so nothing can release it.';
		}

		$principal = trim((string)($parked['principal'] ?? ''));
		$actingAs = trim((string)($parked['actingAs'] ?? ''));
		if ($principal === '' || $actingAs === '') {
			return 'This run was parked awaiting consent but names no parties, so nothing can release it.';
		}

		return null;
	}//end unreleasableReason()

	/**
	 * The delegation question a parked run waits on.
	 *
	 * Only reached from settle(), which has already checked the run's
	 * parked-context record names both parties.
	 *
	 * @param FlowRun     $run  The parked run.
	 * @param ConsentWait $wait The moment and how long it may wait.
	 *
	 * @return DelegationRequest Who must be allowed to act as whom, now.
	 */
	private function parkedRequest(FlowRun $run, ConsentWait $wait): DelegationRequest {
		$parked = ($run->getContext() ?? [])[self::CONTEXT_KEY];

		return new DelegationRequest(
			principal: trim((string)($parked['principal'] ?? '')),
			actingAs: trim((string)($parked['actingAs'] ?? '')),
			scope: [],
			now: $wait->now
		);
	}//end parkedRequest()

	/**
	 * The delegation store's answer, or null when it cannot be read.
	 *
	 * @param FlowRun           $run     The parked run.
	 * @param DelegationRequest $request The question.
	 *
	 * @return DelegationVerdictInterface|null The answer, or null to leave the run parked.
	 */
	private function readVerdict(FlowRun $run, DelegationRequest $request): ?DelegationVerdictInterface {
		try {
			return $this->delegation->verdictFor(request: $request);
		} catch (Throwable $e) {
			// Leave it PARKED. An unreadable store is not an answer, and failing
			// on it would destroy work over an infrastructure blip — the opposite
			// trade-off from the fire-time check, where refusing costs one run
			// and permitting costs an unauthorized execution. Here nothing runs
			// either way, so waiting is free and failing is not.
			$this->logger->warning(
				message: '[FlowConsentParking] Could not resolve a parked run\'s delegation; leaving it parked: '
					. $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__, 'run' => $run->getUuid()]
			);

			return null;
		}
	}//end readVerdict()

	/**
	 * The failure message for a delegation that answered no.
	 *
	 * @param DelegationRequest          $request The question asked.
	 * @param DelegationVerdictInterface $verdict The refusal.
	 *
	 * @return string The message.
	 */
	private function refusal(DelegationRequest $request, DelegationVerdictInterface $verdict): string {
		return sprintf(
			'Refused: "%s" may not act as "%s" (%s). %s',
			$request->principal,
			$request->actingAs,
			$verdict->reason(),
			$verdict->detail()
		);
	}//end refusal()

	/**
	 * Fail a run that has waited past the limit.
	 *
	 * Only reached from settle(), which has already checked the run's
	 * parked-context record is an array.
	 *
	 * @param FlowRun     $run  The parked run.
	 * @param ConsentWait $wait The moment and how long it may wait.
	 *
	 * @return string `failed` or `waiting`.
	 */
	private function expireIfOverdue(FlowRun $run, ConsentWait $wait): string {
		$parkedAt = $this->parkedAt(run: $run);
		if ($parkedAt === null) {
			return 'waiting';
		}

		$waited = (($wait->now->getTimestamp() - $parkedAt->getTimestamp()) / 3600);
		if ($waited < $wait->hours) {
			return 'waiting';
		}

		// 🔴 FAIL CLOSED when nobody answered. The alternative — running it
		// anyway after a timeout — turns an unanswered consent prompt into an
		// approval, which is the exact substitution the whole subsystem exists to
		// prevent, and it would happen at whatever hour the timer elapsed.
		return $this->fail(run: $run, message: $this->unansweredMessage(hours: $wait->hours));
	}//end expireIfOverdue()

	/**
	 * The failure message for a request nobody answered in time.
	 *
	 * @param integer $hours How long it was allowed to wait.
	 *
	 * @return string The message.
	 */
	private function unansweredMessage(int $hours): string {
		return sprintf(
			'Nobody answered within %d hours, so this run was not performed. '
			. 'An unanswered request is not consent.',
			$hours
		);
	}//end unansweredMessage()

	/**
	 * When the run was parked, or null when its record carries no readable moment.
	 *
	 * @param FlowRun $run The parked run.
	 *
	 * @return DateTimeImmutable|null The moment it was parked.
	 */
	private function parkedAt(FlowRun $run): ?DateTimeImmutable {
		$since = ((($run->getContext() ?? [])[self::CONTEXT_KEY] ?? [])['since'] ?? null);
		if (is_string($since) === false || $since === '') {
			return null;
		}

		$parkedAt = date_create_immutable($since);
		if ($parkedAt === false) {
			return null;
		}

		return $parkedAt;
	}//end parkedAt()

	/**
	 * Put a released run back in the queue.
	 *
	 * QUEUED, not running. It re-enters through the ordinary worker path so that
	 * fairness, batching and the fire-time delegation check all apply to it
	 * exactly as they would to any other run — including the check, which will
	 * resolve the grant once more. That is not redundant: minutes can pass
	 * between this sweep and the worker picking it up.
	 *
	 * Only reached from settle(), which has already checked the run's
	 * parked-context record names both parties.
	 *
	 * @param FlowRun $run The parked run.
	 *
	 * @return string `released`.
	 */
	private function release(FlowRun $run): string {
		$context = ($run->getContext() ?? []);
		$parked = $context[self::CONTEXT_KEY];
		unset($context[self::CONTEXT_KEY]);

		$run->setContext($context);
		$run->setStatus(FlowRun::STATUS_QUEUED);
		$run->setError(null);
		$this->runs->update($run);
		$this->logRelease(run: $run, parked: $parked);

		return 'released';
	}//end release()

	/**
	 * Record that a parked run was released, naming both parties.
	 *
	 * @param FlowRun $run    The released run.
	 * @param array   $parked The parked-context record it carried.
	 *
	 * @return void
	 */
	private function logRelease(FlowRun $run, array $parked): void {
		$this->logger->info(
			message: '[FlowConsentParking] Released a parked run — the delegation was allowed',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'run' => $run->getUuid(),
				'principal' => trim((string)($parked['principal'] ?? '')),
				'actingAs' => trim((string)($parked['actingAs'] ?? '')),
			]
		);
	}//end logRelease()

	/**
	 * Fail a parked run with a stated reason.
	 *
	 * @param FlowRun $run     The parked run.
	 * @param string  $message Why it will not run.
	 *
	 * @return string `failed`.
	 */
	private function fail(FlowRun $run, string $message): string {
		$context = ($run->getContext() ?? []);
		unset($context[self::CONTEXT_KEY]);

		$run->setContext($context);
		$run->setStatus(FlowRun::STATUS_FAILED);
		$run->setError($message);
		$this->runs->update($run);

		$this->logger->warning(
			message: '[FlowConsentParking] Failed a parked run: ' . $message,
			context: ['file' => __FILE__, 'line' => __LINE__, 'run' => $run->getUuid()]
		);

		return 'failed';
	}//end fail()
}//end class
