<?php

/**
 * Direct test of NullFilter's inOrEmpty split and its null-operator reading.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Support;

use OCA\OpenRegister\Db\MagicMapper\NullFilter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Pins NullFilter::splitInOrEmpty() and isNullOperatorAsksForNull().
 */
class NullFilterInOrEmptyTest extends TestCase {

	/**
	 * Criteria and how they split.
	 *
	 * @return array<string, array{mixed, mixed, array|null}>
	 */
	public static function criteria(): array {
		return [
			'scalar' => ['open', 'open', null],
			'null' => [null, null, null],
			'array without inOrEmpty' => [['in' => ['a']], ['in' => ['a']], null],
			'list' => [['inOrEmpty' => ['a', 'b']], [], ['a', 'b']],
			'blanks and nulls dropped, reindexed' => [['inOrEmpty' => ['a', '', null, 'b']], [], ['a', 'b']],
			'zero kept' => [['inOrEmpty' => [0, '0']], [], [0, '0']],
			'a single value' => [['inOrEmpty' => 'a'], [], ['a']],
			'only blanks' => [['inOrEmpty' => ['', null]], [], []],
			'other operators kept' => [['inOrEmpty' => ['a'], 'notIn' => ['b']], ['notIn' => ['b']], ['a']],
		];
	}//end criteria()

	/**
	 * The inOrEmpty values come out, blanks dropped; the rest of the criterion stays.
	 *
	 * @param mixed      $criterion The criterion.
	 * @param mixed      $rest      What remains of it.
	 * @param array|null $values    The inOrEmpty values, null when absent.
	 *
	 * @return void
	 */
	#[DataProvider('criteria')]
	public function testSplitInOrEmpty(mixed $criterion, mixed $rest, ?array $values): void {
		$this->assertSame([$rest, $values], NullFilter::splitInOrEmpty(criterion: $criterion));
	}//end testSplitInOrEmpty()

	/**
	 * Values of a null operator and whether they ask for null.
	 *
	 * @return array<string, array{mixed, bool}>
	 */
	public static function nullOperatorValues(): array {
		return [
			'true' => [true, true],
			'"true"' => ['true', true],
			'"1"' => ['1', true],
			'integer 1' => [1, true],
			'"yes"' => ['yes', true],
			'"on"' => ['on', true],
			'false' => [false, false],
			'"false"' => ['false', false],
			'"0"' => ['0', false],
			'empty' => ['', false],
			'null' => [null, false],
			'other text' => ['maybe', false],
		];
	}//end nullOperatorValues()

	/**
	 * Only a boolean-true value asks for null; everything else asks for not-null.
	 *
	 * @param mixed $value    The operator value.
	 * @param bool  $asksNull Whether it asks for null.
	 *
	 * @return void
	 */
	#[DataProvider('nullOperatorValues')]
	public function testIsNullOperatorAsksForNull(mixed $value, bool $asksNull): void {
		$this->assertSame($asksNull, NullFilter::isNullOperatorAsksForNull(value: $value));
	}//end testIsNullOperatorAsksForNull()
}//end class
