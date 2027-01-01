<?php

/**
 * OpenRegister ScopeRulesTest.
 *
 * The SPARQL 1.1 variable scope rules checked after parsing.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Sparql\Parser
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

namespace OCA\OpenRegister\Tests\Unit\Service\Sparql\Parser;

use OCA\OpenRegister\Service\Sparql\Parser\ScopeRules;
use PHPUnit\Framework\TestCase;

/**
 * Scenarios of the scope rules (SPARQL 1.1 section 18.2.1, task A.4).
 */
final class ScopeRulesTest extends TestCase {

	/**
	 * A variable term.
	 *
	 * @param string $name The variable name.
	 *
	 * @return array<string,string>
	 */
	private static function variable(string $name): array {
		return ['type' => 'var', 'value' => $name];
	}//end variable()

	/**
	 * A BGP of one triple `?s <p> ?o` over the given names.
	 *
	 * @param string $subject The subject variable.
	 * @param string $object  The object variable.
	 *
	 * @return array<string,mixed>
	 */
	private static function bgp(string $subject, string $object): array {
		return ['op' => 'bgp', 'triples' => [[self::variable(name: $subject), ['type' => 'iri', 'value' => 'http://p'], self::variable(name: $object)]]];
	}//end bgp()

	/**
	 * A join, a left join and a union bring both sides into scope; a MINUS only its left side.
	 *
	 * @return void
	 */
	public function testCompositeNodesScopeTheirOperands(): void {
		$rules = new ScopeRules();
		$left  = self::bgp(subject: 's', object: 'o');
		$right = self::bgp(subject: 's', object: 'z');

		foreach (['join', 'leftjoin', 'union'] as $op) {
			$this->assertSame(expected: ['s', 'o', 'z'], actual: $rules->inScope(node: ['op' => $op, 'args' => [$left, $right]]), message: $op);
		}

		$this->assertSame(expected: ['s', 'o'], actual: $rules->inScope(node: ['op' => 'minus', 'args' => [$left, $right]]));
	}//end testCompositeNodesScopeTheirOperands()

	/**
	 * An extend adds its variable, a GRAPH its graph variable, a VALUES its variables, a filter keeps its pattern's.
	 *
	 * @return void
	 */
	public function testWrapperNodesAddOrKeepVariables(): void {
		$rules   = new ScopeRules();
		$pattern = self::bgp(subject: 's', object: 'o');

		$this->assertSame(expected: ['s', 'o', 'x'], actual: $rules->inScope(node: ['op' => 'extend', 'var' => 'x', 'expr' => [], 'pattern' => $pattern]));
		$graph   = ['op' => 'graph', 'name' => self::variable(name: 'g'), 'pattern' => $pattern];
		$this->assertSame(expected: ['g', 's', 'o'], actual: $rules->inScope(node: $graph));
		$this->assertSame(expected: ['s', 'o'], actual: $rules->inScope(node: ['op' => 'filter', 'expr' => [], 'pattern' => $pattern]));
		$this->assertSame(expected: ['a', 'b'], actual: $rules->inScope(node: ['op' => 'values', 'vars' => ['a', 'b'], 'rows' => []]));
	}//end testWrapperNodesAddOrKeepVariables()

	/**
	 * A projection scopes only its own variables; a group only its keys.
	 *
	 * @return void
	 */
	public function testProjectAndGroupScopeOnlyWhatTheyKeep(): void {
		$rules   = new ScopeRules();
		$pattern = self::bgp(subject: 's', object: 'o');
		$group   = ['op' => 'group', 'by' => [self::variable(name: 's'), ['op' => 'as', 'var' => 'k', 'expr' => []]], 'pattern' => $pattern];

		$this->assertSame(expected: ['s'], actual: $rules->inScope(node: ['op' => 'project', 'vars' => ['s'], 'pattern' => $pattern]));
		$this->assertSame(expected: ['s', 'k'], actual: $rules->inScope(node: $group));
	}//end testProjectAndGroupScopeOnlyWhatTheyKeep()

