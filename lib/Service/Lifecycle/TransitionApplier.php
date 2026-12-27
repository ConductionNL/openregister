<?php

/**
 * OpenRegister TransitionApplier
 *
 * Applies a named transition: resolves and clears its subject, picks the lifecycle mode, and saves the move.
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
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Kernel\Contracts\StringTypedValuesRestorerInterface;
use RuntimeException;

/**
 * The apply side of TransitionEngine, without the automatic-transition boundary the engine opens around it.
 *
 * It finds the object, refuses a caller without `update` permission (except on the system path, where the calling
 * app decided), requires a lifecycle annotation, and hands the move to the mode the annotation declares: a static
 * `transitions` map wins; otherwise `provider` before `graph`, the same order the action listing reads them.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class TransitionApplier {

	/**
	 * Runs a transition as the system on behalf of an app, and logs that it did.
	 *
	 * @var TransitionSystemRun
	 */
	private readonly TransitionSystemRun $systemRun;

	/**
	 * Puts decoded string-typed values back as text before the save.
	 *
	 * @var StringTypedValuesRestorerInterface|null
	 */
	private readonly ?StringTypedValuesRestorerInterface $stringTypes;

	/**
	 * Constructor.
	 *
	 * @param TransitionEngineServices $services      The engine's services: the write boundary, the logger, the
	 *                                                session and the string-type restorer.
	 * @param TransitionEngineParts    $parts         The subject lookup, the permission ask and the three modes.
	 * @param Closure                  $loadSchema    The object's schema, or null: fn(ObjectEntity): ?Schema.
	 * @param Closure                  $annotationFor The schema's lifecycle annotation for the object, or null:
	 *                                                fn(Schema, ObjectEntity): ?array.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function __construct(
		TransitionEngineServices $services,
		private readonly TransitionEngineParts $parts,
		private readonly Closure $loadSchema,
		private readonly Closure $annotationFor
	) {
		$platform          = $services->platform;
		$this->stringTypes = $services->stringTypes;
		$this->systemRun   = new TransitionSystemRun(
			writeBoundary: $services->dispatch->writeBoundary,
			logger: $platform->logger,
			userSession: $platform->userSession
		);
	}//end __construct()

	/**
	 * Apply a named transition, without the automatic-transition boundary.
	 *
	 * The whole of the pre-existing `transition()` body, split out so the boundary
	 * wraps it in one place and nothing inside can return past the drain.
	 *
	 * @param TransitionCommand $command The object id, the action and its input values.
	 * @param string|null $asSystemFor The app a system transition runs for, null for an ordinary one.
	 *
	 * @return ObjectEntity The saved object after the transition.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function apply(TransitionCommand $command, ?string $asSystemFor = null): ObjectEntity {
		$asSystem = ($asSystemFor !== null);
		$subject = $this->resolveTransitionSubject(objectId: $command->objectId, asSystem: $asSystem);
		$action = $command->submission->action;
		$run = new TransitionRun(
			request: new TransitionRequest(object: $subject['object'], action: $action, data: $command->submission->data, asSystem: $asSystem),
			annotation: $subject['annotation']
		);
		if ($asSystemFor === null) {
			return $this->applyToSubject(run: $run);
		}

		return $this->systemRun->run(run: $run, app: $asSystemFor, write: fn (): ObjectEntity => $this->applyToSubject(run: $run));
	}//end apply()

	/**
	 * Resolve the object/schema/annotation a transition acts on, guarding presence and permission.
	 *
	 * Extracted from {@see applyTransition()} to keep its own mode/transition/from-state
	 * branching separate from "can this call proceed at all".
	 *
	 * @param string $objectId Object id/uuid/slug.
	 * @param bool $asSystem True on the system path: skip the read and `update` checks.
	 *
	 * @return array{object: ObjectEntity, schema: Schema, annotation: array<string, mixed>}
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The flag selects the system path, which
	 * only transitionAsSystem() sets; two copies of this method would drift.
	 */
	private function resolveTransitionSubject(string $objectId, bool $asSystem = false): array {
		$object = $this->parts->subjects->find(objectId: $objectId, asSystem: $asSystem);
		$schema = $this->requireSchema(object: $object);

		// Per-object RBAC: a transition mutates the lifecycle field, so the
		// caller MUST hold `update` permission on this object. Gated explicitly
		// (rather than relying solely on saveObject()'s own RBAC pass) so a
		// denial surfaces as a clear 403 before the annotation lookup runs.
		// On the system path the calling app has made this decision itself
		// (see transitionAsSystem()), so OpenRegister's own check is skipped.
		if ($asSystem === false && $this->callerMayUpdate(object: $object, schema: $schema) === false) {
			throw new NotAuthorizedException(
				message: sprintf(
					'You do not have permission to transition object "%s".',
					$objectId
				)
			);
		}

		$annotation = $this->requireLifecycleAnnotation(schema: $schema, object: $object);

		return ['object' => $object, 'schema' => $schema, 'annotation' => $annotation];
	}//end resolveTransitionSubject()

	/**
	 * The object's schema; throws when it cannot be resolved.
	 *
	 * @param ObjectEntity $object The object to transition.
	 *
	 * @return Schema The schema.
	 *
	 * @throws RuntimeException When the schema cannot be resolved.
	 */
	private function requireSchema(ObjectEntity $object): Schema {
		$schema = ($this->loadSchema)($object);
		if ($schema === null) {
			throw new RuntimeException('Object schema could not be resolved.');
		}

		return $schema;
	}//end requireSchema()

	/**
	 * Whether the signed-in caller holds `update` permission on the object.
	 *
	 * @param ObjectEntity $object The object to transition.
	 * @param Schema       $schema Its schema.
	 *
	 * @return bool True when the caller may update it.
	 */
	private function callerMayUpdate(ObjectEntity $object, Schema $schema): bool {
		return $this->parts->permission->may(schema: $schema, object: $object, action: 'update');
	}//end callerMayUpdate()

	/**
	 * The schema's lifecycle annotation for this object; throws when the schema declares none.
	 *
	 * @param Schema       $schema The object's schema.
	 * @param ObjectEntity $object The object.
	 *
	 * @return array<string, mixed> The lifecycle annotation.
	 *
	 * @throws RuntimeException When the schema has no x-openregister-lifecycle.
	 */
	private function requireLifecycleAnnotation(Schema $schema, ObjectEntity $object): array {
		$annotation = ($this->annotationFor)($schema, $object);
		if ($annotation === null) {
			throw new RuntimeException(
				sprintf('Schema "%s" does not declare x-openregister-lifecycle.', (string)$schema->getSlug())
			);
		}

		return $annotation;
	}//end requireLifecycleAnnotation()

	/**
	 * The object data with the string-typed values the read decoded put back as text.
	 *
	 * The magic-table read decodes a `type: string` value that holds a JSON array or
	 * object (Core's SchemaTypeConverter::convertString()), so a transition that saved the
	 * object as read fed that array to validation, which refused the whole transition
	 * ("should be type 'string or null' but is 'object'"). This is the rule the PATCH
	 * path applies (ObjectService::patchedBody()): only keys the transition did not
	 * write are restored, so an input the caller sent keeps its own validation.
	 * Without a schema (or without the restorer) the data is left as it is, and the refusal stays loud.
	 *
	 * @param TransitionRun        $run        The transition: its object as read, the caller's inputs and the lifecycle field.
	 * @param array<string, mixed> $objectData The data about to be saved.
	 *
	 * @return array<string, mixed> The data to save.
	 *
	 * @spec openspec/specs/schema-driven-read-coercion/spec.md
	 */
	private function withStringTypesRestored(TransitionRun $run, array $objectData): array {
		$schema = ($this->loadSchema)($run->request->object);
		if ($schema === null || $this->stringTypes === null) {
			return $objectData;
		}

		// The keys this transition writes: the caller's inputs and the lifecycle field.
		$touched = array_merge((array)$run->request->data, [$run->field() => true]);

		return $this->stringTypes->restoreStringTypedValues(
			data: $objectData,
			properties: array_diff_key($schema->getProperties(), $touched)
		);
	}//end withStringTypesRestored()

	/**
	 * Apply a named transition to a subject already resolved and cleared.
	 *
	 * @param TransitionRun $run The object, the action, its payload and path, and the lifecycle
	 *                           annotation. On the system path the writes skip RBAC and the
	 *                           organisation filter.
	 *
	 * @return ObjectEntity The saved object after the transition.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function applyToSubject(TransitionRun $run): ObjectEntity {
		$transitions = (array)($run->annotation['transitions'] ?? []);

		// Static transitions take precedence; a delegating mode answers only
		// when no non-empty static map is declared.
		if ($transitions === []) {
			$delegated = $this->applyDelegatedTransition(run: $run);
			if ($delegated !== null) {
				return $delegated;
			}
		}

		return $this->parts->staticMode->apply(run: $run, restore: $this->withStringTypesRestored(...));
	}//end applyToSubject()

	/**
	 * Apply the transition through a delegating mode, when the annotation declares one.
	 *
	 * Resolves in the SAME order the read path resolves it: `provider` (the
	 * app owns the state machine) before `graph` (FK-scoped siblings at
	 * runtime). The two paths must agree here or a schema can be offered moves
	 * by one mode and judged by another, which is the disagreement a user
	 * meets as a stage that highlights and then fails.
	 *
	 * Answers null when neither mode is declared, which is the caller's signal
	 * to fall through to the static map. Null rather than a boolean flag
	 * because both modes answer with the saved entity, so there is nothing to
	 * return separately.
	 *
	 * @param TransitionRun $run The object, action, payload and path of the move, and the
	 *                           `x-openregister-lifecycle` block.
	 *
	 * @return ObjectEntity|null The saved object, or null when no delegating mode is declared.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function applyDelegatedTransition(TransitionRun $run): ?ObjectEntity {
		$provider = trim((string)($run->annotation['provider'] ?? ''));
		if ($provider !== '') {
			return $this->parts->providerMode->apply(run: $run, tag: $provider);
		}

		$graph = (array)($run->annotation['graph'] ?? []);
		if ($graph !== []) {
			return $this->parts->graphMode->apply(request: $run->request, graph: $graph, field: $run->field());
		}

		return null;
	}//end applyDelegatedTransition()
}//end class
