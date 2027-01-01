<?php

/**
 * A grouped report section rolled up along a parent relation.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/report-hierarchy-rollup/specs/rapportage-bi-export/spec.md#requirement-a-grouped-report-section-may-roll-up-along-a-parent-relation
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

/**
 * Turns a tree's nodes and the amounts booked on them into roll-up rows: every
 * node with its level and the sum of its own signed amount and its children,
 * in depth-first order, and a closing total.
 *
 * Pure: it reads nothing. The nodes and the amounts are read by the caller,
 * each with the caller's rights.
 *
 * @spec openspec/changes/report-hierarchy-rollup/specs/rapportage-bi-export/spec.md#requirement-a-grouped-report-section-may-roll-up-along-a-parent-relation
 */
final class ReportRollUp {

	/**
	 * The key of the closing total row.
	 */
	public const TOTAL = 'Total';

	/**
	 * The child-list key of the roots. Not '': a group whose value is missing is booked on
	 * the key '', and listing the roots under that key made such a node its own child.
	 */
	private const ROOTS = "\0roots";

	/**
	 * Child keys by parent key, in natural key order; roots under ROOTS.
	 *
	 * @var array<string, list<string>>
	 */
	private array $children = [];

	/**
	 * Labels by node key.
	 *
	 * @var array<string, string>
	 */
	private array $labels = [];

	/**
	 * Signed amounts by node key.
	 *
	 * @var array<string, float>
	 */
	private array $amounts = [];

	/**
	 * Wire the roll-up.
	 *
	 * @param array<string, mixed> $options `signs` (node key to 1 or -1) and `depth` (levels shown, null for all).
	 * @param array<string, mixed> $tree    `nodes` and `amounts`, indexed here.
	 */
	private function __construct(private readonly array $options, array $tree) {
		$this->index(nodes: ($tree['nodes'] ?? []), amounts: ($tree['amounts'] ?? []));
	}//end __construct()

	/**
	 * The roll-up rows for a tree and the amounts booked on it.
	 *
	 * @param array<string, mixed> $tree    `nodes` (list of {key, parent?, label?}) and `amounts` (amount by node key).
	 * @param array<string, mixed> $options `sign` (1 or -1 for the whole tree, default 1), `signs` (node key to 1 or -1),
	 *                             and `depth` (levels shown, null for all).
	 *
	 * @return list<array{key: string, label: string, level: int, value: float}> The node rows in depth-first order, then the total at level 0.
	 *
	 * @spec openspec/changes/report-hierarchy-rollup/specs/rapportage-bi-export/spec.md#requirement-a-grouped-report-section-may-roll-up-along-a-parent-relation
	 */
	public static function rows(array $tree, array $options=[]): array {
		$rollUp = new self(options: $options, tree: $tree);

		$rows  = [];
		$total = 0.0;
		foreach ($rollUp->children[self::ROOTS] ?? [] as $root) {
			$total += $rollUp->walk(node: ['key' => $root, 'level' => 1, 'sign' => ($options['sign'] ?? 1)], rows: $rows);
		}

		$rows[] = ['key' => self::TOTAL, 'label' => self::TOTAL, 'level' => 0, 'value' => $total];

		return $rows;
	}//end rows()

	/**
	 * A group's caption: a roll-up row's label indented two spaces per level below the root, else its key or label.
	 *
	 * @param array<string, mixed> $group One group row.
	 *
	 * @return string The caption.
	 *
	 * @spec openspec/changes/report-hierarchy-rollup/specs/rapportage-bi-export/spec.md#requirement-a-grouped-report-section-may-roll-up-along-a-parent-relation
	 */
	public static function caption(array $group): string {
		if (is_int($group['level'] ?? null) === false) {
			return (new ReportGroupLabel())->of(group: $group);
		}

		return str_repeat('  ', max(0, ($group['level'] - 1))).(string)($group['label'] ?? $group['key'] ?? '');
	}//end caption()

	/**
	 * Index the nodes by parent and place every booked key the tree lacks as a root.
	 *
	 * @param list<array<string, mixed>>     $nodes   The tree's nodes.
	 * @param array<string, int|float|null> $amounts The amounts by node key.
	 *
	 * @return void
	 */
	private function index(array $nodes, array $amounts): void {
		$parents = $this->indexNodes(nodes: $nodes);
		$this->link(parents: $this->indexAmounts(amounts: $amounts, parents: $parents));
	}//end index()

	/**
	 * Keep each node's label and parent; a node without a key, or a repeated key, is skipped.
	 *
	 * @param list<array<string, mixed>> $nodes The tree's nodes.
	 *
	 * @return array<string, string> Parent key by node key, '' for none.
	 */
	private function indexNodes(array $nodes): array {
		$parents = [];
		foreach ($nodes as $node) {
			$key = (string)($node['key'] ?? '');
			if ($key === '' || isset($this->labels[$key]) === true) {
				continue;
			}

			$this->labels[$key] = self::labelOf(node: $node, key: $key);
			$parents[$key]      = (string)($node['parent'] ?? '');
		}

		return $parents;
	}//end indexNodes()

