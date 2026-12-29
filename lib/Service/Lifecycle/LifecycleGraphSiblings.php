<?php

/**
 * OpenRegister LifecycleGraphSiblings
 *
 * Reads the sibling objects that are a graph-mode lifecycle's states.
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

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;

/**
 * The sibling objects under the transitioning object's parent, in their declared order.
 *
 * In graph mode the states are sibling objects under the same parent. This
 * reads them through the standard object read path and orders them by the
 * graph's order field, with the uuid as tiebreak.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class LifecycleGraphSiblings {
	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface $objectService Reads the siblings.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objectService
	) {
	}//end __construct()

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
	public function graphSiblings(ObjectEntity $object, array $graph): array {
		// No parent reference → nothing to scope the graph to.
		if (self::parentValueOf(graph: $graph, object: $object) === '') {
			return [];
		}

		return $this->fetchOrderedSiblings(graph: $graph, object: $object);
	}//end graphSiblings()

	/**
	 * The object's parent reference, read from the field the graph's `parentFrom` names; empty when absent.
	 *
	 * @param array<string, mixed> $graph  The `graph` block off the lifecycle annotation.
	 * @param ObjectEntity         $object The transitioning object.
	 *
	 * @return string The parent reference.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private static function parentValueOf(array $graph, ObjectEntity $object): string {
		return (string)($object->getObject()[(string)($graph['parentFrom'] ?? '')] ?? '');
	}//end parentValueOf()

	/**
	 * Fetch the ordered sibling set for a graph derivation.
	 *
	 * Uses `ObjectService::findAll` (the standard read path) filtered by the
	 * sibling schema and the parent FK, then sorts ascending by `orderField`
	 * with a deterministic UUID tiebreak so derivation never depends on
	 * database row order.
	 *
	 * @param array<string, mixed> $graph  The `graph` block off the annotation.
	 * @param ObjectEntity         $object The transitioning object: its parent reference and its register,
	 *                                     which holds the siblings.
	 *
	 * @return array<int, ObjectEntity> The ordered sibling entities (0-indexed, re-keyed).
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function fetchOrderedSiblings(array $graph, ObjectEntity $object): array {
		$query = self::siblingQuery(graph: $graph, object: $object);
		if ($query === null) {
			return [];
		}

		$siblings = $this->objectService->findAll(config: $query);

		return self::sortedByOrder(
			entities: self::objectEntitiesOf(siblings: $siblings),
			orderField: (string)($graph['orderField'] ?? '')
		);
	}//end fetchOrderedSiblings()

	/**
	 * The read that finds a graph's siblings: its schema, under the parent, by order; null when incomplete.
	 *
	 * The read is scoped to the transitioning object's register as well: a
	 * schema alone names no object table, so without the register the read
	 * found no siblings on a real instance and the graph offered nothing.
	 *
	 * @param array<string, mixed> $graph  The `graph` block off the annotation.
	 * @param ObjectEntity         $object The transitioning object: its parent reference, and its register
	 *                                     (none leaves the read unscoped).
	 *
	 * @return array<string, mixed>|null The findAll config.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private static function siblingQuery(array $graph, ObjectEntity $object): array|null {
		if ((string)($graph['schema'] ?? '') === '' || (string)($graph['parentField'] ?? '') === '') {
			return null;
		}

		return [
			'filters' => self::siblingFilters(graph: $graph, object: $object),
			'sort' => [(string)($graph['orderField'] ?? '') => 'ASC'],
		];
	}//end siblingQuery()

	/**
	 * The filters of the sibling read: the object's register when it has one, the graph's schema and the parent.
	 *
	 * @param array<string, mixed> $graph  The `graph` block off the annotation, with its schema and parent field set.
	 * @param ObjectEntity         $object The transitioning object.
	 *
	 * @return array<string, mixed> The findAll filters.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private static function siblingFilters(array $graph, ObjectEntity $object): array {
		$filters = [
			'schema' => (string)$graph['schema'],
			(string)$graph['parentField'] => self::parentValueOf(graph: $graph, object: $object),
		];
		$register = (string)$object->getRegister();
		if ($register !== '') {
			$filters = ['register' => $register] + $filters;
		}

		return $filters;
	}//end siblingFilters()

	/**
	 * Keep only ObjectEntity results and re-index.
	 *
	 * @param array<int|string, mixed> $siblings What the read returned.
	 *
	 * @return array<int, ObjectEntity> The entities, 0-indexed.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private static function objectEntitiesOf(array $siblings): array {
		$entities = [];
		foreach ($siblings as $sibling) {
			if ($sibling instanceof ObjectEntity) {
				$entities[] = $sibling;
			}
		}

		return $entities;
	}//end objectEntitiesOf()

	/**
	 * Deterministic sort (ascending order, UUID tiebreak) — do not rely on
	 * the storage layer's ordering.
	 *
	 * @param array<int, ObjectEntity> $entities   The siblings.
	 * @param string                   $orderField The field holding each sibling's position.
	 *
	 * @return array<int, ObjectEntity> The sorted siblings.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private static function sortedByOrder(array $entities, string $orderField): array {
		usort(
			$entities,
			function (ObjectEntity $a, ObjectEntity $b) use ($orderField): int {
				$aOrder = (float)($a->getObject()[$orderField] ?? 0);
				$bOrder = (float)($b->getObject()[$orderField] ?? 0);
				if ($aOrder === $bOrder) {
					return strcmp((string)$a->getUuid(), (string)$b->getUuid());
				}

				return ($aOrder <=> $bOrder);
			}
		);

		return $entities;
	}//end sortedByOrder()
}//end class
