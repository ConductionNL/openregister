<?php

/**
 * The stream walk of a flow run: a worker pass over the persisted streams of one run.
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
 * @spec openspec/specs/flow-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Db\FlowRun;
use Throwable;

/**
 * The stream walk of a flow run: a worker pass over the persisted streams of one run.
 *
 * Moved out of FlowEngine so the engine keeps the single in-memory walk and the run set-up,
 * and the stream walk keeps its claim, park and commit steps together. The step itself runs
 * through the same FlowHopDispatch as the single walk.
 *
 * @spec openspec/specs/flow-engine/spec.md
 */
class FlowStreamPassWalker {

	/**
	 * Constructor.
	 *
	 * @param FlowEngineServices   $services The engine's services; the placement answers pinned items.
	 * @param FlowHopRouting       $routing  Plans each hop and moves its token and items.
	 * @param FlowHopGuards        $guards   The failure log and the transition ceiling.
	 * @param FlowTransitionChoice $choice   Picks which enabled transition fires next.
	 * @param FlowHopDispatch      $steps    Frames, checks and dispatches a hop's step.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	public function __construct(
		private readonly FlowEngineServices $services,
		private readonly FlowHopRouting $routing,
		private readonly FlowHopGuards $guards,
		private readonly FlowTransitionChoice $choice,
		private readonly FlowHopDispatch $steps,
	) {
	}//end __construct()

	/**
	 * The per-stream walk: round-robin over advanceable streams, a claim before
	 * every firing, a locked delta commit after it, and suspension scoped to
	 * the stream that raised it.
	 *
	 * Terminality is never concluded from this loop running dry. The pass ends
	 * when no stream can advance, and `finalize()` — under the run-row lock,
	 * from the marking it reads there — decides whether the run is queued (an
	 * enabled firing nobody took), suspended (every live stream parked, woken
	 * at the earliest non-null wake time) or terminal.
	 *
	 * @param FlowStreamPass $pass The pass, holding the flow, its collaborators and the items.
	 *
	 * @return array The run result.
	 *
	 * @spec openspec/specs/flow-parallel-streams/spec.md#requirement-independent-branches-of-one-run-must-advance-independently
	 */
	public function walkStreams(FlowStreamPass $pass): array {
		$streams = $pass->streams;
		$streams->begin(marking: $pass->workflow->getMarking(subject: $pass->subject)->getPlaces());

		while ($streams->budgetSpent() === false) {
			$streamId = $streams->nextStream();
			if ($streamId === null) {
				break;
			}

			$outcome = $this->advanceStream(pass: $pass, streamId: $streamId);
			if ($outcome !== null) {
				return $outcome;
			}
		}

		return $pass->finish();
	}//end walkStreams()

	/**
	 * Take one firing on a stream, when it has one and the ceiling allows it.
	 *
	 * THE CEILING counts the RUN, not the pass: the durable firing count
	 * survives suspension and covers every stream together.
	 *
	 * @param FlowStreamPass $pass     The pass.
	 * @param string         $streamId The stream to advance.
	 *
	 * @return array|null The terminal run result, or null when the walk goes on.
	 *
	 * @spec openspec/specs/flow-parallel-streams/spec.md#requirement-independent-branches-of-one-run-must-advance-independently
	 */
	private function advanceStream(FlowStreamPass $pass, string $streamId): ?array {
		if ($pass->streams->firings() >= FlowEngine::MAX_TRANSITIONS) {
			return $this->streamCeilingReached(pass: $pass);
		}

		$hop = $this->claimStreamHop(pass: $pass, streamId: $streamId);
		if ($hop === null) {
			return null;
		}

		return $this->runStreamHop(hop: $hop);
	}//end advanceStream()

	/**
	 * End the run as failed because it reached the transition ceiling.
	 *
	 * @param FlowStreamPass $pass The pass.
	 *
	 * @return array The terminal run result.
	 *
	 * @spec openspec/specs/flow-parallel-streams/spec.md#requirement-independent-branches-of-one-run-must-advance-independently
	 */
	private function streamCeilingReached(FlowStreamPass $pass): array {
		$error = $this->guards->ceilingReached(pass: $pass);
		$pass->streams->finalize(enabled: false, forcedTerminal: FlowEngine::STATUS_FAILED);

		return $pass->result(status: FlowEngine::STATUS_FAILED) + ['error' => $error];
	}//end streamCeilingReached()

