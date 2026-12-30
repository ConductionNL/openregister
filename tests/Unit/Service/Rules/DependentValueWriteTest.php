<?php

/**
 * DependentValueWrite reads the value a write proposes and the value that controls a dependent field.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rules;

use OCA\OpenRegister\Service\Rules\DependentValueWrite;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(DependentValueWrite::class)]
final class DependentValueWriteTest extends TestCase {

	public function testAProposedValueIsReadAsAString(): void {
		$write = new DependentValueWrite(data: ['count' => 3, 'flag' => true, 'name' => 'x'], stored: []);

		$this->assertSame('3', $write->proposed(name: 'count'));
		$this->assertSame('1', $write->proposed(name: 'flag'));
		$this->assertSame('x', $write->proposed(name: 'name'));
	}

	/**
	 * @return array<string, array{0: array<string|int, mixed>}>
	 */
	public static function nothingProposed(): array {
		return [
			'absent' => [[]],
			'null' => [['field' => null]],
			'empty string' => [['field' => '']],
			'a list' => [['field' => ['a']]],
		];
	}

	/**
	 * @param array<string|int, mixed> $data
	 */
	#[DataProvider('nothingProposed')]
	public function testNothingIsProposedForAnAbsentEmptyOrNonScalarValue(array $data): void {
		$this->assertNull((new DependentValueWrite(data: $data, stored: ['field' => 'old']))->proposed(name: 'field'));
	}

	public function testAZeroIsStillAProposedValue(): void {
		$this->assertSame('0', (new DependentValueWrite(data: ['field' => 0], stored: []))->proposed(name: 'field'));
	}

	public function testTheControllingValueIsTheWrittenOneBeforeTheStoredOne(): void {
		$write = new DependentValueWrite(data: ['kind' => 'new'], stored: ['kind' => 'old']);

		$this->assertSame('new', $write->controllingValue(name: 'kind'));
	}

	public function testTheControllingValueFallsBackToTheStoredOneWhenTheWriteLeavesItOut(): void {
		$write = new DependentValueWrite(data: [], stored: ['kind' => 'old']);

		$this->assertSame('old', $write->controllingValue(name: 'kind'));
	}

	public function testAWrittenEmptyStringControlsAndDoesNotFallBack(): void {
		$write = new DependentValueWrite(data: ['kind' => ''], stored: ['kind' => 'old']);

		$this->assertSame('', $write->controllingValue(name: 'kind'));
	}

	public function testThereIsNoControllingValueWhenNeitherSideHasOneOrItIsNotScalar(): void {
		$this->assertNull((new DependentValueWrite(data: [], stored: []))->controllingValue(name: 'kind'));
		$this->assertNull((new DependentValueWrite(data: ['kind' => ['a']], stored: ['kind' => 'old']))->controllingValue(name: 'kind'));
	}
}
