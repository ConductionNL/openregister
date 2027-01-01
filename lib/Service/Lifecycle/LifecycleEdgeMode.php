<?php

/**
 * OpenRegister LifecycleEdgeMode
 *
 * The edges mode of a lifecycle: transitions read off the object's
 * definition, and the verdicts that mark a move its guard refuses.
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
use OCP\IUserSession;

/**
 * An edges-mode lifecycle's transitions and verdicts.
 *
 * Moved out of TransitionEngine unchanged. Without a resolver or without
 * verdicts (both are optional in the engine's wiring) the annotation and the
 * actions pass through as they are.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class LifecycleEdgeMode {

	/**
	 * Constructor.
	 *
	 * @param LifecycleEdgeResolver|null $resolver    Reads an edges-mode lifecycle's transitions off the object's definition.
	 * @param LifecycleEdgeVerdicts|null $verdicts    Marks an edges-mode move its guard refuses the reader as blocked.
	 * @param IUserSession               $userSession The reader, whose guard verdicts are asked.
	 * @param TransitionInputs           $inputs      Reads each transition's declared input fields.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function __construct(
		private readonly ?LifecycleEdgeResolver $resolver,
		private readonly ?LifecycleEdgeVerdicts $verdicts,
		private readonly IUserSession $userSession,
		private readonly TransitionInputs $inputs
	) {
	}//end __construct()

	/**
	 * The lifecycle annotation as it applies to one object.
	 *
	 * In edges mode the object's definition's edges stand in for `transitions`,
	 * so the named move and the available actions are the static path's own
	 * code. No definition, two, or no resolver leave `transitions` empty: no
	 * action is offered and a named move is "not declared". The listeners on
	 * the save path refuse the write with the specific code.
	 *
	 * @param array<string, mixed>|null $annotation The schema's lifecycle annotation.
	 * @param ObjectEntity              $object     The object.
	 *
	 * @return array<string, mixed>|null The annotation, or null when absent.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function annotationFor(?array $annotation, ObjectEntity $object): ?array {
		$edges = ($annotation['edges'] ?? null);
		if (is_array($edges) === false || $edges === []) {
			return $annotation;
		}

		$annotation['transitions'] = $this->resolvedTransitions(object: $object, edges: $edges);

		return $annotation;
	}//end annotationFor()

	/**
	 * The transitions the object's definition's edges resolve to, or none without a resolver.
	 *
	 * @param ObjectEntity $object The object.
	 * @param array        $edges  The annotation's edges, not empty.
	 *
	 * @return array<string, mixed> The transitions.
	 */
	private function resolvedTransitions(ObjectEntity $object, array $edges): array {
		if ($this->resolver === null) {
			return [];
		}

		return $this->resolver->transitionsFor(object: $object, edges: $edges)['transitions'];
	}//end resolvedTransitions()

	/**
	 * In edges mode, each listed move its guard refuses the reader comes back blocked with the guard's message.
	 *
	 * Edges mode stands in for provider mode, where the app published a refused
	 * move as blocked itself, so a list reader sees the refusal before the click.
	 *
	 * @param array<string, mixed> $annotation The lifecycle annotation as it applies to the object.
	 * @param array<string, mixed> $listing    The moves as listed (`available`) and the object payload (`object`);
	 *                                         the reader is the session user.
	 *
	 * @psalm-param array{available: list<array<string, mixed>>, object: array<string, mixed>} $listing
	 *
	 * @return list<array<string, mixed>>
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function withVerdicts(array $annotation, array $listing): array {
		$available = $listing['available'];
		if (isset($annotation['edges']) === false || $this->verdicts === null) {
			return $available;
		}

		$declared = $this->declaredInputs(annotation: $annotation);
		$userId   = (string)$this->userSession->getUser()?->getUID();
		$question = (new LifecycleEdgeQuestion(object: $listing['object'], userId: $userId))->withDeclared(declared: $declared);

		return $this->verdicts->mark(available: $available, question: $question);
	}//end withVerdicts()

	/**
	 * The input fields each transition of the annotation declares, by edge id.
	 *
	 * @param array<string, mixed> $annotation The lifecycle annotation.
	 *
	 * @return array<string, list<string>>
	 */
	private function declaredInputs(array $annotation): array {
		$declared = [];
		foreach ((array)($annotation['transitions'] ?? []) as $action => $spec) {
			$declared[(string)$action] = array_map('strval', array_keys($this->inputs->normalise(inputs: (array)($spec['inputs'] ?? []))));
		}

		return $declared;
	}//end declaredInputs()
}//end class
