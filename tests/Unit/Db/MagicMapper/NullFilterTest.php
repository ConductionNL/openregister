<?php

/**
 * Unit tests for NullFilter: the null-aware parts of a magic-table filter.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\NullFilter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * An operator bag carrying only isnull is a null check and never a bare IN list;
 * `orNull` and `inOrEmpty` admit an empty field next to the value match.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md#scenario-an-operator-bag-carrying-only-isnull-is-not-a-bare-in-list
 */
#[CoversClass(NullFilter::class)]
class NullFilterTest extends TestCase {
	/**
	 * Criteria and the null check they ask for.
	 *
	 * @return array<string, array{0: mixed, 1: bool|null}>
	 */
	public static function nullChecks(): array {
		return [
			'IS NULL asks for an empty field'          => ['IS NULL', true],
			'IS NOT NULL asks for a filled field'      => ['IS NOT NULL', false],
			'isnull true asks for an empty field'      => [['isnull' => 'true'], true],
			'isnull false asks for a filled field'     => [['isnull' => 'false'], false],
			'isnull with a real boolean'               => [['isnull' => true], true],
			'isnull next to another operator is none'  => [['isnull' => 'true', 'gt' => '3'], null],
			'a plain value is no null check'           => ['open', null],
			'a bare list is no null check'             => [['a', 'b'], null],
		];
	}//end nullChecks()

	/**
	 * Each criterion maps to the null check it asks for, or none.
	 *
	 * @param mixed     $criterion The filter value.
	 * @param bool|null $expected  The null check, or null when it is none.
	 *
	 * @return void
	 */
	#[DataProvider('nullChecks')]
	public function testNullCheck(mixed $criterion, ?bool $expected): void {
		$this->assertSame($expected, NullFilter::nullCheck(criterion: $criterion));
	}//end testNullCheck()

	/**
	 * Only the boolean spellings ask for null.
	 *
	 * @return void
	 */
	public function testIsNullOperatorReadsBooleanSpellings(): void {
		$this->assertTrue(NullFilter::isNullOperatorAsksForNull(value: 'yes'));
		$this->assertTrue(NullFilter::isNullOperatorAsksForNull(value: '1'));
		$this->assertFalse(NullFilter::isNullOperatorAsksForNull(value: 'false'));
		$this->assertFalse(NullFilter::isNullOperatorAsksForNull(value: 'nonsense'));
	}//end testIsNullOperatorReadsBooleanSpellings()

	/**
	 * The orNull modifier is split off the criterion and read as a boolean.
	 *
	 * @return void
	 */
	public function testSplitOrNull(): void {
		$this->assertSame([['ne' => 'x'], true], NullFilter::splitOrNull(criterion: ['ne' => 'x', 'orNull' => 'true']));
		$this->assertSame([['ne' => 'x'], false], NullFilter::splitOrNull(criterion: ['ne' => 'x', 'orNull' => 'false']));
		$this->assertSame([['ne' => 'x'], false], NullFilter::splitOrNull(criterion: ['ne' => 'x']));
		$this->assertSame(['open', false], NullFilter::splitOrNull(criterion: 'open'));
	}//end testSplitOrNull()

	/**
	 * The inOrEmpty values are split off with empty values dropped; a scalar becomes a list.
	 *
	 * @return void
	 */
	public function testSplitInOrEmpty(): void {
		$this->assertSame([[], ['a', 'b']], NullFilter::splitInOrEmpty(criterion: ['inOrEmpty' => ['a', null, '', 'b']]));
		$this->assertSame([['ne' => 'x'], ['a']], NullFilter::splitInOrEmpty(criterion: ['ne' => 'x', 'inOrEmpty' => 'a']));
		$this->assertSame([[], []], NullFilter::splitInOrEmpty(criterion: ['inOrEmpty' => '']));
		$this->assertSame(['open', null], NullFilter::splitInOrEmpty(criterion: 'open'));
	}//end testSplitInOrEmpty()

	/**
	 * A condition list gains an "or the field is null" branch; no conditions stays empty.
	 *
	 * @return void
	 */
	public function testAdmitNull(): void {
		$this->assertSame([], NullFilter::admitNull(conditions: [], column: 'flag'));
		$this->assertSame(['((flag = 1) OR flag IS NULL)'], NullFilter::admitNull(conditions: ['flag = 1'], column: 'flag'));
		$this->assertSame(
			['(((a = 1) AND (b = 2)) OR flag IS NULL)'],
			NullFilter::admitNull(conditions: ['a = 1', 'b = 2'], column: 'flag')
		);
	}//end testAdmitNull()

	/**
	 * A plain criterion is built as it is; orNull admits null next to it.
	 *
	 * @return void
	 */
	public function testConditionsForBuildsTheCriterionAndAdmitsNull(): void {
		$build = static fn (mixed $criterion): array => ['flag = ' . json_encode($criterion)];

		$this->assertSame(['flag = "x"'], NullFilter::conditionsFor(criterion: 'x', column: 'flag', build: $build));
		$this->assertSame(
			['((flag = {"ne":"x"}) OR flag IS NULL)'],
			NullFilter::conditionsFor(criterion: ['ne' => 'x', 'orNull' => 'true'], column: 'flag', build: $build)
		);
	}//end testConditionsForBuildsTheCriterionAndAdmitsNull()

	/**
	 * inOrEmpty matches the listed values or an empty field, with the CHAR cast on MySQL and TEXT on Postgres.
	 *
	 * @return void
	 */
	public function testConditionsForInOrEmpty(): void {
		$build = static fn (array $values): array => ['flag IN (' . implode(',', $values) . ')'];

		$mysql = NullFilter::conditionsFor(criterion: ['inOrEmpty' => ['a', 'b']], column: 'flag', build: $build);
		$this->assertSame(["((flag IN (a,b)) OR flag IS NULL OR CAST(flag AS CHAR) IN ('', '[]'))"], $mysql);

		$postgres = NullFilter::conditionsFor(
			criterion: ['inOrEmpty' => ['a']],
			column: 'flag',
			build: $build,
			postgres: static fn (): bool => true
		);
		$this->assertSame(["((flag IN (a)) OR flag IS NULL OR CAST(flag AS TEXT) IN ('', '[]'))"], $postgres);
	}//end testConditionsForInOrEmpty()

	/**
	 * With no listed values inOrEmpty is only the empty-field test, and it adds no value condition.
	 *
	 * @return void
	 */
	public function testConditionsForInOrEmptyWithoutValues(): void {
		$build = static fn (mixed $criterion): array => ['never built'];

		$this->assertSame(
			["(flag IS NULL OR CAST(flag AS CHAR) IN ('', '[]'))"],
			NullFilter::conditionsFor(criterion: ['inOrEmpty' => []], column: 'flag', build: $build)
		);
	}//end testConditionsForInOrEmptyWithoutValues()
}//end class
