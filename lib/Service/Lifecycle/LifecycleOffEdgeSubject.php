<?php

/**
 * LifecycleOffEdgeSubject: the object a move off the transitions acts on, its lifecycle and its known states.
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
use OCA\OpenRegister\Exception\LifecycleSubjectNotFoundException;
use OCP\AppFramework\Db\DoesNotExistException;
use Throwable;

/**
 * Reads, as the system, what LifecycleOffEdgeMove checks a move against.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class LifecycleOffEdgeSubject {

	/**
	 * Constructor.
	 *
	 * @param TransitionSubjects         $subjects     The object service and the schema catalog.
	 * @param LifecycleEdgeResolver|null $edgeResolver Resolves an object's edges in edges mode.
	 */
	public function __construct(
		private readonly TransitionSubjects $subjects,
		private readonly ?LifecycleEdgeResolver $edgeResolver=null,
	) {
	}//end __construct()

	/**
	 * The object, its schema's lifecycle block and its schema's properties.
	 *
	 * @param string $objectId Object id, uuid or slug.
	 *
	 * @return array{object: ObjectEntity, annotation: array<string, mixed>, properties: array<string, mixed>}
	 *
	 * @throws LifecycleSubjectNotFoundException When the object does not exist.
	 * @throws LifecycleOffEdgeRefusedException  When its schema is unknown or declares no lifecycle.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function read(string $objectId): array {
		$object = $this->findObject(objectId: $objectId);
		try {
			$schema = $this->subjects->catalog->schemas()->find((string)$object->getSchema(), _multitenancy: false);
		} catch (Throwable) {
			throw new LifecycleOffEdgeRefusedException(reason: 'the object\'s schema could not be resolved.');
		}

		$annotation = (($schema->getConfiguration() ?? [])['x-openregister-lifecycle'] ?? null);
		if (is_array($annotation) === false) {
			throw new LifecycleOffEdgeRefusedException(reason: 'the object\'s schema declares no lifecycle.');
		}

		return ['object' => $object, 'annotation' => $annotation, 'properties' => ($schema->getProperties())];
	}//end read()

	/**
	 * The states a lifecycle knows, for this object.
	 *
	 * @param array<string, mixed> $annotation The `x-openregister-lifecycle` block.
	 * @param ObjectEntity         $object     The object (edges resolve per object).
	 *
	 * @return array<string, int> State to 1.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function knownStates(array $annotation, ObjectEntity $object): array {
		$known = self::declaredStates(annotation: $annotation);

		foreach ($this->transitionsOf(annotation: $annotation, object: $object) as $spec) {
			if (is_array($spec) === false) {
				continue;
			}

			foreach (self::statesOf(spec: $spec) as $state) {
				$known[$state] = 1;
			}
		}

		return $known;
	}//end knownStates()

	/**
	 * The states one transition names, as its from and to, that are non-empty strings.
	 *
	 * @param array<string, mixed> $spec The transition.
	 *
	 * @return array<int, string> The states.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private static function statesOf(array $spec): array {
		$states = array_merge((array)($spec['from'] ?? []), [($spec['to'] ?? '')]);

		return array_values(array_filter($states, static fn ($state): bool => is_string($state) === true && $state !== ''));
	}//end statesOf()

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
		if (is_array($edges) === false || $edges === [] || $this->edgeResolver === null) {
			return $transitions;
		}

		return array_merge(
			$transitions,
			$this->edgeResolver->transitionsFor(object: $object, edges: $edges)['transitions']
		);
	}//end transitionsOf()

	/**
	 * A constant `initial` and the keys of a `states` block.
	 *
	 * @param array<string, mixed> $annotation The `x-openregister-lifecycle` block.
	 *
	 * @return array<string, int> State to 1.
	 */
	private static function declaredStates(array $annotation): array {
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

		return $known;
	}//end declaredStates()

	/**
	 * Load the object as the system: the calling app checked the caller.
	 *
	 * @param string $objectId Object id, uuid or slug.
	 *
	 * @return ObjectEntity The object.
	 *
	 * @throws LifecycleSubjectNotFoundException When it does not exist.
	 */
	private function findObject(string $objectId): ObjectEntity {
		$notFound = sprintf('Object "%s" not found.', $objectId);
		try {
			$object = $this->subjects->objectService->find(id: $objectId, _rbac: false, _multitenancy: false);
		} catch (DoesNotExistException $e) {
			throw new LifecycleSubjectNotFoundException(message: $notFound, previous: $e);
		}

		if ($object instanceof ObjectEntity === false) {
			throw new LifecycleSubjectNotFoundException(message: $notFound);
		}

		return $object;
	}//end findObject()
}//end class
