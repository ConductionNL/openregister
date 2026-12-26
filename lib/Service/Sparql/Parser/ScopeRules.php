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
	 * The variables in scope after a node.
	 *
	 * @param array<string,mixed> $node An algebra node.
	 *
	 * @return list<string>
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-A.4
	 */
	public static function inScope(array $node): array {
		$names = match ($node['op']) {
			'bgp' => self::termVariables(value: $node['triples']),
			'path' => self::termVariables(value: [$node['subject'], $node['object']]),
			'values' => $node['vars'],
			'extend' => array_merge(self::inScope(node: $node['pattern']), [$node['var']]),
			'graph', 'service' => array_merge(
				self::termVariables(value: [($node['name'] ?? $node['endpoint'])]),
				self::inScope(node: $node['pattern'])
			),
			'minus' => self::inScope(node: $node['args'][0]),
			'join', 'leftjoin', 'union' => array_merge(self::inScope(node: $node['args'][0]), self::inScope(node: $node['args'][1])),
			'group' => self::groupKeys(group: $node),
			'project' => ($node['vars'] ?? self::inScope(node: $node['pattern'])),
			default => self::inScope(node: $node['pattern']),
		};

		return array_values(array_unique($names));
	}//end inScope()

	/**
	 * Refuse SELECT * over a grouped query, a projected variable that is not a grouping key,
	 * and a SELECT expression that rebinds a variable in scope.
	 *
	 * @param list<array<string,mixed>>|null $projection The projection, null for `*`.
	 * @param array<string,mixed>            $scope      `where` (the WHERE pattern), `algebra` (the query), `supplied` (trailing VALUES).
	 * @param Token                          $at         Where to report an error.
	 *
	 * @return void
	 *
	 * @throws SparqlSyntaxException On the first broken rule.
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-A.4
	 */
	public static function checkProjection(?array $projection, array $scope, Token $at): void {
		$group = self::find(node: $scope['algebra'], op: 'group');
		if ($group !== null && $projection === null) {
			throw self::error(problem: 'SELECT * is not allowed with GROUP BY or an aggregate', at: $at);
		}

		$bound = self::inScope(node: $scope['where']);
		foreach (($projection ?? []) as $item) {
			$keys = array_merge(self::groupKeys(group: ($group ?? ['by' => []])), ($scope['supplied'] ?? []));
			if ($item['expr'] === null && $group !== null && in_array($item['var'], $keys, true) === false) {
				throw self::error(problem: sprintf('?%s is projected but is not a GROUP BY key', $item['var']), at: $at);
			}

			if ($item['expr'] !== null && in_array($item['var'], $bound, true) === true) {
				throw self::error(problem: sprintf('(... AS ?%s) rebinds a variable that is already in scope', $item['var']), at: $at);
			}

			$bound[] = $item['var'];
		}
	}//end checkProjection()

	/**
	 * Refuse a trailing VALUES that names a variable a SELECT expression binds.
	 *
	 * @param array<string,mixed> $algebra The query's algebra.
	 * @param array<string,mixed> $values  The VALUES node.
	 * @param Token               $at      Where to report an error.
	 *
	 * @return void
	 *
	 * @throws SparqlSyntaxException When the VALUES names such a variable.
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-A.4
	 */
	public static function checkTrailingValues(array $algebra, array $values, Token $at): void {
		$selected = [];
		$node     = $algebra;
		while (isset($node['pattern']) === true && $node['op'] !== 'group') {
			if ($node['op'] === 'extend' && ($node['select'] ?? false) === true) {
				$selected[] = $node['var'];
			}

			$node = $node['pattern'];
		}

		$clash = array_intersect($values['vars'], $selected);
		if ($clash !== []) {
			throw self::error(problem: sprintf('VALUES names ?%s, which a SELECT expression binds', reset($clash)), at: $at);
		}
	}//end checkTrailingValues()

	/**
	 * The grouping keys of a group node: plain variables and `(expr AS ?v)` variables.
	 *
	 * @param array<string,mixed> $group The group node.
	 *
	 * @return list<string>
	 */
	private static function groupKeys(array $group): array {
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
	private static function find(array $node, string $op): ?array {
		while ($node['op'] !== $op) {
			if (isset($node['pattern']) === false) {
				return null;
			}

			$node = $node['pattern'];
		}

		return $node;
	}//end find()

	/**
	 * The variable names among terms, nested to any depth.
	 *
	 * @param mixed $value Terms or lists of terms.
	 *
	 * @return list<string>
	 */
	private static function termVariables(mixed $value): array {
		if (is_array($value) === false) {
			return [];
		}

		if (($value['type'] ?? '') === 'var') {
			return [$value['value']];
		}

		$names = [];
		foreach ($value as $child) {
			$names = array_merge($names, self::termVariables(value: $child));
		}

		return $names;
	}//end termVariables()

	/**
	 * A syntax error at a token.
	 *
	 * @param string $problem What is wrong.
	 * @param Token  $at      The token.
	 *
	 * @return SparqlSyntaxException
	 */
	private static function error(string $problem, Token $at): SparqlSyntaxException {
		return new SparqlSyntaxException(problem: $problem, sparqlLine: $at->line, sparqlColumn: $at->column);
	}//end error()
}//end class
