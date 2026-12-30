<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for value-object methods no test named: RateOperands::hasNull,
 * ConceptBranch::depthLimit (the hierarchy default when none is given) and
 * RbacOperatorTerm::operandIsList (only a list, not a map).
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\MagicMapper\RbacOperatorTerm;
use OCA\OpenRegister\Service\Calculation\RateOperands;
use OCA\OpenRegister\Service\Vocabulary\ConceptBranch;
use OCA\OpenRegister\Service\Vocabulary\ConceptHierarchy;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Calculation\RateOperands::class)]
#[CoversClass(\OCA\OpenRegister\Service\Vocabulary\ConceptBranch::class)]
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\RbacOperatorTerm::class)]
final class OperandValueObjectsTest extends TestCase {

	public function testRateOperandsHasNullWhenEitherSideIsNull(): void {
		$this->assertTrue((new RateOperands(null, [[0, 1]]))->hasNull());
		$this->assertTrue((new RateOperands(5, null))->hasNull());
		$this->assertTrue((new RateOperands(null, null))->hasNull());
		$this->assertFalse((new RateOperands(0, []))->hasNull());
		$this->assertFalse((new RateOperands('', [[0, 1]]))->hasNull());
	}

	public function testConceptBranchDepthLimit(): void {
		$this->assertSame(ConceptHierarchy::DEFAULT_MAX_DEPTH, (new ConceptBranch('root', []))->depthLimit());
		$this->assertSame(5, (new ConceptBranch('root', []))->depthLimit());
		$this->assertSame(2, (new ConceptBranch('root', [], 2))->depthLimit());
		$this->assertSame(0, (new ConceptBranch('root', [], 0))->depthLimit());
	}

	public function testOperandIsListOnlyForAList(): void {
		$this->assertTrue((new RbacOperatorTerm('$in', ['a', 'b']))->operandIsList());
		$this->assertTrue((new RbacOperatorTerm('$in', []))->operandIsList());
		$this->assertFalse((new RbacOperatorTerm('$in', [1 => 'a', 0 => 'b']))->operandIsList());
		$this->assertFalse((new RbacOperatorTerm('$eq', ['$ref' => 'x']))->operandIsList());
		$this->assertFalse((new RbacOperatorTerm('$eq', 'a,b'))->operandIsList());
		$this->assertFalse((new RbacOperatorTerm(0, null))->operandIsList());
	}
}