	/**
	 * Choose a stream's next firing and claim the places it touches.
	 *
	 * A stream with no eligible transition is exhausted. A refused claim skips
	 * the candidate without waiting; the firing stays enabled and the run ends
	 * the pass `queued`.
	 *
	 * @param FlowStreamPass $pass     The pass.
	 * @param string         $streamId The stream to advance.
	 *
	 * @return FlowStreamHop|null The claimed hop, or null when there is nothing to fire.
	 *
	 * @spec openspec/specs/flow-parallel-streams/spec.md#requirement-independent-branches-of-one-run-must-advance-independently
	 */
	private function claimStreamHop(FlowStreamPass $pass, string $streamId): ?FlowStreamHop {
		// This stream's candidates, narrowed by edge conditions exactly as
		// the single-stream walk narrows them.
		$transition = $this->choice->selectTransition(enabled: $pass->candidatesFor(streamId: $streamId), pass: $pass);
		if ($transition === null) {
			$pass->streams->exhaust(id: $streamId);
			return null;
		}

		// THE CLAIM, on every place this firing touches, before anything runs.
		$claimed = $pass->streams->claim(id: $streamId, transition: $transition);
		if ($claimed === null) {
			return null;
		}

		return new FlowStreamHop(pass: $pass, plan: $this->routing->plan(transition: $transition, pass: $pass), streamId: $streamId, claimed: $claimed);
	}//end claimStreamHop()

	/**
	 * Run one claimed hop: a pinned step is committed as it is, any other step is dispatched.
	 *
	 * @param FlowStreamHop $hop The claimed hop.
	 *
	 * @return array|null The terminal run result, or null when the walk goes on.
	 *
	 * @spec openspec/specs/flow-parallel-streams/spec.md#requirement-independent-branches-of-one-run-must-advance-independently
	 */
	private function runStreamHop(FlowStreamHop $hop): ?array {
		$pass = $hop->pass;
		$pass->items = $hop->itemsIn;

		$pinned = $this->services->placement->pinnedItems(pass: $pass, transitionName: $hop->name());
		if ($pinned === null) {
			return $this->dispatchOnStream(hop: $hop);
		}

		$pass->items = $pinned;
		$entry = $hop->pinnedEntry();
		$this->fireOnStream(hop: $hop, entry: $entry);

		return null;
	}//end runStreamHop()

	/**
	 * Dispatch a hop's step inside its attribution frame, and handle how the hop ends.
	 *
	 * The frame is popped in `finally`, so every exit from the hop (a stop, a
	 * suspension, a failed step) leaves no frame standing.
	 *
	 * @param FlowStreamHop $hop The claimed hop.
	 *
	 * @return array|null The terminal run result, or null when the walk goes on.
	 *
	 * @spec openspec/specs/flow-parallel-streams/spec.md#requirement-independent-branches-of-one-run-must-advance-independently
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FlowItems is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function dispatchOnStream(FlowStreamHop $hop): ?array {
		$this->steps->enterHop(hop: $hop);

		try {
			$entry = $this->steps->dispatchStep(hop: $hop);
		} catch (FlowStop $stop) {
			return $hop->stopped(stop: $stop);
		} catch (FlowSuspension $suspension) {
			return $this->parkOnStream(hop: $hop, suspension: $suspension);
		} catch (Throwable $e) {
			return $this->failOnStream(hop: $hop, error: $e);
		} finally {
			$this->steps->leaveHop();
		}//end try

		return $this->fireAndWalkOn(hop: $hop, entry: $entry);
	}//end dispatchOnStream()

	/**
	 * Park the hop's stream on a suspension; the rest of the run walks on.
	 *
	 * @param FlowStreamHop  $hop        The hop.
	 * @param FlowSuspension $suspension Why and until when the stream waits.
	 *
	 * @return null The walk goes on.
	 */
	private function parkOnStream(FlowStreamHop $hop, FlowSuspension $suspension): null {
		$hop->parked(suspension: $suspension);
		return null;
	}//end parkOnStream()

	/**
	 * Fire the hop on its stream with this log entry; the walk goes on.
	 *
	 * @param FlowStreamHop        $hop   The hop.
	 * @param array<string, mixed> $entry The firing's log entry.
	 *
	 * @return null The walk goes on.
	 */
	private function fireAndWalkOn(FlowStreamHop $hop, array $entry): null {
		$this->fireOnStream(hop: $hop, entry: $entry);
		return null;
	}//end fireAndWalkOn()

