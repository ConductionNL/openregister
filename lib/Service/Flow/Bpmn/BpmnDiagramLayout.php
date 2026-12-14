<?php

/**
 * Where a BPMN file says its shapes are, and where to put them when it does not.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Bpmn
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-bpmn-interchange/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Bpmn;

use DOMElement;
use DOMXPath;

/**
 * Reads BPMN diagram interchange, and lays a graph out when there is none.
 *
 * Kept apart from the importer because it is about the PICTURE, not about
 * the process: everything the importer decides is a mapping question with a
 * verdict attached, and none of it changes if the file carries no
 * coordinates at all.
 *
 * @spec openspec/specs/flow-bpmn-interchange/spec.md
 */
class BpmnDiagramLayout {

	/**
	 * The diagram positions the file carries, keyed by element id.
	 *
	 * @param DOMXPath $xpath The xpath.
	 *
	 * @return array<string, array{x: int, y: int}> The positions.
	 *
	 * @spec openspec/specs/flow-bpmn-interchange/spec.md
	 */
	public function positions(DOMXPath $xpath): array {
		$positions = [];
		foreach ($this->shapesIn(xpath: $xpath) as $shape) {
			if (($shape instanceof DOMElement) === false) {
				continue;
			}

			$bound = $this->boundsOf(xpath: $xpath, shape: $shape);
			if ($bound === null) {
				continue;
			}

			$positions[trim($shape->getAttribute('bpmnElement'))] = self::pointOf(bound: $bound);
		}

		return $positions;
	}//end positions()

	/**
	 * The x and y a shape's bounds place it at.
	 *
	 * @param DOMElement $bound The shape's `dc:Bounds`.
	 *
	 * @return array{x: int, y: int} The position.
	 */
	private static function pointOf(DOMElement $bound): array {
		return [
			'x' => (int)$bound->getAttribute('x'),
			'y' => (int)$bound->getAttribute('y'),
		];
	}//end pointOf()

	/**
	 * The document's BPMN shapes, or none when the query fails.
	 *
	 * @param DOMXPath $xpath The document's XPath.
	 *
	 * @return iterable The shapes.
	 */
	private function shapesIn(DOMXPath $xpath): iterable {
		$shapes = $xpath->query('//bpmndi:BPMNShape');
		if ($shapes === false) {
			return [];
		}

		return $shapes;
	}//end shapesIn()

	/**
	 * A shape's first `dc:Bounds` element, or null when it has none.
	 *
	 * @param DOMXPath   $xpath The xpath.
	 * @param DOMElement $shape The diagram shape.
	 *
	 * @return DOMElement|null The bounds.
	 *
	 * @spec openspec/specs/flow-bpmn-interchange/spec.md
	 */
	private function boundsOf(DOMXPath $xpath, DOMElement $shape): ?DOMElement {
		$bounds = $xpath->query('./dc:Bounds', $shape);
		if ($bounds === false || $bounds->length === 0) {
			return null;
		}

		$bound = $bounds->item(0);
		if (($bound instanceof DOMElement) === false) {
			return null;
		}

		return $bound;
	}//end boundsOf()

	/**
	 * The nodes with their positions, laid out when the file carried none.
	 *
	 * 🔴 NOT A PILE AT THE ORIGIN. A file with no diagram interchange is the
	 * common case for a hand-written or generated BPMN, and importing one into
	 * a heap of overlapping boxes reads as "the import is broken" rather than
	 * as "this file had no layout".
	 *
	 * A node on an edge goes in the column of its depth (the longest path to
	 * it from a node nothing points at) and below the nodes already in that
	 * column, so the paths after a split sit side by side instead of in one
	 * row. Nodes on no edge fill a grid below the connected graph, which
	 * without any edges is the whole layout.
	 *
	 * @param array<int, array<string, mixed>>      $nodes     The nodes.
	 * @param array<string, array{x: int, y: int}>  $positions The file's positions.
	 * @param array<int, array<string, mixed>>      $edges     The edges (`from`, `to`).
	 *
	 * @return array<int, array<string, mixed>> The nodes.
	 *
	 * @spec openspec/specs/flow-bpmn-interchange/spec.md
	 */
	public function laidOut(array $nodes, array $positions, array $edges=[]): array {
		$depths    = self::depthsOf(nodes: $nodes, edges: $edges);
		$ids       = self::idsOf(nodes: $nodes);
		$unplaced  = array_filter($ids, static fn (string $id): bool => array_key_exists($id, $positions) === false);
		$connected = array_filter($unplaced, static fn (string $id): bool => array_key_exists($id, $depths) === true);
		$loose     = array_keys(array_diff_key($unplaced, $connected));

		// Nodes on no edge fill a grid below the connected graph.
		$top    = self::heightOf(ids: $connected, depths: $depths);
		$placed = (self::inColumns(ids: $connected, depths: $depths) + self::inGrid(indexes: $loose, top: $top));
		foreach ($ids as $index => $id) {
			$nodes[$index]['position'] = ($positions[$id] ?? $placed[$index]);
		}

		return $nodes;
	}//end laidOut()

