<?php

/**
 * OpenRegister LifecycleProviderMode
 *
 * The provider mode of a lifecycle: the actions an app's provider offers,
 * published on the action contract, and the move it runs.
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
use OCA\OpenRegister\Exception\LifecycleProviderException;
use RuntimeException;

/**
 * A provider-mode lifecycle's action listing and its move.
 *
 * Moved out of TransitionEngine unchanged. The provider owns its state
 * machine and its write; this class asks it, publishes its answer on the
 * same contract as the static and graph modes, and announces the move.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class LifecycleProviderMode {

	/**
	 * Constructor.
	 *
	 * @param LifecycleProviderMove $move     Runs a provider-owned action and reads the object back.
	 * @param TransitionInputs      $inputs   Publishes each action's declared inputs.
	 * @param Closure               $announce Announces a committed move: fn(ObjectEntity, TransitionMove): void.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function __construct(
		private readonly LifecycleProviderMove $move,
		private readonly TransitionInputs $inputs,
		private readonly Closure $announce
	) {
	}//end __construct()

	/**
	 * Hand a provider-mode transition to the app that owns the state machine.
	 *
	 * THE PROVIDER PERFORMS THE WRITE. OpenRegister resolves the tag, hands
	 * over the object, the caller and the payload, and then re-reads. It does
	 * not mutate the lifecycle field itself and it does not call
	 * `saveObject()`. An app whose state machine is data owns more than the
	 * field the status lands in — dossiq's `StatusTransitionService::execute()`
	 * re-evaluates the transition's guards, takes an optimistic version lock,
	 * refuses a closing move that carries no result, writes the status record
	 * and dispatches the transition's side effects. A branch that took a new
	 * value back and saved it would strand every one of those.
	 *
	 * THE ACTION IS NOT RE-DERIVED HERE, deliberately. OpenRegister does not
	 * call `availableActions()` to check the posted action is one that was
	 * published: the provider re-validates with the same reader it answered
	 * the read with, so there is ONE authority. A check here would be a second
	 * derivation, and a second derivation is what eventually disagrees with
	 * the first. For the same reason `$data` is passed through untouched
	 * rather than allowlisted: the `inputs` a client was shown came from the
	 * provider, not from the schema, so the provider is the only thing that
	 * can say whether they were satisfied.
	 *
	 * NO WRITE-BOUNDARY DECLARATION, and not by omission. The static path
	 * calls {@see LifecycleWriteBoundary::declaringAction()} so the lifecycle
	 * listeners judge the named transition rather than the first one sharing
	 * its from/to pair. In provider mode there is no such name to look up: the
	 * annotation carries no `transitions` map, so the listeners have nothing
	 * to match and the declaration would tell them a name they cannot resolve.
	 * Worse, it would claim OpenRegister is applying a named transition to
	 * this uuid through its own save pipeline while in fact the app is writing
	 * — across several objects — and it would hold that claim open for the
	 * whole app call rather than around one save, which is precisely the
	 * widened frame `declaringAction()`'s `finally` exists to prevent. The
	 * enforcement the declaration supports has not been lost, it has moved:
	 * the provider re-validates the move itself. That is the difference from
	 * graph mode, which skips the declaration AND has nothing re-checking it,
	 * which is why graph mode is documented as unenforced and this is not.
	 *
	 * The automatic-transition boundary still frames the write: `transition()`
	 * wraps every mode in {@see LifecycleWriteBoundary::around()}, so a
	 * rule-driven move that follows from this one is still drained and still
	 * wins the entity that is answered.
	 *
	 * @param TransitionRun $run The object as it stood before the move, the action, the payload,
	 *                           the path (on the system path the re-read skips RBAC and the
	 *                           organisation filter) and the annotation naming the lifecycle
	 *                           field. The provider performs its own write and its own checks.
	 * @param string $tag The `provider` DI tag off the annotation.
	 *
	 * @return ObjectEntity The object re-read after the provider's write.
	 *
	 * @throws RuntimeException When the provider refuses the move.
	 * @throws LifecycleProviderException When the tag resolves to nothing, resolves to the wrong
	 *                          type, the provider fails unexpectedly, or the object cannot be
	 *                          re-read afterwards.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function apply(TransitionRun $run, string $tag): ObjectEntity {
		$request = $run->request;
		$from = $run->currentState();
		$report = $this->move->execute(tag: $tag, request: $request);
		$saved = $this->move->reRead(tag: $tag, request: $request);

		($this->announce)(
			$saved,
			new TransitionMove(
				action: $request->action,
				from: $from,
				to: self::targetState(report: $report, stored: (string)($saved->getObject()[$run->field()] ?? ''))
			)
		);

		return $saved;
	}//end apply()

	/**
	 * The state a provider moved the object into, for the transitioned event.
	 *
	 * The provider's report MAY name it as `to`, which is the only key
	 * OpenRegister reads off that array. When it does not — dossiq's own
	 * result shape is `status`/`statusRecord`/`dispatchedActions`/`version`,
	 * and returning it verbatim is the point of ignoring the rest — the value
	 * is read off the re-read object's lifecycle field, which is the stored
	 * truth and cannot disagree with what was persisted.
	 *
	 * @param array<string, mixed> $report What the provider answered.
	 * @param string $stored The lifecycle field's value on the object as re-read after the write.
	 *
	 * @return string The target state, empty when neither source names one.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private static function targetState(array $report, string $stored): string {
		$reported = trim((string)($report['to'] ?? ''));
		if ($reported !== '') {
			return $reported;
		}

		return $stored;
	}//end targetState()

	/**
	 * Ask the app for a provider-mode object's available actions.
	 *
	 * Provider mode exists for state machines whose shape is data rather than
	 * schema — a per-object workflow template, a per-case-type status list, a
	 * policy table an administrator edits. OpenRegister does not learn that
	 * model; it resolves the declared tag and asks, exactly as it already
	 * delegates guards and actions.
	 *
	 * Two failure modes are deliberately NOT collapsed into an empty list.
	 * An unresolved tag throws out of the registry, and a provider that
	 * throws while answering is wrapped here. Both reach the controller as
	 * `LifecycleProviderException`, which answers 502: an empty list is a
	 * legitimate answer ("this object offers no moves"), so a silent failure
	 * would be indistinguishable from one and would render as a dead
	 * timeline the client believes is correct.
	 *
	 * @param ObjectEntity $object The object whose actions are being listed.
	 * @param string $tag The `provider` DI tag off the annotation.
	 *
	 * @return list<array{action:string,to:string,requires:?string,description:?string,inputs:list<array{field:string,required:bool,label?:string,options?:list<array{value:string,label:string}>}>,label?:string,blocked?:bool}>
	 *
	 * @throws LifecycleProviderException When the tag resolves to nothing, resolves to the
	 *                          wrong type, or the provider throws while answering.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function actions(ObjectEntity $object, string $tag): array {
		$entries = $this->move->listActions(object: $object, tag: $tag);

		return $this->publish(entries: $entries);
	}//end actions()

	/**
	 * Normalise a provider's answer onto the published action contract.
	 *
	 * `inputs` runs through the SAME {@see TransitionInputs::publish()} the static and
	 * graph modes use, so the contract a client reads cannot drift per mode
	 * and a malformed entry is dropped rather than published. An entry that
	 * names no action is skipped, mirroring how a malformed static transition
	 * spec is skipped rather than published half-formed. `label` and
	 * `blocked` are carried through only when the provider set them, so the
	 * response shape of a provider that does not use them is byte-identical
	 * to a static one.
	 *
	 * @param array<int|string, mixed> $entries Whatever the provider returned.
	 *
	 * @return list<array{action:string,to:string,requires:?string,description:?string,inputs:list<array{field:string,required:bool,label?:string,options?:list<array{value:string,label:string}>}>,label?:string,blocked?:bool}>
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function publish(array $entries): array {
		$published = [];
		foreach ($entries as $entry) {
			if (is_array($entry) === false) {
				continue;
			}

			$item = $this->publishedAction(entry: $entry);
			if ($item !== null) {
				$published[] = $item;
			}
		}

		return $published;
	}//end publish()

	/**
	 * One provider entry on the published action contract, or null when it names no action.
	 *
	 * @param array<string, mixed> $entry The provider's entry.
	 *
	 * @return array<string, mixed>|null The published action.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function publishedAction(array $entry): array|null {
		$action = (string)($entry['action'] ?? '');
		if ($action === '') {
			return null;
		}

		$item = [
			'action' => $action,
			'to' => (string)($entry['to'] ?? ''),
			'requires' => self::optionalString(entry: $entry, key: 'requires'),
			'description' => self::optionalString(entry: $entry, key: 'description'),
			'inputs' => $this->inputs->publish(inputs: (array)($entry['inputs'] ?? [])),
		];

		return self::withMarks(entry: $entry, item: $item);
	}//end publishedAction()

	/**
	 * An entry's value under a key as a string, or null when it is not set.
	 *
	 * @param array<string, mixed> $entry The provider's entry.
	 * @param string               $key   The key.
	 *
	 * @return string|null The value.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private static function optionalString(array $entry, string $key): string|null {
		if (isset($entry[$key]) === true) {
			return (string)$entry[$key];
		}

		return null;
	}//end optionalString()

	/**
	 * Carry `label` and `blocked` through, only when the provider set them.
	 *
	 * @param array<string, mixed> $entry The provider's entry.
	 * @param array<string, mixed> $item  The published action so far.
	 *
	 * @return array<string, mixed> The published action.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private static function withMarks(array $entry, array $item): array {
		if (isset($entry['label']) === true) {
			$item['label'] = (string)$entry['label'];
		}

		if (isset($entry['blocked']) === true) {
			$item['blocked'] = (bool)$entry['blocked'];
		}

		return $item;
	}//end withMarks()
}//end class
