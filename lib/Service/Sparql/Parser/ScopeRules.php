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
	public function inScope(array $node): array {
		$names = match ($node['op']) {
			'bgp' => $this->termVariables(value: $node['triples']),
			'path' => $this->termVariables(value: [$node['subject'], $node['object']]),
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
			'graph', 'service' => array_merge($this->termVariables(value: [($node['name'] ?? $node['endpoint'])]), $this->inScope(node: $node['pattern'])),
			'project' => ($node['vars'] ?? $this->inScope(node: $node['pattern'])),
			default => $this->inScope(node: $node['pattern']),
		};
	}//end wrapperScope()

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
	public function checkProjection(?array $projection, array $scope, Token $at): void {
		$group = $this->find(node: $scope['algebra'], op: 'group');
		if ($group !== null) {
			$keys = array_merge($this->groupKeys(group: $group), ($scope['supplied'] ?? []));
			$this->checkGrouped(projection: $projection, keys: $keys, at: $at);
		}

		$this->checkRebinds(projection: ($projection ?? []), bound: $this->inScope(node: $scope['where']), at: $at);
	}//end checkProjection()

	/**
	 * A grouped query projects no `*` and no variable outside its keys.
	 *
	 * @param list<array<string,mixed>>|null $projection The projection, null for `*`.
	 * @param list<string>                   $keys       The grouping keys and trailing VALUES variables.
	 * @param Token                          $at         Where to report an error.
	 *
	 * @return void
	 *
	 * @throws SparqlSyntaxException On the first broken rule.
	 */
	private function checkGrouped(?array $projection, array $keys, Token $at): void {
		if ($projection === null) {
			throw $this->error(problem: 'SELECT * is not allowed with GROUP BY or an aggregate', at: $at);
		}

		foreach ($projection as $item) {
			if ($item['expr'] === null && in_array($item['var'], $keys, true) === false) {
				throw $this->error(problem: sprintf('?%s is projected but is not a GROUP BY key', $item['var']), at: $at);
			}
		}
	}//end checkGrouped()

	/**
	 * A SELECT expression binds no variable that is already in scope or projected before it.
	 *
	 * @param list<array<string,mixed>> $projection The projection.
	 * @param list<string>              $bound      The variables in scope in the WHERE clause.
	 * @param Token                     $at         Where to report an error.
	 *
	 * @return void
	 *
	 * @throws SparqlSyntaxException On the first rebinding.
	 */
	private function checkRebinds(array $projection, array $bound, Token $at): void {
		foreach ($projection as $item) {
			if ($item['expr'] !== null && in_array($item['var'], $bound, true) === true) {
				throw $this->error(problem: sprintf('(... AS ?%s) rebinds a variable that is already in scope', $item['var']), at: $at);
			}

			$bound[] = $item['var'];
		}
	}//end checkRebinds()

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
	public function checkTrailingValues(array $algebra, array $values, Token $at): void {
		$clash = array_intersect($values['vars'], $this->selectedVariables(algebra: $algebra));
		if ($clash !== []) {
			throw $this->error(problem: sprintf('VALUES names ?%s, which a SELECT expression binds', reset($clash)), at: $at);
		}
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

	/**
	 * The variable names among terms, nested to any depth.
	 *
	 * @param mixed $value Terms or lists of terms.
	 *
	 * @return list<string>
	 */
	private function termVariables(mixed $value): array {
		if (is_array($value) === false) {
			return [];
		}

		if (($value['type'] ?? '') === 'var') {
			return [$value['value']];
		}

		$names = [];
		foreach ($value as $child) {
			$names = array_merge($names, $this->termVariables(value: $child));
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
	private function error(string $problem, Token $at): SparqlSyntaxException {
		return new SparqlSyntaxException(problem: $problem, sparqlLine: $at->line, sparqlColumn: $at->column);
	}//end error()
}//end class
