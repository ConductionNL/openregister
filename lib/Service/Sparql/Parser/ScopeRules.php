<?php

/**
 * OpenRegister ScopeRules.
 *
 * The variable scope rules of SPARQL 1.1 that the grammar alone does not enforce.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sparql\Parser
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-A.4
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Sparql\Parser;

/**
 * In-scope variables of an algebra node (SPARQL 1.1 section 18.2.1) and the checks built on them:
 * a SELECT expression may not rebind a variable in scope, a grouped query projects only
 * grouping keys and aggregates, and a trailing VALUES may not name a SELECT expression's variable.
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-A.4
 */
final class ScopeRules {

	/**
	 * Collects variable names.
	 *
	 * @var VariableNames
	 */
	private readonly VariableNames $names;

	/**
	 * Build the rules.
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-A.4
	 */
	public function __construct() {
		$this->names = new VariableNames();
	}//end __construct()

	/**
	 * The variables in scope after a node.
	 *
	 * @param array<string,mixed> $node An algebra node.
	 *
	 * @return list<string>
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-A.4
	 */
	public function inScope(array $node): array {
		$names = match ($node['op']) {
			'bgp' => $this->names->in(value: $node['triples']),
			'path' => $this->names->in(value: [$node['subject'], $node['object']]),
			'values' => $node['vars'],
			default => $this->compositeScope(node: $node),
		};

		return array_values(array_unique($names));
	}//end inScope()

	/**
	 * The scope of a node over other patterns.
	 *
	 * @param array<string,mixed> $node An algebra node.
	 *
	 * @return list<string>
	 */
	private function compositeScope(array $node): array {
		return match ($node['op']) {
			'join', 'leftjoin', 'union' => array_merge($this->inScope(node: $node['args'][0]), $this->inScope(node: $node['args'][1])),
			'minus' => $this->inScope(node: $node['args'][0]),
			'group' => $this->groupKeys(group: $node),
			default => $this->wrapperScope(node: $node),
		};
	}//end compositeScope()

	/**
	 * The scope of a node around one pattern: what it adds to it, or what it keeps.
	 *
	 * @param array<string,mixed> $node An algebra node with a `pattern`.
	 *
	 * @return list<string>
	 */
	private function wrapperScope(array $node): array {
		return match ($node['op']) {
			'extend' => array_merge($this->inScope(node: $node['pattern']), [$node['var']]),
			'graph', 'service' => array_merge($this->names->in(value: [($node['name'] ?? $node['endpoint'])]), $this->inScope(node: $node['pattern'])),
			'project' => ($node['vars'] ?? $this->inScope(node: $node['pattern'])),
			default => $this->inScope(node: $node['pattern']),
		};
	}//end wrapperScope()

	/**
	 * What is wrong with a projection: SELECT * over a grouped query, a projected variable that is
	 * not a grouping key, or a SELECT expression that rebinds a variable in scope; null when nothing is.
	 *
	 * @param list<array<string,mixed>>|null $projection The projection, null for `*`.
	 * @param array<string,mixed>            $scope      `where` (the WHERE pattern), `algebra` (the query), `supplied` (trailing VALUES).
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-A.4
	 */
	public function checkProjection(?array $projection, array $scope): ?string {
		$group = $this->find(node: $scope['algebra'], op: 'group');
		if ($group !== null) {
			$problem = $this->checkGrouped(projection: $projection, keys: array_merge($this->groupKeys(group: $group), ($scope['supplied'] ?? [])));
			if ($problem !== null) {
				return $problem;
			}
		}

		return $this->checkRebinds(projection: ($projection ?? []), bound: $this->inScope(node: $scope['where']));
	}//end checkProjection()

	/**
	 * A grouped query projects no `*` and no variable outside its keys; the problem, or null.
	 *
	 * @param list<array<string,mixed>>|null $projection The projection, null for `*`.
	 * @param list<string>                   $keys       The grouping keys and trailing VALUES variables.
	 *
	 * @return string|null
	 */
	private function checkGrouped(?array $projection, array $keys): ?string {
		if ($projection === null) {
			return 'SELECT * is not allowed with GROUP BY or an aggregate';
		}

		$ungrouped = self::ungrouped(projection: $projection, keys: $keys);
		if ($ungrouped === []) {
			return null;
		}

		return sprintf('?%s is projected but is not a GROUP BY key', $ungrouped[0]);
	}//end checkGrouped()

	/**
	 * The plain projected variables that are not grouping keys, in order.
	 *
	 * @param list<array<string,mixed>> $projection The projection.
	 * @param list<string>              $keys       The grouping keys and trailing VALUES variables.
	 *
	 * @return list<string>
	 */
	private static function ungrouped(array $projection, array $keys): array {
		$plain = array_column(array_filter($projection, static fn (array $item): bool => $item['expr'] === null), 'var');

		return array_values(array_diff($plain, $keys));
	}//end ungrouped()

	/**
	 * A SELECT expression binds no variable already in scope or projected before it; the problem, or null.
	 *
	 * @param list<array<string,mixed>> $projection The projection.
	 * @param list<string>              $bound      The variables in scope in the WHERE clause.
	 *
	 * @return string|null
	 */
	private function checkRebinds(array $projection, array $bound): ?string {
		foreach ($projection as $item) {
			if ($item['expr'] !== null && in_array($item['var'], $bound, true) === true) {
				return sprintf('(... AS ?%s) rebinds a variable that is already in scope', $item['var']);
			}

			$bound[] = $item['var'];
		}

		return null;
	}//end checkRebinds()

	/**
	 * A trailing VALUES may not name a variable a SELECT expression binds; the problem, or null.
	 *
	 * @param array<string,mixed> $algebra The query's algebra.
	 * @param array<string,mixed> $values  The VALUES node.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-A.4
	 */
	public function checkTrailingValues(array $algebra, array $values): ?string {
		$clash = array_intersect($values['vars'], $this->selectedVariables(algebra: $algebra));
		if ($clash === []) {
			return null;
		}

		return sprintf('VALUES names ?%s, which a SELECT expression binds', reset($clash));
	}//end checkTrailingValues()

	/**
	 * The variables the SELECT expressions bind, above any grouping.
	 *
	 * @param array<string,mixed> $algebra The query's algebra.
	 *
	 * @return list<string>
	 */
	private function selectedVariables(array $algebra): array {
		$selected = [];
		for ($node = $algebra; isset($node['pattern']) === true && $node['op'] !== 'group'; $node = $node['pattern']) {
			if (($node['select'] ?? false) === true) {
				$selected[] = $node['var'];
			}
		}

		return $selected;
	}//end selectedVariables()

	/**
	 * The grouping keys of a group node: plain variables and `(expr AS ?v)` variables.
	 *
	 * @param array<string,mixed> $group The group node.
	 *
	 * @return list<string>
	 */
	private function groupKeys(array $group): array {
		$keys = [];
		foreach ($group['by'] as $condition) {
			if (($condition['type'] ?? '') === 'var') {
				$keys[] = $condition['value'];
			}

			if (($condition['op'] ?? '') === 'as') {
				$keys[] = $condition['var'];
			}
		}

		return $keys;
	}//end groupKeys()

	/**
	 * The first node of an operator along the pattern chain, or null.
	 *
	 * @param array<string,mixed> $node The top node.
	 * @param string              $op   The operator.
	 *
	 * @return array<string,mixed>|null
	 */
	private function find(array $node, string $op): ?array {
		while ($node['op'] !== $op) {
			if (isset($node['pattern']) === false) {
				return null;
			}

			$node = $node['pattern'];
		}

		return $node;
	}//end find()

}//end class
