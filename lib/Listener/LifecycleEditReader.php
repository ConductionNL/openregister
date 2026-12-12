<?php

/**
 * Reads what the save-path lifecycle listeners judge out of an object and its schema.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener;

use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Lifecycle\LifecycleEdgeResolver;
use OCA\OpenRegister\Service\Lifecycle\LifecycleTransitionResolverInterface;
use OCA\OpenRegister\Service\Lifecycle\StateMove;
use OCA\OpenRegister\Service\Lifecycle\TransitionMove;
use OCA\OpenRegister\Service\Lifecycle\SchemaReading;

/**
 * Finds an object's lifecycle declaration, and the transition an update amounts to.
 *
 * The schema is read without the tenant filter.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
class LifecycleEditReader {
	/**
	 * Constructor.
	 *
	 * @param SchemaReading                        $schemas            Schema lookup mapper and the logger for failed lookups.
	 * @param LifecycleTransitionResolverInterface $transitionResolver Decides which declared transition an edit is.
	 * @param LifecycleEdgeResolver|null           $edgeResolver       Reads an edges lifecycle's transitions off the
	 *                                                                 object's definition; without it an edges
	 *                                                                 lifecycle refuses every move.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function __construct(
		private readonly SchemaReading $schemas,
		private readonly LifecycleTransitionResolverInterface $transitionResolver,
		private readonly ?LifecycleEdgeResolver $edgeResolver=null,
	) {
	}//end __construct()

	/**
	 * The update of an object that declares a lifecycle, or null when there is nothing to judge.
	 *
	 * @param ObjectUpdatingEvent $event The update.
	 * @param string              $logAs Who to name in the warning of a failed lookup; empty keeps it silent.
	 *
	 * @return LifecycleEdit|null
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function editOf(ObjectUpdatingEvent $event, string $logAs = ''): ?LifecycleEdit {
		$stored = $event->getOldObject();
		if ($stored === null) {
			return null;
		}

		$declaration = $this->declarationOf(object: $event->getNewObject(), logAs: $logAs);
		if ($declaration === null) {
			return null;
		}

		return new LifecycleEdit(event: $event, stored: $stored, declaration: $declaration);
	}//end editOf()

	/**
	 * The lifecycle an object's schema declares, or null when it has none or the schema cannot be read.
	 *
	 * @param ObjectEntity $object The object.
	 * @param string       $logAs  Who to name in the warning of a failed lookup; empty keeps it silent.
	 *
	 * @return LifecycleDeclaration|null
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function declarationOf(ObjectEntity $object, string $logAs = ''): ?LifecycleDeclaration {
		$schema = $this->schemaOf(object: $object, logAs: $logAs);
		if ($schema === null) {
			return null;
		}

		$config = ($schema->getConfiguration() ?? []);
		$annotation = ($config['x-openregister-lifecycle'] ?? null);
		if (is_array($annotation) === false) {
			return null;
		}

		$edges = self::edgesOf(annotation: $annotation);
		if ($edges !== []) {
			return $this->edgesDeclaration(schema: $schema, annotation: $annotation, edges: $edges, object: $object);
		}

		return new LifecycleDeclaration(schema: $schema, annotation: $annotation);
	}//end declarationOf()

	/**
	 * The `edges` block of a lifecycle annotation, empty when it has none.
	 *
	 * @param array<string, mixed> $annotation The lifecycle block.
	 *
	 * @return array<array-key, mixed>
	 */
	private static function edgesOf(array $annotation): array {
		$edges = ($annotation['edges'] ?? null);
		if (is_array($edges) === false) {
			return [];
		}

		return $edges;
	}//end edgesOf()

	/**
	 * An edges-mode declaration: the object's definition's edges stand in for `transitions`.
	 *
	 * Without a resolver (a caller that built this reader by hand) the edges
	 * cannot be read, and that refuses like a missing definition: an edges
	 * lifecycle never falls open.
	 *
	 * @param Schema               $schema     The schema.
	 * @param array<string, mixed> $annotation Its lifecycle block.
	 * @param array<string, mixed> $edges      The `edges` block.
	 * @param ObjectEntity         $object     The object whose definition is read.
	 *
	 * @return LifecycleDeclaration
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function edgesDeclaration(Schema $schema, array $annotation, array $edges, ObjectEntity $object): LifecycleDeclaration {
		$resolved = ['transitions' => [], 'refusal' => LifecycleEdgeResolver::NO_DEFINITION];
		if ($this->edgeResolver !== null) {
			$resolved = $this->edgeResolver->transitionsFor(object: $object, edges: $edges);
		}

		$annotation['transitions'] = $resolved['transitions'];

		return new LifecycleDeclaration(schema: $schema, annotation: $annotation, edgesRefusal: $resolved['refusal']);
	}//end edgesDeclaration()

	/**
	 * The declared transition this edit is, or null when none allows it.
	 *
	 * @param LifecycleEdit $edit An edit that changes the state to a text value.
	 *
	 * @return LifecycleAttempt|null
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function attemptOf(LifecycleEdit $edit): ?LifecycleAttempt {
		$matched = $this->transitionResolver->resolve(
			transitions: $edit->declaration->transitions(),
			move: new StateMove(uuid: $edit->uuid(), from: $edit->getFromState(), to: $edit->getToState())
		);
		if ($matched === null) {
			return null;
		}

		return new LifecycleAttempt(edit: $edit, action: $matched[0], spec: $matched[1]);
	}//end attemptOf()

	/**
	 * The declared transition a committed plain save moved the object along, or null.
	 *
	 * Null when the save did not change the lifecycle field to a text value,
	 * when the engine named the move (it announces its own), when it was the
	 * system writing declared state, or when no declared transition matches.
	 * The match is the one the save path judged the move by.
	 *
	 * @param ObjectEntity      $saved  The object as stored now.
	 * @param ObjectEntity|null $stored The object as it was before the save.
	 *
	 * @return TransitionMove|null
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function committedMoveOf(ObjectEntity $saved, ?ObjectEntity $stored): ?TransitionMove {
		if ($stored === null) {
			return null;
		}

		$move = $this->uncommandedStateChangeOf(saved: $saved, stored: $stored);
		if ($move === null) {
			return null;
		}

		return $this->matchedMove(move: $move);
	}//end committedMoveOf()

	/**
	 * The declared transition that explains a state change, as a move, or null when none does.
	 *
	 * @param array{move: StateMove, transitions: array<array-key, mixed>} $move The state change.
	 *
	 * @return TransitionMove|null
	 */
	private function matchedMove(array $move): ?TransitionMove {
		$matched = $this->transitionResolver->resolve(transitions: $move['transitions'], move: $move['move']);
		if ($matched === null) {
			return null;
		}

		return new TransitionMove(action: $matched[0], from: $move['move']->from, to: $move['move']->to);
	}//end matchedMove()

	/**
	 * The state change of a save that neither the engine named nor the system wrote as declared state, or null.
	 *
	 * @param ObjectEntity $saved  The object as stored now.
	 * @param ObjectEntity $stored The object as it was before the save.
	 *
	 * @return array{move: StateMove, transitions: array<array-key, mixed>}|null
	 */
	private function uncommandedStateChangeOf(ObjectEntity $saved, ObjectEntity $stored): ?array {
		$move = $this->stateChangeOf(saved: $saved, stored: $stored);
		if ($move === null || $this->engineOrSystemWrites(uuid: $move['move']->uuid) === true) {
			return null;
		}

		return $move;
	}//end uncommandedStateChangeOf()

	/**
	 * The change of a declared lifecycle field to a text value, with the transitions that could explain it.
	 *
	 * @param ObjectEntity $saved  The object as stored now.
	 * @param ObjectEntity $stored The object as it was before the save.
	 *
	 * @return array{move: StateMove, transitions: array<array-key, mixed>}|null
	 */
	private function stateChangeOf(ObjectEntity $saved, ObjectEntity $stored): ?array {
		$declaration = $this->transitionsDeclarationOf(object: $saved);
		if ($declaration === null) {
			return null;
		}

		$field  = $declaration->field();
		$from   = self::fieldOf(object: $stored, field: $field);
		$target = self::fieldOf(object: $saved, field: $field);
		if (self::isTextMove(from: $from, target: $target) === false) {
			return null;
		}

		return [
			'move' => new StateMove(uuid: (string)$saved->getUuid(), from: $from, to: $target),
			'transitions' => (array)$declaration->transitions(),
		];
	}//end stateChangeOf()

	/**
	 * The object's lifecycle declaration when it has readable transitions, else null.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return LifecycleDeclaration|null
	 */
	private function transitionsDeclarationOf(ObjectEntity $object): ?LifecycleDeclaration {
		$declaration = $this->declarationOf(object: $object);
		if ($declaration === null || $declaration->edgesRefusal !== null || $declaration->hasTransitions() === false) {
			return null;
		}

		return $declaration;
	}//end transitionsDeclarationOf()

	/**
	 * One field of an object's data, null when it is absent.
	 *
	 * @param ObjectEntity $object The object.
	 * @param string       $field  The field.
	 *
	 * @return mixed
	 */
	private static function fieldOf(ObjectEntity $object, string $field): mixed {
		return ($object->getObject()[$field] ?? null);
	}//end fieldOf()

	/**
	 * Whether two field values are a change from one text value to another, non-empty one.
	 *
	 * @param mixed $from   The value before.
	 * @param mixed $target The value after.
	 *
	 * @return bool
	 *
	 * @phpstan-assert-if-true string $from
	 * @phpstan-assert-if-true non-empty-string $target
	 */
	private static function isTextMove(mixed $from, mixed $target): bool {
		return is_string($from) === true && is_string($target) === true && $target !== '' && $from !== $target;
	}//end isTextMove()

	/**
	 * Whether the write in flight is the engine's named move or the system writing declared state.
	 *
	 * @param string $uuid The object's uuid.
	 *
	 * @return bool
	 */
	private function engineOrSystemWrites(string $uuid): bool {
		return $this->transitionResolver->namesTransition(uuid: $uuid) === true
			|| $this->transitionResolver->writesDeclaredState(uuid: $uuid) === true;
	}//end engineOrSystemWrites()

	/**
	 * Whether this edit is the in-flight write of declared state (a seed or example-set refresh).
	 *
	 * @param LifecycleEdit $edit The edit.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-refresh-writes-declared-state-as-the-system
	 */
	public function writesDeclaredState(LifecycleEdit $edit): bool {
		return $this->transitionResolver->writesDeclaredState(uuid: $edit->uuid());
	}//end writesDeclaredState()

	/**
	 * Whether this edit is a transition the engine names, a self-transition included.
	 *
	 * @param LifecycleEdit $edit The edit.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function namesTransition(LifecycleEdit $edit): bool {
		return $this->transitionResolver->namesTransition(uuid: $edit->uuid());
	}//end namesTransition()

	/**
	 * Whether this edit is a move off the declared transitions an app asked for.
	 *
	 * @param LifecycleEdit $edit The edit.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function movesOffTheEdges(LifecycleEdit $edit): bool {
		return $this->transitionResolver->movesOffTheEdges(uuid: $edit->uuid());
	}//end movesOffTheEdges()

	/**
	 * Look up the schema an object references, or null on failure.
	 *
	 * @param ObjectEntity $object The object.
	 * @param string       $logAs  Who to name in the warning of a failed lookup; empty keeps it silent.
	 *
	 * @return Schema|null
	 */
	private function schemaOf(ObjectEntity $object, string $logAs): ?Schema {
		$schemaRef = $object->getSchema();
		if ($schemaRef === null || $schemaRef === '') {
			return null;
		}

		return $this->find(schemaRef: $schemaRef, logAs: $logAs);
	}//end schemaOf()

	/**
	 * Read a schema across tenants, or null when that fails.
	 *
	 * @param string $schemaRef The object's schema reference.
	 * @param string $logAs     Who to name in the warning of a failed lookup; empty keeps it silent.
	 *
	 * @return Schema|null
	 */
	private function find(string $schemaRef, string $logAs): ?Schema {
		try {
			return $this->schemas->schemaMapper->find($schemaRef, _multitenancy: false);
		} catch (\Throwable $e) {
			if ($logAs !== '') {
				$this->schemas->logger->warning(sprintf('%s could not load schema "%s": %s', $logAs, $schemaRef, $e->getMessage()));
			}

			return null;
		}
	}//end find()
}//end class
