<?php

/**
 * LifecycleOffEdgeMove: an audited move of an object to a known state its transitions do not reach.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Lifecycle;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Exception\LifecycleOffEdgeRefusedException;
use OCA\OpenRegister\Kernel\Contracts\Processes\LifecycleOffEdgeMoveInterface;
use OCA\OpenRegister\Kernel\Contracts\StringTypedValuesRestorerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\SaveActor;

/**
 * Moves an object to a state its lifecycle knows, off the declared transitions, as the system for an app.
 *
 * The checks (D-2): the schema declares a lifecycle; the state is not empty,
 * not the current one, and known (a constant `initial`, every `from` and `to`
 * of the transitions, in edges mode the object's resolved edges, and the keys
 * of a `states` block); the app and the reason are not empty. Then only the
 * lifecycle field is saved inside the off-edge mark and the system mark, both
 * released in a `finally`. No guard, action or ObjectTransitionedEvent runs.
 *
 * 🔴 NOT REACHABLE FROM THE HTTP API. No controller calls it; an app calls it
 * after its own code checked the caller.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class LifecycleOffEdgeMove implements LifecycleOffEdgeMoveInterface {

	/**
	 * Reads the object, its lifecycle and the states it knows.
	 *
	 * @var LifecycleOffEdgeSubject
	 */
	private readonly LifecycleOffEdgeSubject $subject;

	/**
	 * The object service and the schema catalog.
	 *
	 * @var TransitionSubjects
	 */
	private readonly TransitionSubjects $subjects;

	/**
	 * The write boundary (system mark) and the edges resolver.
	 *
	 * @var TransitionDispatch
	 */
	private readonly TransitionDispatch $dispatch;

	/**
	 * The session (acting user) and the logger.
	 *
	 * @var TransitionPlatform
	 */
	private readonly TransitionPlatform $platform;

	/**
	 * Puts string-typed JSON values back as text before the save; null leaves them decoded.
	 *
	 * @var StringTypedValuesRestorerInterface|null
	 */
	private readonly ?StringTypedValuesRestorerInterface $stringTypes;

	/**
	 * Constructor.
	 *
	 * Takes the transition engine's own service bundle. Its access guard is not
	 * used: a move off the transitions runs no guard (see the class comment).
	 *
	 * @param TransitionEngineServices $services The subjects, the dispatch, the platform and the string-type restorer.
	 * @param LifecycleOffEdgeMarks    $marks    The moves off the transitions in flight; the container shares one.
	 */
	public function __construct(
		TransitionEngineServices $services,
		private readonly LifecycleOffEdgeMarks $marks,
	) {
		$this->subjects    = $services->subjects;
		$this->dispatch    = $services->dispatch;
		$this->platform    = $services->platform;
		$this->stringTypes = $services->stringTypes;
		$this->subject     = new LifecycleOffEdgeSubject(subjects: $this->subjects, edgeResolver: $this->dispatch->edgeResolver);
	}//end __construct()

	/**
	 * Move an object to a known state without judging the move against its transitions.
	 *
	 * @param string $objectId Object id, uuid or slug.
	 * @param string $toState  The state to move to.
	 * @param string $app      The id of the app that checked the caller.
	 * @param string $reason   Why the object is moved, for the audit row.
	 *
	 * @return ObjectEntity The saved object.
	 *
	 * @throws LifecycleOffEdgeRefusedException When the move is refused (D-2).
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	#[\Override]
	public function moveOffTheEdges(string $objectId, string $toState, string $app, string $reason): ObjectEntity {
		return $this->moveOffTheEdgesWith(objectId: $objectId, move: ['toState' => $toState, 'app' => $app, 'reason' => $reason]);
	}//end moveOffTheEdges()

	/**
	 * Move an object to a known state together with the fields that change with it.
	 *
	 * @param string $objectId Object id, uuid or slug.
	 * @param array  $move     `toState`, `app`, `reason` and, optionally, `with`: the fields that change with the state.
	 *
	 * @return ObjectEntity The saved object.
	 *
	 * @throws LifecycleOffEdgeRefusedException When the object has no lifecycle, the state is unknown or current,
	 *                                          or the app or reason is empty.
	 *
	 * @spec openspec/changes/lifecycle-import-moves-with-its-fields/specs/object-lifecycle/spec.md
	 */
	#[\Override]
	public function moveOffTheEdgesWith(string $objectId, array $move): ObjectEntity {
		$app     = trim((string)($move['app'] ?? ''));
		$reason  = trim((string)($move['reason'] ?? ''));
		$toState = trim((string)($move['toState'] ?? ''));
		if ($app === '' || $reason === '') {
			throw new LifecycleOffEdgeRefusedException(reason: 'a move off the transitions must name the app and the reason.');
		}

		$subject = $this->subject->read(objectId: $objectId);
		$subject['object'] = $this->withFields(object: $subject['object'], with: (array)($move['with'] ?? []));
		[$data, $current] = $this->movedData(subject: $subject, toState: $toState);

		return $this->writeOffEdge(
			object: $subject['object'],
			move: ['app' => $app, 'reason' => $reason, 'from' => $current, 'to' => $toState, 'data' => $data]
		);
	}//end moveOffTheEdgesWith()

	/**
	 * The object as it will be: the fields that change with the state laid over the stored ones.
	 *
	 * The stored object is left as it was; the lifecycle is read from, and the move saves, a copy.
	 *
	 * @param ObjectEntity         $object The stored object.
	 * @param array<string, mixed> $with   The fields that change with the state.
	 *
	 * @return ObjectEntity The object to judge and save.
	 */
	private function withFields(ObjectEntity $object, array $with): ObjectEntity {
		if ($with === []) {
			return $object;
		}

		$moved = clone $object;
		$moved->setObject(array_replace($object->getObject(), $with));

		return $moved;
	}//end withFields()

	/**
	 * The object's data with the lifecycle field set to the target state, after the target is checked.
	 *
	 * @param array<string, mixed> $subject The object, its lifecycle annotation and its schema properties.
	 * @param string               $toState The state asked for.
	 *
	 * @return array{0: array<string, mixed>, 1: string} The data to save and the state the object is in now.
	 *
	 * @throws LifecycleOffEdgeRefusedException When the target is unknown or the current state.
	 */
	private function movedData(array $subject, string $toState): array {
		$object     = $subject['object'];
		$annotation = $subject['annotation'];
		$field      = (string)($annotation['field'] ?? 'status');
		$data       = ($object->getObject() ?? []);
		$current    = (string)($data[$field] ?? '');

		$this->checkTarget(toState: $toState, current: $current, known: $this->subject->knownStates(annotation: $annotation, object: $object));

		$data[$field] = $toState;

		return [$this->withStringTypesRestored(properties: $subject['properties'], data: $data, field: $field), $current];
	}//end movedData()

	/**
	 * Log the move and save it as the system, with the off-edge mark held during the write.
	 *
	 * @param ObjectEntity         $object The object.
	 * @param array<string, mixed> $move   The app, reason, from and to states, and the data to save.
	 *
	 * @return ObjectEntity The saved object.
	 */
	private function writeOffEdge(ObjectEntity $object, array $move): ObjectEntity {
		$uuid = (string)$object->getUuid();
		$app  = $move['app'];
		$this->logMove(uuid: $uuid, move: $move);

		$this->marks->enter(uuid: $uuid, app: $app, reason: $move['reason']);
		try {
			return $this->dispatch->writeBoundary->runningAsSystem(
				approval: new SystemApproval(app: $app, uuid: $uuid),
				write: fn (): ObjectEntity => $this->save(object: $object, data: $move['data'])
			);
		} finally {
			$this->marks->leave(uuid: $uuid);
		}
	}//end writeOffEdge()

	/**
	 * Log a move off the declared transitions, naming the app it was made for.
	 *
	 * @param string               $uuid The object's uuid.
	 * @param array<string, mixed> $move The app, reason, from and to states.
	 *
	 * @return void
	 */
	private function logMove(string $uuid, array $move): void {
		$this->platform->logger->info(
			'[LifecycleOffEdgeMove] Object moved off its declared transitions on behalf of an app.',
			[
				'app' => 'openregister',
				'onBehalfOfApp' => $move['app'],
				'uuid' => $uuid,
				'from' => $move['from'],
				'to' => $move['to'],
				'reason' => $move['reason'],
			]
		);
	}//end logMove()

	/**
	 * Refuse an empty, current or unknown target state.
	 *
	 * @param string             $toState The state asked for.
	 * @param string             $current The object's state now.
	 * @param array<string, int> $known   The states the lifecycle knows, as keys.
	 *
	 * @return void
	 *
	 * @throws LifecycleOffEdgeRefusedException When the state may not be moved to.
	 */
	private function checkTarget(string $toState, string $current, array $known): void {
		if ($toState === '') {
			throw new LifecycleOffEdgeRefusedException(reason: 'no state was given.');
		}

		if ($toState === $current) {
			throw new LifecycleOffEdgeRefusedException(reason: sprintf('the object is already in state "%s".', $toState));
		}

		if (isset($known[$toState]) === false) {
			throw new LifecycleOffEdgeRefusedException(reason: sprintf('"%s" is not a state this lifecycle knows.', $toState));
		}
	}//end checkTarget()

	/**
	 * String-typed values the read decoded, put back as text; the lifecycle field is left as set.
	 *
	 * @param array<string, mixed> $properties The schema's properties.
	 * @param array<string, mixed> $data       The data about to be saved.
	 * @param string               $field      The lifecycle field.
	 *
	 * @return array<string, mixed> The data to save.
	 */
	private function withStringTypesRestored(array $properties, array $data, string $field): array {
		if ($this->stringTypes === null) {
			return $data;
		}

		return $this->stringTypes->restoreStringTypedValues(
			data: $data,
			properties: array_diff_key($properties, [$field => true])
		);
	}//end withStringTypesRestored()

	/**
	 * Save the object as the system.
	 *
	 * @param ObjectEntity         $object The object as read.
	 * @param array<string, mixed> $data   The data with the new state.
	 *
	 * @return ObjectEntity The saved object.
	 */
	private function save(ObjectEntity $object, array $data): ObjectEntity {
		return $this->subjects->objectService->saveObject(
			object: $data,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: $object->getRegister(), schema: $object->getSchema()),
				uuid: $object->getUuid(),
				actor: new SaveActor(currentUser: $this->platform->userSession->getUser())
			),
			_rbac: false,
			_multitenancy: false
		);
	}//end save()
}//end class