	/**
	 * A grouped query refuses `SELECT *` and an ungrouped plain variable, and accepts keys and VALUES variables.
	 *
	 * @return void
	 */
	public function testAGroupedProjectionKeepsToItsKeys(): void {
		$rules   = new ScopeRules();
		$where   = self::bgp(subject: 's', object: 'o');
		$algebra = ['op' => 'project', 'pattern' => ['op' => 'group', 'by' => [self::variable(name: 's')], 'pattern' => $where]];
		$scope   = ['where' => $where, 'algebra' => $algebra, 'supplied' => ['v']];

		$this->assertSame(
			expected: 'SELECT * is not allowed with GROUP BY or an aggregate',
			actual: $rules->checkProjection(projection: null, scope: $scope)
		);
		$this->assertSame(
			expected: '?o is projected but is not a GROUP BY key',
			actual: $rules->checkProjection(projection: [['var' => 's', 'expr' => null], ['var' => 'o', 'expr' => null]], scope: $scope)
		);
		$this->assertNull(actual: $rules->checkProjection(projection: [['var' => 's', 'expr' => null], ['var' => 'v', 'expr' => null]], scope: $scope));
	}//end testAGroupedProjectionKeepsToItsKeys()

	/**
	 * A SELECT expression may not bind a variable in scope in WHERE, nor one projected before it.
	 *
	 * @return void
	 */
	public function testASelectExpressionMayNotRebind(): void {
		$rules = new ScopeRules();
		$where = self::bgp(subject: 's', object: 'o');
		$scope = ['where' => $where, 'algebra' => ['op' => 'project', 'pattern' => $where]];
		$expr  = ['type' => 'literal', 'value' => '1'];

		$this->assertSame(
			expected: '(... AS ?o) rebinds a variable that is already in scope',
			actual: $rules->checkProjection(projection: [['var' => 'o', 'expr' => $expr]], scope: $scope)
		);
		$this->assertSame(
			expected: '(... AS ?x) rebinds a variable that is already in scope',
			actual: $rules->checkProjection(projection: [['var' => 'x', 'expr' => $expr], ['var' => 'x', 'expr' => $expr]], scope: $scope)
		);
		$this->assertNull(actual: $rules->checkProjection(projection: [['var' => 's', 'expr' => null], ['var' => 'x', 'expr' => $expr]], scope: $scope));
		$this->assertNull(actual: $rules->checkProjection(projection: null, scope: $scope));
	}//end testASelectExpressionMayNotRebind()

	/**
	 * A trailing VALUES may not name a variable a SELECT expression binds, but may name any other.
	 *
	 * @return void
	 */
	public function testATrailingValuesMayNotNameASelectedVariable(): void {
		$rules   = new ScopeRules();
		$where   = self::bgp(subject: 's', object: 'o');
		$extend  = ['op' => 'extend', 'var' => 'x', 'expr' => [], 'pattern' => $where, 'select' => true];
		$algebra = ['op' => 'project', 'vars' => ['s', 'x'], 'pattern' => $extend];

		$this->assertSame(
			expected: 'VALUES names ?x, which a SELECT expression binds',
			actual: $rules->checkTrailingValues(algebra: $algebra, values: ['op' => 'values', 'vars' => ['x'], 'rows' => []])
		);
		$this->assertNull(actual: $rules->checkTrailingValues(algebra: $algebra, values: ['op' => 'values', 'vars' => ['s'], 'rows' => []]));

		// A BIND inside WHERE is no SELECT expression.
		$bind = ['op' => 'project', 'vars' => ['x'], 'pattern' => ['op' => 'extend', 'var' => 'x', 'expr' => [], 'pattern' => $where]];
		$this->assertNull(actual: $rules->checkTrailingValues(algebra: $bind, values: ['op' => 'values', 'vars' => ['x'], 'rows' => []]));
	}//end testATrailingValuesMayNotNameASelectedVariable()
}//end class
