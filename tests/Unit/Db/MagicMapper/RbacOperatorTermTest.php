<?php

/**
 * RbacOperatorTermTest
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

use OCA\OpenRegister\Db\MagicMapper\RbacOperatorTerm;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * An RBAC operator term knows whether its operand is a list of values.
 */
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\RbacOperatorTerm::class)]
class RbacOperatorTermTest extends TestCase {

	public function testAListOperandIsAList(): void {
		$this->assertTrue((new RbacOperatorTerm(operator: '$in', operand: ['a', 'b']))->operandIsList());
		$this->assertTrue((new RbacOperatorTerm(operator: '$in', operand: []))->operandIsList());
	}//end testAListOperandIsAList()

	public function testAMapOrAScalarIsNotAList(): void {
		$this->assertFalse((new RbacOperatorTerm(operator: '$eq', operand: ['name' => 'a']))->operandIsList());
		$this->assertFalse((new RbacOperatorTerm(operator: '$eq', operand: [1 => 'a', 2 => 'b']))->operandIsList());
		$this->assertFalse((new RbacOperatorTerm(operator: '$eq', operand: 'a'))->operandIsList());
		$this->assertFalse((new RbacOperatorTerm(operator: 0, operand: null))->operandIsList());
	}//end testAMapOrAScalarIsNotAList()
}//end class
