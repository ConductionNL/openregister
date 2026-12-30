<?php

/**
 * OpenRegister LifecycleGraphCandidates
 *
 * The moves a graph-mode lifecycle offers from an object's current state:
 * the ordered siblings under its parent, the side moves and a terminal
 * state's reopen. Moved out of TransitionEngine so the engine's listing and
 * its apply path share one source of candidates.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Lifecycle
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

namespace OCA\OpenRegister\Service\Lifecycle;

use Closure;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;

/**
 * The candidate moves of a graph-mode lifecycle.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class LifecycleGraphCandidates
{
	/**
	 * The side moves, reopen and forms of a graph.
	 *
	 * @var GraphMoveCatalogue
	 */
	private readonly GraphMoveCatalogue $graphMoves;

	/**
	 * Publishes a move's form and checks the values posted to it.
	 *
	 * @var GraphMoveForms
	 */
	private readonly GraphMoveForms $moveForms;

	/**
	 * The read of a graph's ordered siblings.
	 *
	 * @var GraphSiblingRead
	 */
	private readonly GraphSiblingRead $siblings;

	/**
	 * Build the candidates source.
	 *
	 * @param ObjectOperationsInterface $objectService The standard read path for the siblings.
	 * @param LifecycleCallerPermission $permission    Decides whether the caller may reopen.
	 * @param Closure                   $loadSchema    Loads an object's schema: fn (ObjectEntity): ?Schema.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function __construct(
		ObjectOperationsInterface $objectService,
		private readonly LifecycleCallerPermission $permission,
		private readonly Closure $loadSchema
	) {
		$this->moveForms  = new GraphMoveForms();
		$this->graphMoves = new GraphMoveCatalogue(forms: $this->moveForms);
		$this->siblings   = new GraphSiblingRead(objectService: $objectService);
	}//end __construct()

	/**
	 * The side moves, reopen and forms of a graph, for the apply path.
	 *
	 * @return GraphMoveCatalogue
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function moves(): GraphMoveCatalogue {
		return $this->graphMoves;
	}//end moves()

	/**
	 * Publishes a move's form and checks the values posted to it, for the apply path.
	 *
	 * @return GraphMoveForms
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function forms(): GraphMoveForms {
		return $this->moveForms;
	}//end forms()

	/**
	 * Derive the candidate transitions for a graph-mode object.
	 *
	 * Reads the parent reference off the object, fetches the ordered sibling
	 * set of the related schema scoped to that parent (through the standard
	 * ObjectService read path, so RBAC + multitenancy apply), locates the
	 * object's current state, and returns the candidate targets permitted by
	 * `allowedMoves`. Terminal states (`finalField` true) are sinks unless
	 * `allowedMoves` is `any`. An orphaned current value (not among the
	 * siblings) recovers to the first sibling. The SAME method backs both
	 * `availableActions()` and the validation inside `transition()`, so a
	 * client can only apply a `move-to-<uuid>` the graph currently offers.
	 *
	 * @param ObjectEntity $object The transitioning object.
	 * @param LifecycleGraphBlock $graph The `graph` block off the annotation and the lifecycle field it drives.
	 *
	 * @return list<array{action:string,to:string,label:string,requires:?string,description:?string,inputs:list<array{field:string,required:bool}>}>
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function actions(ObjectEntity $object, LifecycleGraphBlock $graph): array {
		return array_map(
			static fn (array $candidate): array => $candidate['published'],
			$this->candidates(object: $object, graph: $graph)
		);
	}//end actions()

	/**
	 * The graph-mode candidates: what each action publishes, writes, and accepts as its form.
	 *
	 * Ordered moves come from the siblings and `allowedMoves`. A declared
	 * `sideMoves` adds moves that set a second field; while a side move holds
	 * its field at true the ordered moves are withheld and only the reversing
	 * side move is offered. A terminal state stays locked out (unless
	 * `allowedMoves` is `any`) except for a declared `reopen`, offered to a
	 * caller holding the action it requires.
	 *
	 * @param ObjectEntity        $object The transitioning object.
	 * @param LifecycleGraphBlock $graph  The `graph` block off the annotation and the lifecycle field it drives.
	 *
	 * @return list<array{published: array<string, mixed>, write: array<string, mixed>, form: array|null}>
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function candidates(ObjectEntity $object, LifecycleGraphBlock $graph): array {
		$at = ['graph' => $graph->block, 'field' => $graph->field];
		$data = $object->getObject();
		$siblings = $this->graphSiblings(object: $object, graph: $at['graph']);
		if ($siblings === []) {
			return [];
		}

		$currentUuid = (string)($data[$at['field']] ?? '');
		$currentIndex = self::siblingIndex(siblings: $siblings, uuid: $currentUuid);

		// Orphaned / unset current value → recover-to-start: offer the first
		// sibling only (design decision, Ruben 2026-07-08).
		if ($currentIndex === null) {
			return [$this->graphMoveCandidate(at: $at, sibling: $siblings[0])];
		}

		$at += ['siblings' => $siblings, 'index' => $currentIndex, 'uuid' => $currentUuid, 'data' => $data];
		return $this->candidatesAt(object: $object, at: self::withCurrentSiblingFlags(at: $at));
	}//end candidates()

	/**
	 * The graph position with the current sibling's final flag and allowed moves added.
	 *
	 * @param array<string, mixed> $at The position: graph, field, siblings, index, uuid and data.
	 *
	 * @return array<string, mixed> The position with `final` and `allowed`.
	 */
	private static function withCurrentSiblingFlags(array $at): array {
		$currentData = $at['siblings'][$at['index']]->getObject() ?? [];
		$at['final'] = (bool)($currentData[(string)($at['graph']['finalField'] ?? '')] ?? false);
		$at['allowed'] = (string)($at['graph']['allowedMoves'] ?? '');
		return $at;
	}//end withCurrentSiblingFlags()

	/**
	 * The ordered siblings under the object's parent, or none when it has no parent reference.
	 *
	 * @param ObjectEntity         $object The transitioning object.
	 * @param array<string, mixed> $graph  The `graph` block off the lifecycle annotation.
	 *
	 * @return array<int, ObjectEntity> The ordered siblings, empty when there is nothing to scope the graph to.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function graphSiblings(ObjectEntity $object, array $graph): array {
		// No parent reference → nothing to scope the graph to.
		if ((string)($object->getObject()[(string)($graph['parentFrom'] ?? '')] ?? '') === '') {
			return [];
		}

		return $this->siblings->ordered(graph: $graph, object: $object);
	}//end graphSiblings()

	/**
	 * The index of the sibling with this uuid; null for an empty or unknown uuid.
	 *
	 * @param list<ObjectEntity> $siblings The ordered siblings.
	 * @param string             $uuid     The current value of the lifecycle field.
	 *
	 * @return int|null The index.
	 */
	private static function siblingIndex(array $siblings, string $uuid): ?int {
		if ($uuid === '') {
			return null;
		}

		foreach ($siblings as $i => $sibling) {
			if ((string)$sibling->getUuid() === $uuid) {
				return $i;
			}
		}

		return null;
	}//end siblingIndex()

	/**
	 * The candidates from a located current sibling: locked moves first, else the ordered moves plus the way out.
	 *
	 * @param ObjectEntity         $object The transitioning object.
	 * @param array<string, mixed> $at     graph, field, siblings, index, uuid, data, final (bool) and allowed (policy).
	 *
	 * @return list<array{published: array<string, mixed>, write: array<string, mixed>, form: array|null}>
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function candidatesAt(ObjectEntity $object, array $at): array {
		$locked = $this->lockedCandidates(object: $object, at: $at);
		if ($locked !== null) {
			return $locked;
		}

		$ordered = [];
		foreach (self::graphTargets(at: $at) as $target) {
			$ordered[] = $this->graphMoveCandidate(at: $at, sibling: $target);
		}

		if ($ordered === [] && in_array($at['allowed'], ['forward', 'adjacent', 'any'], true) === false) {
			return [];
		}

		return array_merge($ordered, $this->exitCandidates(object: $object, at: $at));
	}//end candidatesAt()

	/**
	 * The only moves a locked state offers, or null when the ordered graph applies.
	 *
	 * A terminal state (unless `allowedMoves` is `any`) offers only its reopen;
	 * a side move holding its field freezes the ordered graph and offers only the side moves.
	 *
	 * @param ObjectEntity         $object The transitioning object.
	 * @param array<string, mixed> $at     See candidatesAt().
	 *
	 * @return list<array<string, mixed>>|null The locked moves, or null.
	 */
	private function lockedCandidates(ObjectEntity $object, array $at): ?array {
		if ($at['final'] === true) {
			return $this->terminalCandidates(object: $object, at: $at);
		}

		if ($this->graphMoves->frozen(graph: $at['graph'], data: $at['data']) === true) {
			return $this->graphMoves->sideMoveCandidates(graph: $at['graph'], data: $at['data'], current: $at['uuid']);
		}

		return null;
	}//end lockedCandidates()

	/**
	 * The only moves a terminal state offers: its reopen, or null when `allowedMoves` is `any`.
	 *
	 * @param ObjectEntity         $object The transitioning object.
	 * @param array<string, mixed> $at     See candidatesAt().
	 *
	 * @return list<array<string, mixed>>|null The reopen moves, or null.
	 */
	private function terminalCandidates(ObjectEntity $object, array $at): ?array {
		// `any` keeps a terminal state on the ordered graph.
		if ($at['allowed'] === 'any') {
			return null;
		}

		return $this->reopenCandidates(object: $object, at: $at);
	}//end terminalCandidates()

	/**
	 * The moves offered next to the ordered ones: a final state's reopen, else the side moves.
	 *
	 * @param ObjectEntity         $object The transitioning object.
	 * @param array<string, mixed> $at     See candidatesAt().
	 *
	 * @return list<array<string, mixed>>
	 */
	private function exitCandidates(ObjectEntity $object, array $at): array {
		if ($at['final'] === true) {
			return $this->reopenCandidates(object: $object, at: $at);
		}

		return $this->graphMoves->sideMoveCandidates(graph: $at['graph'], data: $at['data'], current: $at['uuid']);
	}//end exitCandidates()

	/**
	 * Sibling offsets per `allowedMoves` policy (`any` is every other sibling).
	 *
	 * @var array<string, list<int>>
	 */
	private const GRAPH_TARGET_OFFSETS = [
		'forward'  => [1],
		'adjacent' => [-1, 1],
	];

	/**
	 * The siblings `allowedMoves` permits from the current one; empty for an unknown policy.
	 *
	 * @param array<string, mixed> $at The located current sibling: the ordered `siblings`, the current
	 *                                 sibling's `index` and the `allowed` (`allowedMoves`) policy.
	 *
	 * @return list<ObjectEntity>
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private static function graphTargets(array $at): array {
		$siblings     = $at['siblings'];
		$currentIndex = $at['index'];
		$allowed      = $at['allowed'];
		if ($allowed === 'any') {
			return array_values(array_filter($siblings, static fn (int $index): bool => $index !== $currentIndex, ARRAY_FILTER_USE_KEY));
		}

		$targets = [];
		foreach ((self::GRAPH_TARGET_OFFSETS[$allowed] ?? []) as $offset) {
			if (isset($siblings[($currentIndex + $offset)]) === true) {
				$targets[] = $siblings[($currentIndex + $offset)];
			}
		}

		return $targets;
	}//end graphTargets()

	/**
	 * An ordered move to a sibling, with the graph's form when it applies to that move.
	 *
	 * @param array{graph: array<string, mixed>, field: string} $at      The `graph` block off the annotation and the lifecycle field name.
	 * @param ObjectEntity                                    $sibling The target sibling.
	 *
	 * @return array{published: array<string, mixed>, write: array<string, mixed>, form: array|null}
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function graphMoveCandidate(array $at, ObjectEntity $sibling): array {
		$graph       = $at['graph'];
		$field       = $at['field'];
		$siblingData = $sibling->getObject();
		$targetFinal = (bool)($siblingData[(string)($graph['finalField'] ?? '')] ?? false);
		$form = $this->graphMoves->moveForm(graph: $graph, targetFinal: $targetFinal);

		return [
			'published' => $this->moveForms->withForm(action: $this->buildGraphAction(sibling: $sibling), form: $form),
			'write' => [$field => (string)$sibling->getUuid()],
			'form' => $form,
		];
	}//end graphMoveCandidate()

	/**
	 * The declared reopen out of a terminal state, when the caller holds the action it requires.
	 *
	 * @param ObjectEntity                                                                    $object The object in a terminal state.
	 * @param array{graph: array<string, mixed>, siblings: list<ObjectEntity>, field: string} $at     The graph block, ordered siblings and field.
	 *
	 * @return list<array{published: array<string, mixed>, write: array<string, mixed>, form: array|null}>
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function reopenCandidates(ObjectEntity $object, array $at): array {
		$reopen = $this->graphMoves->reopen(graph: $at['graph']);
		if ($reopen === null) {
			return [];
		}

		$target = $this->graphMoves->reopenTarget(target: $reopen['to'], siblings: $at['siblings']);
		if ($target === null || $this->mayReopen(object: $object, requires: $reopen['requires']) === false) {
			return [];
		}

		return [$this->reopenCandidate(target: $target, reopen: $reopen, field: $at['field'])];
	}//end reopenCandidates()

	/**
	 * The candidate that reopens into one sibling: the published action, the write it makes and its form.
	 *
	 * @param ObjectEntity         $target The sibling the reopen moves to.
	 * @param array<string, mixed> $reopen The declared reopen.
	 * @param string               $field  The state field the write sets.
	 *
	 * @return array{published: array<string, mixed>, write: array<string, mixed>, form: array|null}
	 */
	private function reopenCandidate(ObjectEntity $target, array $reopen, string $field): array {
		return [
			'published' => $this->moveForms->withForm(
				action: $this->reopenAction(target: $target, reopen: $reopen),
				form: $reopen['form']
			),
			'write' => [$field => (string)$target->getUuid()],
			'form' => $reopen['form'],
		];
	}//end reopenCandidate()

	/**
	 * Whether the caller holds the action a reopen requires on this object; false without a schema.
	 *
	 * @param ObjectEntity $object   The object in a terminal state.
	 * @param string       $requires The action the reopen requires.
	 *
	 * @return bool True when the reopen may be offered.
	 */
	private function mayReopen(ObjectEntity $object, string $requires): bool {
		$schema = ($this->loadSchema)($object);
		if ($schema === null) {
			return false;
		}

		return $this->permission->may(schema: $schema, object: $object, action: $requires);
	}//end mayReopen()

	/**
	 * The published reopen action to a target sibling.
	 *
	 * @param ObjectEntity         $target The sibling the reopen moves to.
	 * @param array<string, mixed> $reopen The declared reopen (`label`, `requires`).
	 *
	 * @return array<string, mixed> The action, before its form is attached.
	 */
	private function reopenAction(ObjectEntity $target, array $reopen): array {
		$published = $this->buildGraphAction(sibling: $target);
		$published['action'] = GraphMoveCatalogue::REOPEN;
		$published['label'] = $reopen['label'];
		$published['requires'] = $reopen['requires'];

		return $published;
	}//end reopenAction()

	/**
	 * Build a derived graph action envelope for a target sibling.
	 *
	 * @param ObjectEntity $sibling The target sibling to move to.
	 *
	 * A graph-derived action declares no `inputs`, and says so: the key is
	 * present and empty, so a client handles static and graph responses alike.
	 *
	 * @return array{action:string, to:string, label:string, requires:?string, description:?string, inputs:array<int,array{field:string,required:bool}>}
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-the-available-actions-response-must-publish-each-actions-declared-inputs
	 */
	private function buildGraphAction(ObjectEntity $sibling): array {
		$uuid = (string)$sibling->getUuid();

		return [
			'action' => 'move-to-' . $uuid,
			'to' => $uuid,
			'label' => self::siblingLabel(sibling: $sibling),
			'requires' => null,
			'description' => null,
			'inputs' => [],
		];
	}//end buildGraphAction()

	/**
	 * The label of a sibling state: its name, else its data's name or title, else its uuid.
	 *
	 * @param ObjectEntity $sibling The sibling state object.
	 *
	 * @return string The label.
	 */
	private static function siblingLabel(ObjectEntity $sibling): string {
		$name = $sibling->getName();
		if ($name !== null && trim((string)$name) !== '') {
			return (string)$name;
		}

		$data = $sibling->getObject();
		return (string)($data['name'] ?? ($data['title'] ?? (string)$sibling->getUuid()));
	}//end siblingLabel()
}//end class