	/**
	 * A node's caption: its label, or its key when the label is empty.
	 *
	 * @param array<string, mixed> $node The node.
	 * @param string               $key  The node's key.
	 *
	 * @return string The caption.
	 */
	private static function labelOf(array $node, string $key): string {
		$label = (string)($node['label'] ?? '');
		if ($label === '') {
			return $key;
		}

		return $label;
	}//end labelOf()

	/**
	 * Keep each amount; a booked key the tree lacks becomes a root labelled with its key.
	 *
	 * @param array<string, int|float|null> $amounts The amounts by node key.
	 * @param array<string, string>         $parents Parent key by node key.
	 *
	 * @return array<string, string> The parents, with the booked keys the tree lacks as roots.
	 */
	private function indexAmounts(array $amounts, array $parents): array {
		foreach ($amounts as $key => $amount) {
			$key = (string)$key;
			$this->amounts[$key] = (float)($amount ?? 0);
			if (isset($this->labels[$key]) === false) {
				$this->labels[$key] = $key;
				$parents[$key]      = '';
			}
		}

		return $parents;
	}//end indexAmounts()

	/**
	 * Build the child lists: a node whose parent is missing or lies on a cycle becomes a root.
	 *
	 * @param array<string, string> $parents Parent key by node key, '' for none.
	 *
	 * @return void
	 */
	private function link(array $parents): void {
		foreach ($parents as $key => $parent) {
			$key = (string)$key;
			if ($parent === '' || isset($parents[$parent]) === false || self::onCycle(key: $key, parents: $parents) === true) {
				$parent = self::ROOTS;
			}

			$this->children[$parent][] = $key;
		}

		$this->sortSiblings();
	}//end link()

	/**
	 * Sort every child list in natural key order: 2 before 10, so a chart of accounts reads the way its users expect.
	 *
	 * @return void
	 */
	private function sortSiblings(): void {
		foreach (array_keys($this->children) as $parent) {
			usort($this->children[$parent], static fn (string $a, string $b): int => strnatcmp($a, $b));
		}
	}//end sortSiblings()

	/**
	 * Whether following the parents from a node comes back to it.
	 *
	 * @param string                $key     The node.
	 * @param array<string, string> $parents Parent key by node key.
	 *
	 * @return bool True on a cycle.
	 */
	private static function onCycle(string $key, array $parents): bool {
		$seen = [$key => true];
		$at   = $parents[$key] ?? '';
		while ($at !== '' && isset($parents[$at]) === true) {
			if ($at === $key) {
				return true;
			}

			if (isset($seen[$at]) === true) {
				// A cycle further up: this node only hangs below it and keeps its parent.
				return false;
			}

			$seen[$at] = true;
			$at        = $parents[$at];
		}

		return false;
	}//end onCycle()

	/**
	 * Add a node's row and its children's rows; answer the node's value.
	 *
	 * A node deeper than the depth limit adds no row, but its value still counts
	 * in its ancestor's value.
	 *
	 * @param array{key: string, level: int, sign: int|float} $node The node, its level and the sign it inherits.
	 * @param list<array<string, mixed>>                      $rows The rows so far.
	 *
	 * @return float The node's signed amount plus its children's values.
	 */
	private function walk(array $node, array &$rows): float {
		$key  = $node['key'];
		$sign = $this->signOf(key: $key, inherited: $node['sign']);
		$at   = count($rows);
		if ($this->shown(level: $node['level']) === true) {
			$rows[] = ['key' => $key, 'label' => $this->labels[$key], 'level' => $node['level'], 'value' => 0.0];
		}

		$value = (float)$sign * ($this->amounts[$key] ?? 0.0);
		$value += $this->childrenValue(node: ['key' => $key, 'level' => $node['level'], 'sign' => $sign], rows: $rows);
		if (isset($rows[$at]) === true) {
			$rows[$at]['value'] = $value;
		}

		return $value;
	}//end walk()

	/**
	 * Walk a node's children one level down; answer the sum of their values.
	 *
	 * @param array{key: string, level: int, sign: int} $node The parent, its level and its sign.
	 * @param list<array<string, mixed>>                $rows The rows so far.
	 *
	 * @return float The children's values.
	 */
	private function childrenValue(array $node, array &$rows): float {
		$value = 0.0;
		foreach ($this->children[$node['key']] ?? [] as $child) {
			$value += $this->walk(node: ['key' => $child, 'level' => ($node['level'] + 1), 'sign' => $node['sign']], rows: $rows);
		}

		return $value;
	}//end childrenValue()

	/**
	 * The sign of a node: its own rule, else the one it inherits.
	 *
	 * @param string    $key       The node.
	 * @param int|float $inherited The sign of its parent.
	 *
	 * @return int The sign, 1 or -1.
	 */
	private function signOf(string $key, int|float $inherited): int {
		$own = ($this->options['signs'][$key] ?? $inherited);
		if ((float)$own < 0) {
			return -1;
		}

		return 1;
	}//end signOf()

	/**
	 * Whether a level is within the depth limit.
	 *
	 * @param int $level The level, 1 for a root.
	 *
	 * @return bool True when the row is shown.
	 */
	private function shown(int $level): bool {
		$depth = ($this->options['depth'] ?? null);
		if ($depth === null) {
			return true;
		}

		return $level <= max(1, (int)$depth);
	}//end shown()
}//end class