	/**
	 * Each node's id, by its index.
	 *
	 * @param array<int, array<string, mixed>> $nodes The nodes.
	 *
	 * @return array<int, string> The ids.
	 */
	private static function idsOf(array $nodes): array {
		return array_map(static fn (array $node): string => (string)($node['id'] ?? ''), $nodes);
	}//end idsOf()

	/**
	 * Positions for the nodes on an edge: the column of their depth, below the nodes already in it.
	 *
	 * @param array<int, string> $ids    The ids of the nodes to place, by node index.
	 * @param array<string, int> $depths The depths, by node id.
	 *
	 * @return array<int, array{x: int, y: int}> The positions, by node index.
	 */
	private static function inColumns(array $ids, array $depths): array {
		$rows   = [];
		$placed = [];
		foreach ($ids as $index => $id) {
			$depth          = $depths[$id];
			$row            = ($rows[$depth] ?? 0);
			$rows[$depth]   = ($row + 1);
			$placed[$index] = [
				'x' => ($depth * FlowBpmnImporter::LAYOUT_X),
				'y' => ($row * FlowBpmnImporter::LAYOUT_Y),
			];
		}

		return $placed;
	}//end inColumns()

	/**
	 * The height of the tallest column the nodes on an edge fill.
	 *
	 * @param array<int, string> $ids    The ids of the placed nodes, by node index.
	 * @param array<string, int> $depths The depths, by node id.
	 *
	 * @return int The height.
	 */
	private static function heightOf(array $ids, array $depths): int {
		$columns = array_count_values(array_map(static fn (string $id): int => $depths[$id], array_values($ids)));

		return (max([0, ...array_values($columns)]) * FlowBpmnImporter::LAYOUT_Y);
	}//end heightOf()

	/**
	 * Positions for the nodes on no edge: a grid, row by row, from the given top.
	 *
	 * @param array<int, int> $indexes The node indexes, in order.
	 * @param int             $top     The y of the first row.
	 *
	 * @return array<int, array{x: int, y: int}> The positions, by node index.
	 */
	private static function inGrid(array $indexes, int $top): array {
		$placed = [];
		foreach ($indexes as $place => $index) {
			$placed[$index] = [
				'x' => (($place % FlowBpmnImporter::LAYOUT_COLUMNS) * FlowBpmnImporter::LAYOUT_X),
				'y' => ($top + ((int)floor($place / FlowBpmnImporter::LAYOUT_COLUMNS) * FlowBpmnImporter::LAYOUT_Y)),
			];
		}

		return $placed;
	}//end inGrid()

	/**
	 * Each node's depth: the longest path to it from a node nothing points at.
	 *
	 * A cycle cannot push a depth past the node count, so a loop in the
	 * process ends the walk instead of running it forever.
	 *
	 * @param array<int, array<string, mixed>> $nodes The nodes.
	 * @param array<int, array<string, mixed>> $edges The edges.
	 *
	 * @return array<string, int> The depths of the nodes on an edge, by node id.
	 *
	 * @spec openspec/specs/flow-bpmn-interchange/spec.md
	 */
	private static function depthsOf(array $nodes, array $edges): array {
		$ids    = self::idsOf(nodes: $nodes);
		$links  = self::linksBetween(known: array_flip($ids), edges: $edges);
		$depths = array_fill_keys(array_merge([], ...$links), 0);
		$limit  = count($ids);
		for ($pass = 0; $pass < $limit; $pass++) {
			$deeper = array_map(static fn (int $depth): int => min($depth, $limit), self::deepened(links: $links, depths: $depths));
			if ($deeper === $depths) {
				break;
			}

			$depths = $deeper;
		}

		return $depths;
	}//end depthsOf()

	/**
	 * One pass over the links: each target at least one deeper than its source.
	 *
	 * The caller caps the result at the node count; capping after the pass
	 * gives the same depths as capping each step, since both only take maxima.
	 *
	 * @param array<int, array{0: string, 1: string}> $links  The links.
	 * @param array<string, int>                      $depths The depths so far.
	 *
	 * @return array<string, int> The deepened depths.
	 */
	private static function deepened(array $links, array $depths): array {
		foreach ($links as [$from, $to]) {
			$depths[$to] = max($depths[$to], ($depths[$from] + 1));
		}

		return $depths;
	}//end deepened()

	/**
	 * The edges as from/to pairs between known nodes, without self-loops.
	 *
	 * @param array<string, int>               $known The node ids, as keys.
	 * @param array<int, array<string, mixed>> $edges The edges.
	 *
	 * @return array<int, array{0: string, 1: string}>
	 */
	private static function linksBetween(array $known, array $edges): array {
		$links = [];
		foreach ($edges as $edge) {
			$from = (string)($edge['from'] ?? '');
			$to = (string)($edge['to'] ?? '');
			if (isset($known[$from], $known[$to]) === true && $from !== $to) {
				$links[] = [$from, $to];
			}
		}

		return $links;
	}//end linksBetween()

}//end class
