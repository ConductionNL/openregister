<?php

/**
 * MetricEntrySiteTest: a metric entry's site words its errors and knows the schema's properties.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Aggregation
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Aggregation;

use OCA\OpenRegister\Search\Service\Aggregation\MetricEntrySite;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Search\Service\Aggregation\MetricEntrySite::class)]
class MetricEntrySiteTest extends TestCase {

	/**
	 * An error names the aggregation and the entry index before the detail.
	 *
	 * @return void
	 */
	public function testAnErrorNamesTheAggregationAndTheEntry(): void {
		$site = new MetricEntrySite(name: 'totals', index: 2, propKeys: ['amount']);

		$this->assertSame(
			[['code' => 'unknown_property', 'message' => 'Aggregation "totals" metrics[2] names no such property']],
			$site->error(code: 'unknown_property', detail: ' names no such property')
		);
	}//end testAnErrorNamesTheAggregationAndTheEntry()

	/**
	 * Only the properties the schema declares are declared.
	 *
	 * @return void
	 */
	public function testOnlyDeclaredPropertiesAreDeclared(): void {
		$site = new MetricEntrySite(name: 'totals', index: 0, propKeys: ['amount', 'status']);

		$this->assertTrue($site->declares(prop: 'status'));
		$this->assertFalse($site->declares(prop: 'owner'));
	}//end testOnlyDeclaredPropertiesAreDeclared()

	/**
	 * The property check is exact, never a prefix or a case-folded match.
	 *
	 * @return void
	 */
	public function testThePropertyCheckIsExact(): void {
		$site = new MetricEntrySite(name: 'totals', index: 0, propKeys: ['amount']);

		$this->assertFalse($site->declares(prop: 'Amount'));
		$this->assertFalse($site->declares(prop: 'amoun'));
	}//end testThePropertyCheckIsExact()
}//end class
