<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Service\Object\DottedParamTree;
use PHPUnit\Framework\TestCase;

/**
 * DottedParamTree rebuilds the nested parameters PHP flattened into underscores.
 */
final class DottedParamTreeTest extends TestCase {

	public function testSetKeepsTheKeyAsItIs(): void {
		$tree = new DottedParamTree();
		$tree->set(key: 'owner_name', value: 'ann');

		$this->assertSame(['owner_name' => 'ann'], $tree->params);
	}//end testSetKeepsTheKeyAsItIs()

	public function testNestSpellsThePathFromTheUnderscores(): void {
		$tree = new DottedParamTree();
		$tree->nest(key: 'address_city_name', value: 'Utrecht');
		$tree->nest(key: 'address_street', value: 'Oudegracht');

		$this->assertSame(['address' => ['city' => ['name' => 'Utrecht'], 'street' => 'Oudegracht']], $tree->params);
	}//end testNestSpellsThePathFromTheUnderscores()

	public function testNestReplacesAScalarMetOnTheWay(): void {
		$tree = new DottedParamTree();
		$tree->set(key: 'address', value: 'unknown');
		$tree->nest(key: 'address_city', value: 'Delft');

		$this->assertSame(['address' => ['city' => 'Delft']], $tree->params);
	}//end testNestReplacesAScalarMetOnTheWay()

	public function testNestWithoutUnderscoreSetsATopLevelKey(): void {
		$tree = new DottedParamTree();
		$tree->nest(key: 'status', value: ['open', 'closed']);

		$this->assertSame(['status' => ['open', 'closed']], $tree->params);
	}//end testNestWithoutUnderscoreSetsATopLevelKey()

	public function testALaterValueOverwritesTheEarlierOneAtTheSamePath(): void {
		$tree = new DottedParamTree();
		$tree->nest(key: 'a_b', value: 1);
		$tree->nest(key: 'a_b', value: 2);

		$this->assertSame(['a' => ['b' => 2]], $tree->params);
	}//end testALaterValueOverwritesTheEarlierOneAtTheSamePath()

	public function testNestReplacesAScalarInTheMiddleOfADeeperPath(): void {
		$tree = new DottedParamTree();
		$tree->nest(key: 'a_b', value: 'flat');
		$tree->nest(key: 'a_b_c', value: 1);
		$tree->nest(key: 'a_d', value: 2);

		$this->assertSame(['a' => ['b' => ['c' => 1], 'd' => 2]], $tree->params);
	}//end testNestReplacesAScalarInTheMiddleOfADeeperPath()
}//end class
