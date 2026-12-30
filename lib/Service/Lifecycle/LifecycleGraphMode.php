<?php

/**
 * OpenRegister LifecycleGraphMode
 *
 * The graph mode of a lifecycle: the actions it offers and the move it applies.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Lifecycle;

use Closure;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Exception\InvalidTransitionInputException;
use RuntimeException;

/**
 * A graph-mode lifecycle's action listing and its apply path.
 *
 * Both read the same candidates, so a move is accepted only when the
 * listing would offer it. Moved out of TransitionEngine unchanged.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class LifecycleGraphMode {

	/**
	 * Constructor.
	 *
	 * @param LifecycleGraphCandidates $candidates The candidate moves from the object's current state.
	 * @param TransitionInputs         $inputs     The allowlist that refuses a payload no form names.
	 * @param TransitionSave           $save       Saves the moved object inside the write boundary.
	 * @param Closure                  $announce   Announces a committed move: fn(ObjectEntity, TransitionMove): void.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function __construct(
		private readonly LifecycleGraphCandidates $candidates,
		private readonly TransitionInputs $inputs,
		private readonly TransitionSave $save,
		private readonly Closure $announce
	) {
	}//end __construct()

	/**
	 * The actions a graph-mode lifecycle offers from the object's current state.
	 *
	 * @param ObjectEntity         $object The object whose actions are listed.
	 * @param array<string, mixed> $graph  The `graph` block off the annotation.
	 * @param string               $field  The lifecycle field it drives.
	 *
	 * @return list<array<string, mixed>> The published actions.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function actions(ObjectEntity $object, array $graph, string $field): array {
		return $this->candidates->actions(object: $object, graph: new LifecycleGraphBlock(block: $graph, field: $field));
	}//end actions()

	/**
	 * Apply a graph-mode transition.
	 *
	 * Re-runs the SAME derivation as `TransitionEngine::availableActions()`, accepts the posted
	 * action only when it is a current candidate, mutates the lifecycle field
	 * to the target UUID, saves through the unchanged ObjectService path, and
	 * dispatches `ObjectTransitionedEvent`. Rejection never mutates the object.
	 *
	 * @param TransitionRequest    $request The object, the requested action (`move-to-<uuid>`, a side
	 *                                      move or `reopen`), the payload (only the action's declared
	 *                                      `form` properties are accepted) and the path: on the system
	 *                                      path the save skips RBAC and the organisation filter.
	 * @param array<string, mixed> $graph   The `graph` block off the annotation.
	 * @param string               $field   The lifecycle field it drives.
	 *
	 * @return ObjectEntity The saved object after the transition.
	 *
	 * @throws RuntimeException When the action is not a current candidate, or a required form value is missing.
	 * @throws InvalidTransitionInputException When `$data` holds a key the action's form does not name.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function apply(TransitionRequest $request, array $graph, string $field): ObjectEntity {
		$graph = new LifecycleGraphBlock(block: $graph, field: $field);

		// A graph that declares no form accepts no payload at all, refused
		// before any sibling is read, exactly as before forms existed.
		if ($this->candidates->moves()->declaresForms(graph: $graph->block) === false) {
			$this->inputs->accept(inputs: [], submission: new TransitionSubmission(action: $request->action, data: $request->data));
		}

		$match = $this->offeredCandidate(request: $request, graph: $graph);

		return $this->saveMatch(request: $request, match: ['field' => $field] + $match);
	}//end apply()

	/**
	 * Save the offered graph move with the form's values and announce it.
	 *
	 * The form's values and the move are written in ONE save; the move's own
	 * write comes last so it always wins.
	 *
	 * @param TransitionRequest    $request The object, the action and the payload.
	 * @param array<string, mixed> $match   The offered candidate (`form`, `write`) plus the state `field`.
	 *
	 * @return ObjectEntity The saved object.
	 */
	private function saveMatch(TransitionRequest $request, array $match): ObjectEntity {
		$field      = $match['field'];
		$accepted   = $this->candidates->forms()->acceptedValues(form: $match['form'], data: $request->data, action: $request->action);
		$objectData = $request->object->getObject();
		$from       = (string)($objectData[$field] ?? '');
		$objectData = array_merge($objectData, $accepted, $match['write']);

		// The session user is snapshotted at the transition boundary and the move
		// is named for the listeners and the audit trail, so a reopen is recorded
		// as a reopen; on the system path the save skips RBAC and the
		// organisation filter.
		$saved = $this->save->save(request: $request, objectData: $objectData);

		($this->announce)($saved, new TransitionMove(action: $request->action, from: $from, to: (string)($objectData[$field] ?? '')));

		return $saved;
	}//end saveMatch()

	/**
	 * The current graph candidate whose published action is the requested one.
	 *
	 * Re-runs the SAME derivation as `TransitionEngine::availableActions()`. An action that is
	 * not offered takes no payload either: an undeclared key is answered as
	 * before, ahead of the refusal.
	 *
	 * @param TransitionRequest   $request The requested action, its payload and the object.
	 * @param LifecycleGraphBlock $graph   The `graph` block and the lifecycle field it drives.
	 *
	 * @return array<string, mixed> The matching candidate (`published`, `form`, `write`).
	 *
	 * @throws RuntimeException When the action is not a current candidate.
	 * @throws InvalidTransitionInputException When `$data` holds a key no form names.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function offeredCandidate(TransitionRequest $request, LifecycleGraphBlock $graph): array {
		$candidates = $this->candidates->candidates(object: $request->object, graph: $graph);
		foreach ($candidates as $candidate) {
			if ($candidate['published']['action'] === $request->action) {
				return $candidate;
			}
		}

		$this->inputs->accept(inputs: [], submission: new TransitionSubmission(action: $request->action, data: $request->data));
		throw new RuntimeException(
			sprintf('Transition "%s" is not allowed from the current state.', $request->action)
		);
	}//end offeredCandidate()
}//end class
