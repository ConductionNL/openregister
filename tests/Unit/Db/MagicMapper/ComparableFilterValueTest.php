<?php

/**
 * ComparableFilterValue: a filter value in the form every database reads the same way.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-a-boolean-filter-value-filters-like-its-string-form
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\ComparableFilterValue;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ComparableFilterValueTest extends TestCase {

	/**
	 * The value under test.
	 *
	 * @var ComparableFilterValue
	 */
	private ComparableFilterValue $comparable;

	/**
	 * Build the value under test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->comparable = new ComparableFilterValue();
	}//end setUp()

	/**
	 * A boolean property reads a PHP boolean or its word, in any case, as '1' or '0'.
	 *
	 * @param mixed  $value    The filter value as passed.
	 * @param string $expected The comparable form.
	 *
	 * @return void
	 */
	#[DataProvider('booleanColumnProvider')]
	public function testABooleanPropertyReadsABooleanOrItsWordAsOneOrZero(mixed $value, string $expected): void {
		$this->assertSame(expected: $expected, actual: $this->comparable->of($value, 'boolean'));
	}//end testABooleanPropertyReadsABooleanOrItsWordAsOneOrZero()

	/**
	 * Boolean-column inputs and their comparable forms.
	 *
	 * @return array<string, array{0: mixed, 1: string}>
	 */
	public static function booleanColumnProvider(): array {
		return [
			'php true'    => [true, '1'],
			'php false'   => [false, '0'],
			'word true'   => ['true', '1'],
			'word false'  => ['false', '0'],
			'upper TRUE'  => ['TRUE', '1'],
			'mixed False' => ['False', '0'],
		];
	}//end booleanColumnProvider()

	/**
	 * A boolean property leaves any other value as it came.
	 *
	 * @return void
	 */
	public function testABooleanPropertyLeavesOtherValuesAlone(): void {
		$this->assertSame(expected: 'maybe', actual: $this->comparable->of('maybe', 'boolean'));
		$this->assertSame(expected: 5, actual: $this->comparable->of(5, 'boolean'));
		$this->assertNull(actual: $this->comparable->of(null, 'boolean'));
	}//end testABooleanPropertyLeavesOtherValuesAlone()

	/**
	 * An integer or number property reads a PHP boolean as 1 or 0.
	 *
	 * @return void
	 */
	public function testANumericPropertyReadsABooleanAsAnInteger(): void {
		$this->assertSame(expected: 1, actual: $this->comparable->of(true, 'integer'));
		$this->assertSame(expected: 0, actual: $this->comparable->of(false, 'integer'));
		$this->assertSame(expected: 1, actual: $this->comparable->of(true, 'number'));
		$this->assertSame(expected: 0, actual: $this->comparable->of(false, 'number'));
	}//end testANumericPropertyReadsABooleanAsAnInteger()

	/**
	 * Any other property reads a PHP boolean as its JSON spelling, never as the empty string.
	 *
	 * @return void
	 */
	public function testAStringPropertyReadsABooleanAsItsWord(): void {
		$this->assertSame(expected: 'true', actual: $this->comparable->of(true, 'string'));
		$this->assertSame(expected: 'false', actual: $this->comparable->of(false, 'string'));
	}//end testAStringPropertyReadsABooleanAsItsWord()

	/**
	 * A value that is not a boolean comes back as it came for a non-boolean property.
	 *
	 * @return void
	 */
	public function testANonBooleanValueIsReturnedAsItCame(): void {
		$this->assertSame(expected: 'open', actual: $this->comparable->of('open', 'string'));
		$this->assertSame(expected: 7, actual: $this->comparable->of(7, 'integer'));
		$this->assertSame(expected: 'true', actual: $this->comparable->of('true', 'string'));
		$this->assertNull(actual: $this->comparable->of(null, 'string'));
	}//end testANonBooleanValueIsReturnedAsItCame()

	/**
	 * A list is mapped element by element and keeps its keys.
	 *
	 * @return void
	 */
	public function testAListIsMappedElementByElement(): void {
		$this->assertSame(expected: ['1', '0', 'x'], actual: $this->comparable->of([true, 'false', 'x'], 'boolean'));
		$this->assertSame(expected: [2 => 'true', 5 => 'false'], actual: $this->comparable->of([2 => true, 5 => false], 'string'));
	}//end testAListIsMappedElementByElement()

	/**
	 * In an operator bag the isnull and like values keep their own rules and are not mapped.
	 *
	 * @return void
	 */
	public function testIsnullAndLikeKeepTheirOwnValue(): void {
		$bag = ['isnull' => true, 'like' => 'TRUE', 'eq' => true];

		$this->assertSame(expected: ['isnull' => true, 'like' => 'TRUE', 'eq' => '1'], actual: $this->comparable->of($bag, 'boolean'));
	}//end testIsnullAndLikeKeepTheirOwnValue()

	/**
	 * A nested operator bag is mapped at every depth.
	 *
	 * @return void
	 */
	public function testANestedBagIsMappedAtEveryDepth(): void {
		$value = ['in' => ['TRUE', false], 'isnull' => false];

		$this->assertSame(expected: ['in' => ['1', '0'], 'isnull' => false], actual: $this->comparable->of($value, 'boolean'));
	}//end testANestedBagIsMappedAtEveryDepth()
}//end class
