<?php

/**
 * Re-resolves a run's stored delegation at the moment it would fire.
 *
 * WHY THE FIRE PATH ASKS AGAIN
 *
 * {@see FlowTriggerValidator} answered "may this be saved", against the grants
 * that existed at save time. A grant can be revoked, denied or expire between
 * that save and the schedule's first firing — and stopping the next firing is
 * the entire content of a revocation. Treating a stored trigger as standing
 * authorization would make revoking cosmetic for exactly the runs nobody is
 * watching, which is the opposite of what revoking is for.
 *
 * WHAT IT CHECKS AGAINST
 *
 * `runAsDeclaredBy` — server-written at save time by the validator, never read
 * from a request body — names the principal who asserted the delegation. At
 * 03:00 nobody is present, so without that record the only candidate left would
 * be `flow.owner`, which answers a different question and is the fallback
 * ADR-099 removed.
 *
 * Split out of {@see FlowRunService} because that class was already at its
 * complexity ceiling — the same reason the other `Flow*` collaborators in this
 * directory exist.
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
use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Service\Delegation\DelegationRefused;
use OCA\OpenRegister\Service\Delegation\DelegationRequest;
use OCA\OpenRegister\Kernel\Contracts\Core\DelegationVerdictsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\DelegationOutcome;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Stops a run whose delegation is no longer live.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) DelegationOutcome is a value object with
 *   NAMED CONSTRUCTORS and a private constructor, so `permitted` and `reason`
 *   can never be built disagreeing. Injecting a factory to satisfy the rule
 *   would add a collaborator whose only job is to call the constructor that
 *   pattern exists to hide.
 *
 * @spec openspec/specs/delegation-grants/spec.md
 */
class FlowDelegationCheck {

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Resolves the delegation service and flow mapper.
	 * @param LoggerInterface    $logger    Records refusals and recording failures.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Refuse a run whose stored delegation no longer holds.
	 *
	 * A no-op unless the trigger actually asserted a delegation — a schedule
	 * naming its own author delegates nothing and has nothing to re-resolve.
	 *
	 * 🔴 THE SCHEDULE IS LEFT ENABLED, unlike the unattributed case, and that
	 * asymmetry is the whole difference between the two faults. A flow that names
	 * nobody cannot start working again without someone editing it, so leaving it
	 * "on" would be a switch that lies. A revoked delegation is the opposite: it
	 * becomes valid again the moment the grant does, with no edit at all, and
	 * disabling would silently convert a temporary revocation into a permanent
	 * one that only a human re-enabling could undo — with nothing telling them to.
	 *
	 * 🔴 AN UNANSWERED REQUEST IS NOT A REFUSAL. When a consent request is
	 * outstanding this returns park instructions instead of throwing: somebody
	 * has been asked and has not replied, which is a different fact from "they
	 * said no" and wants a different outcome. Discarding the run would throw away
	 * work that becomes legal the moment a person reads their notifications, and
	 * would teach the requester nothing except that their flow did not run. See
	 * {@see FlowConsentParking}.
	 *
	 * @param DelegatedRun $run The flow, trigger, declaring principal and run identity.
	 *
	 * @return array{principal: string, actingAs: string, reason: string}|null
	 *         Park instructions when consent is outstanding; null when the run
	 *         may proceed.
	 *
	 * @throws DelegationRefused When the delegation was answered and the answer
	 *                           was not yes, or when it cannot be established.
	 *
	 * @spec openspec/specs/delegation-grants/spec.md
	 */
	public function verify(DelegatedRun $run): ?array {
		if ($run->delegates() === false) {
			return null;
		}

		$verdict = $this->delegationService(run: $run)->outcomeFor(
			request: new DelegationRequest(principal: (string)$run->declaredBy, actingAs: $run->runAs, scope: [], now: new DateTime())
		);
		if ($verdict->permitted === true) {
			return null;
		}

		if ($verdict->reason === DelegationOutcome::REASON_PENDING) {
			return $this->park(run: $run, verdict: $verdict);
		}

		$this->refuse(run: $run, verdict: $verdict);
	}//end verify()

	/**
	 * Why a caller may not act as an account, or null when they may.
	 *
	 * The same question {@see FlowTriggerValidator} asks at save time, put to
	 * the caller who wants to take a flow's declaration over. Fails closed: a
	 * delegation store that cannot be reached is a refusal.
	 *
	 * @param string $caller The signed-in user.
	 * @param string $runAs  The account the trigger runs as.
	 *
	 * @return array{reason: string, detail: string}|null The refusal, or null when permitted.
	 *
	 * @spec openspec/changes/flow-runas-redeclare/specs/delegation-grants/spec.md
	 */
	public function refusalFor(string $caller, string $runAs): ?array {
		try {
			$verdict = $this->takeoverVerdict(caller: $caller, runAs: $runAs);
		} catch (Throwable $e) {
			return $this->takeoverUnreadable(runAs: $runAs, error: $e);
		}

		if ($verdict->permitted === true) {
			return null;
		}

		return ['reason' => $verdict->reason, 'detail' => $verdict->detail];
	}//end refusalFor()

	/**
	 * The verdict on a caller acting as an account, now.
	 *
	 * @param string $caller The signed-in user.
	 * @param string $runAs  The account the trigger runs as.
	 *
	 * @return DelegationOutcome The verdict.
	 */
	private function takeoverVerdict(string $caller, string $runAs): DelegationOutcome {
		$service = $this->container->get(DelegationVerdictsInterface::class);

		return $service->outcomeFor(
			request: new DelegationRequest(principal: $caller, actingAs: $runAs, scope: [], now: new DateTime())
		);
	}//end takeoverVerdict()

