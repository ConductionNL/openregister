<?php

/**
 * Characterisation tests for ScheduledFilterParser: the exact AST or errors per filter.
 *
 * The expected output was recorded from the parser before its units were split into
 * smaller methods, so every error code, field path, value and message stays pinned.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification;

use OCA\OpenRegister\Notifications\Service\Notification\ScheduledFilterParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ScheduledFilterParserCharacterisationTest extends TestCase {

	/**
	 * Filters covering every accept form and every error the parser reports.
	 *
	 * @return array<string, array{0: string, 1: array<string, mixed>}>
	 */
	public static function filters(): array {
		return [
			'empty-list' => ['empty-list', ['tags' => []]],
			'unknown-operator' => ['unknown-operator', ['a' => ['operator' => 'like', 'value' => 1]]],
			'missing-operand' => ['missing-operand', ['a' => ['operator' => 'in']]],
			'op-key' => ['op-key', ['a' => ['op' => 'lt', 'value' => 3]]],
			'shape' => ['shape', ['a' => ['foo' => 'bar']]],
			'bad-values' => ['bad-values', ['a' => ['operator' => 'in', 'values' => []]]],
			'bad-duration' => ['bad-duration', ['a' => ['operator' => 'olderThan', 'value' => 'soon']]],
			'double-minus-duration' => ['double-minus-duration', ['a' => ['operator' => 'olderThan', 'value' => '--P7D']]],
			'negative-duration' => ['negative-duration', ['a' => ['operator' => 'olderThan', 'value' => '-P7D']]],
			'bad-instant' => ['bad-instant', ['a' => ['operator' => 'before', 'value' => 'never ever']]],
			'double-minus-instant' => ['double-minus-instant', ['a' => ['operator' => 'before', 'value' => '--P1D']]],
			'empty-duration' => ['empty-duration', ['a' => ['operator' => 'olderThan', 'value' => '']]],
			'scalar-array' => ['scalar-array', ['a' => ['operator' => 'equals', 'value' => [1]]]],
			'bad-combinator' => ['bad-combinator', ['all' => 'x']],
			'map-combinator' => ['map-combinator', ['any' => ['a' => 1]]],
			'bad-clause' => ['bad-clause', ['all' => ['x']]],
			'bad-clause-field' => ['bad-clause-field', ['all' => [['field' => 3, 'operator' => 'equals', 'value' => 1]]]],
			'nested' => ['nested', ['all' => [['any' => [['field' => 'a', 'operator' => 'equals', 'value' => 1], 'bad']], ['field' => 'b', 'operator' => 'in', 'values' => [1, 2]]]]],
			'mixed-top' => ['mixed-top', ['a' => 1, 'b' => [1, 2], 'c' => ['operator' => 'notIn', 'values' => ['x']], 'any' => [['field' => 'd', 'operator' => 'before', 'value' => 'now']]]],
			'many-errors' => ['many-errors', ['a' => [], 'b' => ['op' => 'x'], 'all' => [3, ['field' => 'q']]]],
		];

	}//end filters()

	/**
	 * The parse result equals the recorded one, error for error.
	 *
	 * @param string               $name   Case name, the key in the recorded fixture.
	 * @param array<string, mixed> $filter The filter under test.
	 *
	 * @return void
	 */
	#[DataProvider('filters')]
	public function testParseResultIsUnchanged(string $name, array $filter): void {
		$recorded = json_decode(
			(string) file_get_contents(__DIR__.'/fixtures/scheduled-filter-parser-characterisation.json'),
			true
		);

		$result = (new ScheduledFilterParser())->parse(filter: $filter, ruleKey: 'rule');

		self::assertSame($recorded[$name], json_decode((string) json_encode($result), true));

	}//end testParseResultIsUnchanged()

}//end class
