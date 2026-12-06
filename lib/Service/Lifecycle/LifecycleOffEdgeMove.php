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
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\LifecycleOffEdgeRefusedException;
use OCA\OpenRegister\Exception\LifecycleSubjectNotFoundException;
use OCA\OpenRegister\Kernel\Contracts\Compliance\LifecycleOffEdgeMoveInterface;
use OCA\OpenRegister\Kernel\Contracts\StringTypedValuesRestorerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\SaveActor;
use OCA\OpenRegister\Service\WriteCause;
use OCP\AppFramework\Db\DoesNotExistException;
use Throwable;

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
	 * Constructor.
	 *
	 * @param TransitionSubjects                      $subjects    The object service and the schema catalog.
	 * @param TransitionDispatch                      $dispatch    The write boundary (system mark) and the edges resolver.
	 * @param TransitionPlatform                      $platform    The session (acting user) and the logger.
	 * @param LifecycleOffEdgeMarks                   $marks       The moves off the transitions in flight; the container shares one.
	 * @param StringTypedValuesRestorerInterface|null $stringTypes Puts string-typed JSON values back as text before the save.
	 */
	public function __construct(
		private readonly TransitionSubjects $subjects,
		private readonly TransitionDispatch $dispatch,
		private readonly TransitionPlatform $platform,
		private readonly LifecycleOffEdgeMarks $marks,
		private readonly ?StringTypedValuesRestorerInterface $stringTypes=null,
	) {
	}//end __construct()

	/**
	 * {@inheritDoc}
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function moveOffTheEdges(string $objectId, string $toState, string $app, string $reason): ObjectEntity {
		$app     = trim($app);
		$reason  = trim($reason);
		$toState = trim($toState);
		if ($app === '' || $reason === '') {
			throw new LifecycleOffEdgeRefusedException(reason: 'a move off the transitions must name the app and the reason.');
		}

		$object     = $this->findObject(objectId: $objectId);
		$schema     = $this->schemaOf(object: $object);
		$annotation = $this->annotationOf(schema: $schema);
		$field      = (string)($annotation['field'] ?? 'status');
		$data       = ($object->getObject() ?? []);
		$current    = (string)($data[$field] ?? '');

		$this->checkTarget(toState: $toState, current: $current, known: $this->knownStates(annotation: $annotation, object: $object));

		$data[$field] = $toState;
		$data         = $this->withStringTypesRestored(schema: $schema, data: $data, field: $field);
		$uuid         = (string)$object->getUuid();

		$this->platform->logger->info(
			'[LifecycleOffEdgeMove] Object moved off its declared transitions on behalf of an app.',
			['app' => 'openregister', 'onBehalfOfApp' => $app, 'uuid' => $uuid, 'from' => $current, 'to' => $toState, 'reason' => $reason]
		);

		$this->marks->enter(uuid: $uuid, app: $app, reason: $reason);
		try {
			return $this->dispatch->writeBoundary->runningAsSystem(
				approval: new SystemApproval(app: $app, uuid: $uuid),
				write: fn (): ObjectEntity => $this->save(object: $object, data: $data)
			);
		} finally {
			$this->marks->leave(uuid: $uuid);
		}
	}//end moveOffTheEdges()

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
	 * The states a lifecycle knows, for this object.
	 *
	 * @param array<string, mixed> $annotation The `x-openregister-lifecycle` block.
	 * @param ObjectEntity         $object     The object (edges resolve per object).
	 *
	 * @return array<string, int> State to 1.
	 */
	private function knownStates(array $annotation, ObjectEntity $object): array {
		$known   = [];
		$initial = ($annotation['initial'] ?? null);
		if (is_string($initial) === true && $initial !== '') {
			$known[$initial] = 1;
		}

		$states = ($annotation['states'] ?? null);
		if (is_array($states) === true) {
			foreach (array_keys($states) as $state) {
				$known[(string)$state] = 1;
			}
		}

		foreach ($this->transitionsOf(annotation: $annotation, object: $object) as $spec) {
			if (is_array($spec) === false) {
				continue;
			}

			foreach (array_merge((array)($spec['from'] ?? []), [($spec['to'] ?? '')]) as $state) {
				if (is_string($state) === true && $state !== '') {
					$known[$state] = 1;
				}
			}
		}

		return $known;
	}//end knownStates()

	/**
	 * The declared transitions, or in edges mode the object's resolved edges.
	 *
	 * @param array<string, mixed> $annotation The `x-openregister-lifecycle` block.
	 * @param ObjectEntity         $object     The object.
	 *
	 * @return array<string, mixed> Transition name to its spec.
	 */
	private function transitionsOf(array $annotation, ObjectEntity $object): array {
		$transitions = (array)($annotation['transitions'] ?? []);
		$edges       = ($annotation['edges'] ?? null);
		if (is_array($edges) === false || $edges === [] || $this->dispatch->edgeResolver === null) {
			return $transitions;
		}

		return array_merge(
			$transitions,
			$this->dispatch->edgeResolver->transitionsFor(object: $object, edges: $edges)['transitions']
		);
	}//end transitionsOf()

	/**
	 * Load the object as the system: the calling app checked the caller.
	 *
	 * @param string $objectId Object id, uuid or slug.
	 *
	 * @return ObjectEntity The object.
	 *
	 * @throws LifecycleSubjectNotFoundException When it does not exist.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) WriteCause::asLookup() is the ambient audit-cause frame; there is no instance to inject.
	 */
	private function findObject(string $objectId): ObjectEntity {
		$notFound = sprintf('Object "%s" not found.', $objectId);
		try {
			$object = WriteCause::asLookup(fn () => $this->subjects->objectService->find(id: $objectId, _rbac: false, _multitenancy: false));
		} catch (DoesNotExistException $e) {
			throw new LifecycleSubjectNotFoundException(message: $notFound, previous: $e);
		}

		if ($object instanceof ObjectEntity === false) {
			throw new LifecycleSubjectNotFoundException(message: $notFound);
		}

		return $object;
	}//end findObject()

	/**
	 * The object's schema.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return Schema The schema.
	 *
	 * @throws LifecycleOffEdgeRefusedException When it cannot be resolved.
	 */
	private function schemaOf(ObjectEntity $object): Schema {
		try {
			return $this->subjects->catalog->schemas()->find((string)$object->getSchema(), _multitenancy: false);
		} catch (Throwable) {
			throw new LifecycleOffEdgeRefusedException(reason: 'the object\'s schema could not be resolved.');
		}
	}//end schemaOf()

	/**
	 * The schema's lifecycle block.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return array<string, mixed> The block.
	 *
	 * @throws LifecycleOffEdgeRefusedException When the schema declares none.
	 */
	private function annotationOf(Schema $schema): array {
		$annotation = (($schema->getConfiguration() ?? [])['x-openregister-lifecycle'] ?? null);
		if (is_array($annotation) === false) {
			throw new LifecycleOffEdgeRefusedException(reason: 'the object\'s schema declares no lifecycle.');
		}

		return $annotation;
	}//end annotationOf()

	/**
	 * String-typed values the read decoded, put back as text; the lifecycle field is left as set.
	 *
	 * @param Schema               $schema The schema.
	 * @param array<string, mixed> $data   The data about to be saved.
	 * @param string               $field  The lifecycle field.
	 *
	 * @return array<string, mixed> The data to save.
	 */
	private function withStringTypesRestored(Schema $schema, array $data, string $field): array {
		if ($this->stringTypes === null) {
			return $data;
		}

		return $this->stringTypes->restoreStringTypedValues(
			data: $data,
			properties: array_diff_key(($schema->getProperties() ?? []), [$field => true])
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
