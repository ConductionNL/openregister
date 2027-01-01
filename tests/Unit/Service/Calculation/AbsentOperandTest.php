<?php

/**
 * The operand a calculation could not read.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Calculation
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Calculation;

use OCA\OpenRegister\Service\Calculation\AbsentOperand;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/flow-engine/spec.md#requirement-a-rule-evaluation-records-the-operand-that-decided-it-req-reo-002
 */
#[CoversClass(\OCA\OpenRegister\Service\Calculation\AbsentOperand::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class AbsentOperandTest extends TestCase {

	public function testAMissingPropertyIsNamed(): void {
		$this->assertSame('ontvangstdatum', (new AbsentOperand())->firstIn(payload: [], names: ['ontvangstdatum']));
	}//end testAMissingPropertyIsNamed()

	public function testANullPropertyIsAbsentToo(): void {
		$this->assertSame('b', (new AbsentOperand())->firstIn(payload: ['a' => 1, 'b' => null], names: ['a', 'b']));
	}//end testANullPropertyIsAbsentToo()

	public function testAHeldPropertyIsNotAbsentEvenWhenFalsy(): void {
		$this->assertNull((new AbsentOperand())->firstIn(payload: ['a' => 0, 'b' => '', 'c' => false], names: ['a', 'b', 'c']));
	}//end testAHeldPropertyIsNotAbsentEvenWhenFalsy()

	public function testADottedNameIsFollowed(): void {
		$payload = ['@self' => ['created' => '2026-01-01']];

		$this->assertNull((new AbsentOperand())->firstIn(payload: $payload, names: ['@self.created']));
		$this->assertSame('@self.updated', (new AbsentOperand())->firstIn(payload: $payload, names: ['@self.created', '@self.updated']));
	}//end testADottedNameIsFollowed()
}//end class
