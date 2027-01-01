<?php

/**
 * OpenRegister LifecycleActionListing
 *
 * The read side of a lifecycle: the actions it offers an object, and the object's schema and lifecycle annotation.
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

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Exception\NotAuthorizedException;

/**
 * Lists the actions an object's lifecycle offers, and reads the schema and lifecycle annotation both sides share.
 *
 * TransitionEngine::availableActions() answers through it, and the apply side reads the schema and the annotation
 * through the same two methods, so the listing and a move always agree on the lifecycle they read.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class LifecycleActionListing {

	/**
	 * Resolves the object's schema.
	 *
	 * @var SchemaMapperInterface
	 */
	private readonly SchemaMapperInterface $schemaMapper;

	/**
	 * The edges mode: transitions read off the object's definition, and their verdicts.
	 *
	 * @var LifecycleEdgeMode
	 */
	private readonly LifecycleEdgeMode $edges;

	/**
	 * Constructor.
	 *
	 * @param TransitionEngineServices $services The schema catalog, the edge resolver and verdicts, and the session.
	 * @param TransitionEngineParts    $parts      The subject lookup, the permission ask, the inputs and the modes.
	 * @param LifecycleStaticMode      $staticMode The static mode, shared with the apply side.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function __construct(
		TransitionEngineServices $services,
		private readonly TransitionEngineParts $parts,
		private readonly LifecycleStaticMode $staticMode
	) {
		$dispatch           = $services->dispatch;
		$this->schemaMapper = $services->subjects->catalog->schemas();
		$this->edges        = new LifecycleEdgeMode(
			resolver: $dispatch->edgeResolver,
			verdicts: $dispatch->edgeVerdicts,
			userSession: $services->platform->userSession,
			inputs: $parts->inputs
		);
	}//end __construct()

	/**
	 * The actions the object's lifecycle offers from its current state, for a caller who may read the object.
	 *
	 * Static `transitions` win; otherwise `provider` before `graph`. Every entry carries its declared inputs.
	 *
	 * @param string $objectId Object id/uuid/slug.
	 *
	 * @return list<array<string, mixed>> The available actions; empty without a schema or a lifecycle.
	 *
	 * @throws NotAuthorizedException When the caller may not read the object.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-the-available-actions-response-must-publish-each-actions-declared-inputs
	 */
	public function actions(string $objectId): array {
		$object = $this->parts->subjects->find(objectId: $objectId);

		$schema = $this->schemaOf(object: $object);
		if ($schema === null) {
			return [];
		}

		// Only callers with `read` permission on the object can enumerate
		// available actions — the response would otherwise leak the
		// object's current lifecycle state to anyone who could guess the id.
		$this->assertMayReadActions(schema: $schema, object: $object, objectId: $objectId);

		$annotation = $this->annotationFor(schema: $schema, object: $object);
		if ($annotation === null) {
			return [];
		}

		return $this->actionsFromAnnotation(annotation: $annotation, object: $object, schema: $schema);
	}//end actions()

	/**
	 * The actions a lifecycle annotation offers on an object the caller may read.
	 *
	 * @param array<string, mixed> $annotation The schema's lifecycle annotation.
	 * @param ObjectEntity         $object     The object the actions are asked for.
	 * @param Schema               $schema     The object's schema, which a move's `authorization` list is checked under.
	 *
	 * @return list<array<string, mixed>> The actions, in the shape availableActions() returns.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function actionsFromAnnotation(array $annotation, ObjectEntity $object, Schema $schema): array {
		$transitions = (array)($annotation['transitions'] ?? []);

		// Static transitions take precedence. When no non-empty static map is
		// declared, fall through to the delegating modes in declaration order:
		// `provider` (the app answers) before `graph` (FK-scoped siblings at
		// runtime). Mode selection & precedence: a schema that declares a
		// static map keeps it, whatever else it says, so an annotation that
		// grows a second mode never silently loses the transitions it had.
		if ($transitions === []) {
			$delegated = $this->delegatedActions(annotation: $annotation, object: $object);
			if ($delegated !== null) {
				return $delegated;
			}
		}

		return $this->staticActions(annotation: $annotation, object: $object, schema: $schema);
	}//end actionsFromAnnotation()

	/**
	 * The actions the annotation's static `transitions` map offers from the object's current state.
	 *
	 * @param array<string, mixed> $annotation The schema's lifecycle annotation.
	 * @param ObjectEntity         $object     The object the actions are asked for.
	 * @param Schema               $schema     The object's schema, which a move's `authorization` list is checked under.
	 *
	 * @return list<array<string, mixed>> The actions, in the shape availableActions() returns.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function staticActions(array $annotation, ObjectEntity $object, Schema $schema): array {
		$field = (string)($annotation['field'] ?? ($annotation['property'] ?? ''));
		$data = $object->getObject();
		$available = $this->staticMode->actions(
			transitions: $this->movesTheCallerMayMake(transitions: (array)($annotation['transitions'] ?? []), schema: $schema),
			current: (string)($data[$field] ?? '')
		);

		return $this->edges->withVerdicts(annotation: $annotation, available: $available, object: $data);
	}//end staticActions()

	/**
	 * The static transitions without the moves whose `authorization` list the caller does not satisfy.
	 *
	 * @param array<array-key, mixed> $transitions The annotation's static `transitions` map.
	 * @param Schema                  $schema      The schema the transitions belong to.
	 *
	 * @return array<array-key, mixed> The map, keeping only the moves the caller may make.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-declarative-per-transition-authorization-gate
	 */
	private function movesTheCallerMayMake(array $transitions, Schema $schema): array {
		return array_filter(
			$transitions,
			fn (mixed $spec): bool => is_array($spec) === false || $this->parts->permission->mayMove(spec: $spec, schema: $schema)
		);
	}//end movesTheCallerMayMake()

	/**
	 * Refuse a caller without `read` permission on the object.
	 *
	 * The actions response would otherwise leak the object's current
	 * lifecycle state to anyone who could guess the id.
	 *
	 * @param Schema       $schema   The object's schema.
	 * @param ObjectEntity $object   The object.
	 * @param string       $objectId The id the caller asked for, as named in the refusal.
	 *
	 * @return void
	 *
	 * @throws NotAuthorizedException When the session user may not read the object.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function assertMayReadActions(Schema $schema, ObjectEntity $object, string $objectId): void {
		if ($this->mayReadActions(schema: $schema, object: $object) === false) {
			throw new NotAuthorizedException(
				message: sprintf(
					'You do not have permission to read object "%s".',
					$objectId
				)
			);
		}
	}//end assertMayReadActions()


	/**
	 * Whether the session user may read the object (RBAC), and so enumerate its actions.
	 *
	 * @param Schema       $schema The object's schema.
	 * @param ObjectEntity $object The object whose actions are listed.
	 *
	 * @return bool
	 */
	private function mayReadActions(Schema $schema, ObjectEntity $object): bool {
		return $this->parts->permission->may(schema: $schema, object: $object, action: 'read');
	}//end mayReadActions()

	/**
	 * The actions of a delegating mode: `provider` (the app answers) before
	 * `graph` (FK-scoped siblings at runtime). Null when neither is declared.
	 *
	 * @param array<string, mixed> $annotation The lifecycle annotation.
	 * @param ObjectEntity         $object     The object whose actions are listed.
	 *
	 * @return list<array<string, mixed>>|null
	 */
	private function delegatedActions(array $annotation, ObjectEntity $object): ?array {
		$provider = trim((string)($annotation['provider'] ?? ''));
		if ($provider !== '') {
			return $this->parts->providerMode->actions(object: $object, tag: $provider);
		}

		$graph = (array)($annotation['graph'] ?? []);
		if ($graph !== []) {
			$field = (string)($annotation['field'] ?? ($annotation['property'] ?? ''));
			return $this->parts->graphMode->actions(object: $object, graph: $graph, field: $field);
		}

		return null;
	}//end delegatedActions()


	/**
	 * Load the schema referenced by an object, returning null on failure.
	 *
	 * @param ObjectEntity $object The object whose schema should be resolved.
	 *
	 * @return Schema|null The resolved schema, or null when missing/unresolvable.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function schemaOf(ObjectEntity $object): ?Schema {
		$schemaRef = $object->getSchema();
		if ($schemaRef === null || $schemaRef === '') {
			return null;
		}

		try {
			return $this->schemaMapper->find($schemaRef, _multitenancy: false);
		} catch (\Throwable $e) {
			return null;
		}
	}//end schemaOf()

	/**
	 * The lifecycle annotation as it applies to one object.
	 *
	 * In edges mode the object's definition's edges stand in for `transitions`,
	 * so the named move and the available actions are the static path's own
	 * code. No definition, two, or no resolver leave `transitions` empty: no
	 * action is offered and a named move is "not declared". The listeners on
	 * the save path refuse the write with the specific code.
	 *
	 * @param Schema       $schema The object's schema.
	 * @param ObjectEntity $object The object.
	 *
	 * @return array<string, mixed>|null The annotation, or null when absent.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function annotationFor(Schema $schema, ObjectEntity $object): ?array {
		return $this->edges->annotationFor(annotation: $this->declared(schema: $schema), object: $object);
	}//end annotationFor()

	/**
	 * Pull the `x-openregister-lifecycle` annotation off a schema.
	 *
	 * @param Schema $schema The schema to inspect.
	 *
	 * @return array<string, mixed>|null The decoded annotation, or null when absent.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function declared(Schema $schema): ?array {
		$config = ($schema->getConfiguration() ?? []);
		$annotation = ($config['x-openregister-lifecycle'] ?? null);
		if (is_array($annotation) === true) {
			return $annotation;
		}

		return null;
	}//end declared()
}//end class
