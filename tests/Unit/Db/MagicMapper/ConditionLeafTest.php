<?php

/**
 * ConditionLeafTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use OCA\OpenRegister\Db\MagicMapper\ConditionLeaf;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A condition leaf reads as a flat filter: the bare value for equality, an operator map for anything else.
 */
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\ConditionLeaf::class)]
class ConditionLeafTest extends TestCase {

	public function testEqualityIsTheBareValue(): void {
		$leaf = new ConditionLeaf(field: 'status', operator: 'eq', value: 'open', path: '$.and[0]');

		$this->assertSame(['status' => 'open'], $leaf->asFlatFilter());
	}//end testEqualityIsTheBareValue()

	public function testAnotherOperatorIsAnOperatorMap(): void {
		$this->assertSame(['amount' => ['gte' => 100]], (new ConditionLeaf(field: 'amount', operator: 'gte', value: 100, path: '$'))->asFlatFilter());
		$leaf = new ConditionLeaf(field: 'tags', operator: 'in', value: ['a', 'b'], path: '$');
		$this->assertSame(['tags' => ['in' => ['a', 'b']]], $leaf->asFlatFilter());
	}//end testAnotherOperatorIsAnOperatorMap()

	public function testAnArrayValueUnderEqualityStaysTheValue(): void {
		$this->assertSame(['tags' => ['a', 'b']], (new ConditionLeaf(field: 'tags', operator: 'eq', value: ['a', 'b'], path: '$'))->asFlatFilter());
	}//end testAnArrayValueUnderEqualityStaysTheValue()
}//end class
