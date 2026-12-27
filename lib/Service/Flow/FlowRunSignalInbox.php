<?php

/**
 * Delivers the external signal a suspended run waits for, merging signals that arrive before it wakes.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Split out of FlowRunService, which keeps signal() as the entry point and delegates here.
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
 * @spec openspec/specs/flow-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use DateTime;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowRunMapperInterface;
use Psr\Log\LoggerInterface;

/**
 * The unguarded signal primitive behind FlowRunService::signal().
 *
 * @spec openspec/specs/flow-engine/spec.md
 */
final class FlowRunSignalInbox {
	/**
	 * Constructor.
	 *
	 * @param FlowRunMapperInterface $mapper The run rows.
	 * @param LoggerInterface        $logger Logs a conflicting second signal.
	 */
	public function __construct(
		private readonly FlowRunMapperInterface $mapper,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Deliver the external signal a suspended run is waiting for.
	 *
	 * The missing half of {@see FlowSuspension}. That exception has always
	 * documented `resumeAt: null` as "waits for an external signal (a child run,
	 * a webhook)", and the engine has always suspended correctly on it — but
	 * nothing could ever wake such a run, because no query reads it and no
	 * endpoint existed to say the signal had arrived. The documented case was
	 * unreachable, and any run that used it stranded its flow.
	 *
	 * The run is PARKED, not advanced inline: a signal arrives on an HTTP
	 * request, and that request has to return. Setting `resume_at` to now makes
	 * the run due, so the next worker pass picks it up through the ordinary
	 * `findDue()` path rather than through a second execution route that would
	 * have to re-implement guards, fairness and error handling. The cost is
	 * latency — up to one worker pass, and the stock system cron is every five
	 * minutes — which is the right trade for an approval and the wrong one for a
	 * tight machine-to-machine handshake. Worth knowing before using it for the
	 * latter.
	 *
	 * The payload lands at `$context['signal']` and is consumed by the next
	 * walk ({@see FlowRunResultWriter::persist()}), so a node reads the answer to ITS
	 * question rather than one left behind by an earlier suspension.
	 *
	 * 🔴 THIS IS THE UNGUARDED PRIMITIVE, for trusted engine-internal delivery
	 * only: it checks the run's STATUS and nothing about the CALLER, so calling
	 * it directly is asserting "whoever I am acting for has already been
	 * allowed to answer this". Everything outside the engine goes through
	 * {@see FlowRunSignalService::signalAs()}, which applies the
	 * recorded-assignee guard (group resolution included) and audits a refusal
	 * — the HTTP resume endpoints use that same seam, so there is exactly one
	 * guard. A consumer that calls this method instead has re-opened the gap
	 * the seam exists to close, silently: the wrong person's answer arrives
	 * correctly formatted.
	 *
	 * Signals that arrive before the run wakes are merged, not replaced: a later
	 * signal adds the keys the waiting one lacks. A key both carry with different
	 * values is a conflict between two signallers: the answer already waiting
	 * stands, the later value is refused and logged, so one signaller can never
	 * overwrite what another delivered (and the two answers are never mixed
	 * under one key).
	 *
	 * @param FlowRun $run The suspended run to wake.
	 * @param array $payload What the signaller wants the run to know.
	 *
	 * @return FlowRun|null The updated run, or null when it was not suspended.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-run-suspended-on-an-external-signal-must-be-reachable
	 */
	public function deliver(FlowRun $run, array $payload = []): ?FlowRun {
		if ($run->getStatus() !== FlowRun::STATUS_SUSPENDED) {
			// A queued or running run has not asked for anything yet, and a
			// terminal one is past asking. Signalling either would either be
			// lost or would resurrect a finished run.
			return null;
		}

		$context = ($run->getContext() ?? []);
		$context[FlowRunServiceInterface::SIGNAL_CONTEXT_KEY] = $this->withWaitingSignal(run: $run, payload: $payload);

		$run->setContext($context);
		$run->setResumeAt(new DateTime());
		$run->setUpdated(new DateTime());

		return $this->mapper->update($run);
	}//end deliver()

	/**
	 * Two listeners on one event may each signal the same suspended run.
	 * The signal still waiting is kept and the new payload adds the keys it
	 * lacks. A key both set to different values is refused for the later
	 * signal (the waiting answer stands, and the conflict is logged), so the
	 * stored answer never mixes two signallers' values under one key; a
	 * consumed signal is removed by FlowRunResultWriter::persist(), so nothing left over
	 * from an earlier question can reach here.
	 *
	 * @param FlowRun              $run     The suspended run.
	 * @param array<string, mixed> $payload What the new signaller wants the run to know.
	 *
	 * @return array<string, mixed> The signal to store.
	 */
	private function withWaitingSignal(FlowRun $run, array $payload): array {
		$waiting = (($run->getContext() ?? [])[FlowRunServiceInterface::SIGNAL_CONTEXT_KEY] ?? null);
		if (is_array($waiting) === false) {
			return $payload;
		}

		$this->warnOnConflicts(run: $run, keys: $this->conflictingKeys(waiting: $waiting, payload: $payload));

		return ($waiting + $payload);
	}//end withWaitingSignal()

	/**
	 * Log a second signal that answered an already-answered key differently; the first answer stands.
	 *
	 * @param FlowRun                $run  The run, for the conflict log.
	 * @param array<int, int|string> $keys The conflicting keys.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 */
	private function warnOnConflicts(FlowRun $run, array $keys): void {
		if ($keys === []) {
			return;
		}

		$this->logger->warning(
			message: '[FlowRunService] A second signal on run ' . (string)$run->getUuid()
				. ' carried a different value for a key already answered; the first answer stands.',
			context: ['file' => __FILE__, 'line' => __LINE__, 'run' => $run->getUuid(), 'keys' => $keys]
		);
	}//end warnOnConflicts()

	/**
	 * The keys a new signal answers differently from the answer already waiting.
	 *
	 * @param array<string, mixed> $waiting The answer already waiting.
	 * @param array<string, mixed> $payload The new signal.
	 *
	 * @return array<int, int|string> The conflicting keys, in payload order.
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 */
	private function conflictingKeys(array $waiting, array $payload): array {
		$conflicts = [];
		foreach ($payload as $key => $value) {
			if (array_key_exists($key, $waiting) === true && $waiting[$key] !== $value) {
				$conflicts[] = $key;
			}
		}

		return $conflicts;
	}//end conflictingKeys()
}//end class