	/**
	 * Apply a failed step's `onError` policy on its stream.
	 *
	 * A step with tries left parks its stream until the retry is due. Under
	 * `branch` the failed items fire down the `error` output. Under `continue`
	 * the marking advances (leaving the token would spin this transition
	 * forever), recorded as a firing whose step failed. Any other policy ends
	 * the run.
	 *
	 * @param FlowStreamHop $hop   The failed hop.
	 * @param Throwable     $error The failure.
	 *
	 * @return array|null The terminal run result, or null when the walk goes on.
	 *
	 * @spec openspec/changes/or-flow-engine/specs/flow-engine/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FlowItems is a stateless helper over its arguments; there is nothing to inject. FlowStepFailure
	 * is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function failOnStream(FlowStreamHop $hop, Throwable $error): array|null {
		$failure = FlowStepFailure::of(hop: $hop, error: $error, state: FlowHopAttempts::attemptState(hop: $hop));
		if ($failure->outcome === FlowStepFailure::RETRYING && $failure->suspension !== null) {
			$hop->pass->log[] = $hop->onStream(entry: $failure->entry);
			return $this->parkOnStream(hop: $hop, suspension: $failure->suspension);
		}

		$policy = $this->guards->logStepFailure(hop: $hop, error: $error);
		if ($failure->outcome === FlowStepFailure::BRANCHED) {
			$hop->pass->items = FlowItems::normalise(value: $failure->items);
		}

		if (self::walksOnAfter(failure: $failure, policy: $policy) === true) {
			return $this->fireAndWalkOn(hop: $hop, entry: $failure->entry);
		}

		return $hop->ended(entry: $failure->entry);
	}//end failOnStream()

	/**
	 * Whether the walk goes on after a failed step: it branched, or its policy is to continue.
	 *
	 * @param FlowStepFailure $failure The failure.
	 * @param string          $policy  The step's on-error policy.
	 *
	 * @return bool
	 */
	private static function walksOnAfter(FlowStepFailure $failure, string $policy): bool {
		return $failure->outcome === FlowStepFailure::BRANCHED || $policy === FlowEngine::ON_ERROR_CONTINUE;
	}//end walksOnAfter()

	/**
	 * Advance the marking for one firing and commit it on its stream.
	 *
	 * The in-memory apply is the same three calls the single-stream walk
	 * makes; the commit then writes the DELTA under the run-row lock and the
	 * store is synced from what was committed, so the next candidate is chosen
	 * against a marking that includes every sibling's progress. A step that
	 * failed under `continue` carries its message in the entry's `error`,
	 * which becomes the stream's error.
	 *
	 * @param FlowStreamHop        $hop   The hop being committed; its pass holds the items produced.
	 * @param array<string, mixed> $entry The log entry for this hop.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-parallel-streams/spec.md#requirement-a-marking-must-be-written-as-a-delta-never-as-a-whole-overwrite
	 */
	private function fireOnStream(FlowStreamHop $hop, array $entry): void {
		$pass = $hop->pass;
		$advance = $this->routing->advance(hop: $hop);
		$takenTos = $hop->takenInOrder(taken: $advance->taken);
		// The places this firing TAKES, handed over so the answer describes
		// the marking AFTER the commit rather than the one the walk still
		// holds: the stream picture is only re-read inside commitFiring().
		// Without them every ordinary mid-flow firing reported "no work
		// remains", the commit derived `completed` for a run that was still
		// walking, and every terminal listener fired on it.
		$enabled = $pass->workflow->getEnabledTransitions(subject: $pass->subject);
		$enabledAfter = $pass->streams->workRemains(transitions: $enabled, produced: $takenTos);
		$firing = $hop->firing(takenTos: $takenTos)
			->withPlaceItems(placeItems: $advance->placeItems)
			->withLogEntry(logEntry: $entry, enabledAfter: $enabledAfter)
			->withStreamState(status: FlowRun::STATUS_RUNNING, error: ($entry['error'] ?? null));

		$result = $pass->streams->commitFiring(firing: $firing);
		$hop->settle(result: $result);
		$pass->log[] = $hop->committedEntry(entry: $entry, firings: $result->firings);
	}//end fireOnStream()
}//end class
