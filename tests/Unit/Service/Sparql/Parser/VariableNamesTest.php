<?php

/**
 * OpenRegister VariableNamesTest.
 *
 * The variable names collected from a SPARQL term, expression or pattern.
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

use OCA\OpenRegister\Service\Sparql\Parser\VariableNames;
use PHPUnit\Framework\TestCase;

/**
 * Scenarios of the variable name collector (task A.4).
 */
final class VariableNamesTest extends TestCase {

	/**
	 * A variable term is its own name.
	 *
	 * @return void
	 */
	public function testAVariableTermIsItsName(): void {
		$this->assertSame(expected: ['s'], actual: (new VariableNames())->in(value: ['type' => 'var', 'value' => 's']));
	}//end testAVariableTermIsItsName()

	/**
	 * Nested values give every variable once, in order of first appearance, and skip other terms.
	 *
	 * @return void
	 */
	public function testNestedValuesGiveEachVariableOnceInOrder(): void {
		$triples = [
			[['type' => 'var', 'value' => 's'], ['type' => 'iri', 'value' => 'http://p'], ['type' => 'var', 'value' => 'o']],
			[['type' => 'var', 'value' => 'o'], ['type' => 'iri', 'value' => 'http://q'], ['type' => 'var', 'value' => 'z']],
		];

		$this->assertSame(expected: ['s', 'o', 'z'], actual: (new VariableNames())->in(value: $triples));
	}//end testNestedValuesGiveEachVariableOnceInOrder()

	/**
	 * A scalar, null or a value without variables gives no names.
	 *
	 * @return void
	 */
	public function testAValueWithoutVariablesGivesNone(): void {
		$names = new VariableNames();

		$this->assertSame(expected: [], actual: $names->in(value: 'var'));
		$this->assertSame(expected: [], actual: $names->in(value: null));
		$this->assertSame(expected: [], actual: $names->in(value: ['type' => 'literal', 'value' => 'x']));
	}//end testAValueWithoutVariablesGivesNone()
}//end class