	/**
	 * The refusal for a delegation store that could not be reached.
	 *
	 * @param string    $runAs The account the trigger runs as.
	 * @param Throwable $error Why it could not be reached.
	 *
	 * @return array{reason: string, detail: string} The refusal.
	 */
	private function takeoverUnreadable(string $runAs, Throwable $error): array {
		$this->logger->error(
			message: '[FlowDelegationCheck] Could not resolve the delegation for a takeover; refusing: ' . $error->getMessage(),
			context: ['file' => __FILE__, 'line' => __LINE__, 'runAs' => $runAs]
		);

		return [
			'reason' => DelegationOutcome::REASON_UNREADABLE,
			'detail' => 'The delegation store could not be reached, so the declaration was not taken over.',
		];
	}//end takeoverUnreadable()

	/**
	 * Park instructions for a run whose consent request is unanswered.
	 *
	 * @param DelegatedRun      $run     The run.
	 * @param DelegationOutcome $verdict The pending verdict.
	 *
	 * @return array{principal: string, actingAs: string, reason: string} The park instructions.
	 */
	private function park(DelegatedRun $run, DelegationOutcome $verdict): array {
		$this->logger->info(
			message: '[FlowDelegationCheck] Parking a run — its delegation is awaiting an answer',
			context: array_merge(['file' => __FILE__, 'line' => __LINE__], $run->logContext())
		);

		return ['principal' => (string)$run->declaredBy, 'actingAs' => $run->runAs, 'reason' => $verdict->reason];
	}//end park()

	/**
	 * Refuse a run whose delegation was answered with anything but yes, and
	 * make the refusal visible on the flow.
	 *
	 * @param DelegatedRun      $run     The run.
	 * @param DelegationOutcome $verdict The refusing verdict.
	 *
	 * @return never
	 *
	 * @throws DelegationRefused Always.
	 */
	private function refuse(DelegatedRun $run, DelegationOutcome $verdict): never {
		$refusal = new DelegationRefused(principal: (string)$run->declaredBy, actingAs: $run->runAs, verdict: $verdict);

		$this->logger->warning(
			message: '[FlowDelegationCheck] Refused a run whose delegation is no longer live',
			context: array_merge(['file' => __FILE__, 'line' => __LINE__], $run->logContext(), ['reason' => $verdict->reason])
		);

		$this->record(flowId: $run->flowId, refusal: $refusal);

		throw $refusal;
	}//end refuse()

	/**
	 * The delegation service, or a refusal when it cannot be reached.
	 *
	 * Fail CLOSED, and only here. This is reached solely for a run that IS
	 * asserting a delegation, so refusing costs exactly the runs whose
	 * authorization cannot be established — never the ordinary ones.
	 *
	 * @param DelegatedRun $run The run asserting the delegation.
	 *
	 * @return DelegationVerdictsInterface The service.
	 *
	 * @throws DelegationRefused When the service cannot be resolved.
	 */
	private function delegationService(DelegatedRun $run): DelegationVerdictsInterface {
		try {
			$resolved = $this->container->get(DelegationVerdictsInterface::class);
		} catch (Throwable $e) {
			$this->logUnresolvable(run: $run, error: $e);

			throw self::unreadable(run: $run, detail: 'The delegation store could not be reached, so the delegation is refused.');
		}

		if (($resolved instanceof DelegationVerdictsInterface) === false) {
			throw self::unreadable(run: $run, detail: 'The delegation store did not answer, so the delegation is refused.');
		}

		return $resolved;
	}//end delegationService()

	/**
	 * Say that the delegation service could not be resolved, so the run is refused.
	 *
	 * @param DelegatedRun $run   The run being checked.
	 * @param Throwable    $error Why it could not be resolved.
	 *
	 * @return void
	 */
	private function logUnresolvable(DelegatedRun $run, Throwable $error): void {
		$this->logger->error(
			message: '[FlowDelegationCheck] Could not resolve the delegation service; refusing the run: '
				. $error->getMessage(),
			context: ['file' => __FILE__, 'line' => __LINE__, 'flow' => $run->flowId, 'runAs' => $run->runAs]
		);
	}//end logUnresolvable()

	/**
	 * The fail-closed refusal for an unreachable delegation store.
	 *
	 * @param DelegatedRun $run    The run asserting the delegation.
	 * @param string       $detail Why the store gave no answer.
	 *
	 * @return DelegationRefused The refusal.
	 */
	private static function unreadable(DelegatedRun $run, string $detail): DelegationRefused {
		return new DelegationRefused(
			principal: (string)$run->declaredBy,
			actingAs: $run->runAs,
			verdict: DelegationOutcome::refused(reason: DelegationOutcome::REASON_UNREADABLE, detail: $detail)
		);
	}//end unreadable()

	/**
	 * Make the refusal visible on the flow itself.
	 *
	 * Best-effort by construction: a failure to record the refusal must not
	 * replace the refusal, which is the part that actually prevents the run.
	 *
	 * @param string            $flowId  The flow that was refused.
	 * @param DelegationRefused $refusal The refusal, whose message is stored.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/delegation-grants/spec.md
	 */
	private function record(string $flowId, DelegationRefused $refusal): void {
		try {
			$mapper = $this->container->get('OCA\OpenRegister\Db\FlowMapper');
			$flow = $mapper->findByUuid($flowId);

			$flow->setStatus(Flow::STATUS_ERROR);
			$flow->setStatusMessage($refusal->getMessage());

			$mapper->update($flow);
		} catch (Throwable $e) {
			$this->logger->warning(
				message: '[FlowDelegationCheck] Could not record the delegation refusal on the flow: '
					. $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__, 'flow' => $flowId]
			);
		}

	}//end record()
}//end class
