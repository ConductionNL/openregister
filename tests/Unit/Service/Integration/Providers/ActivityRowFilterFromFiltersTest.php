<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Integration\Providers;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Integration\Providers\ActivityRowFilter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A caller's `type`, `actor` and `after` become the activity filter; absent
 * or null values mean "any", and `after` is read as a whole number.
 *
 * @spec openspec/changes/timeline-entry-visibility/specs/integration-activity/spec.md
 */
#[CoversClass(ActivityRowFilter::class)]
final class ActivityRowFilterFromFiltersTest extends TestCase {

	/**
	 * @return array<string, array{0: array<string, mixed>, 1: array{0: string, 1: string, 2: int}}>
	 */
	public static function filters(): array {
		return [
			'nothing' => [[], ['', '', 0]],
			'all three' => [['type' => 'file_created', 'actor' => 'anna', 'after' => 1200], ['file_created', 'anna', 1200]],
			'null values are absent' => [['type' => null, 'actor' => null, 'after' => null], ['', '', 0]],
			'after as text' => [['after' => '1500'], ['', '', 1500]],
			'after not a number' => [['after' => 'yesterday'], ['', '', 0]],
			'a numeric actor as text' => [['actor' => 42], ['', '42', 0]],
			'other keys ignored' => [['subject' => 'x', '_limit' => 5], ['', '', 0]],
		];
	}//end filters()

	/**
	 * @param array<string, mixed>              $filters  The caller's filters.
	 * @param array{0: string, 1: string, 2: int} $expected Type, actor and after.
	 *
	 * @return void
	 */
	#[DataProvider('filters')]
	public function testTheFiltersBecomeTheRowFilter(array $filters, array $expected): void {
		$filter = ActivityRowFilter::fromFilters(filters: $filters);

		$this->assertSame($expected, [$filter->type, $filter->actor, $filter->after]);
	}//end testTheFiltersBecomeTheRowFilter()
}//end class
