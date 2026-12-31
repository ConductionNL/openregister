<?php

/**
 * Pins the value object the spreadsheet writer passes per widget: index, descriptor and data.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use Error;
use OCA\OpenRegister\Search\Service\Reporting\ReportWidgetEntry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

#[CoversClass(\OCA\OpenRegister\Search\Service\Reporting\ReportWidgetEntry::class)]
final class ReportWidgetEntryTest extends TestCase {

	/**
	 * The three constructor values read back unchanged.
	 *
	 * @return void
	 */
	public function testItKeepsTheIndexDescriptorAndDataItWasGiven(): void {
		$widget = ['type' => 'kpi', 'title' => 'Open cases'];
		$data   = ['value' => 7];

		$entry = new ReportWidgetEntry(index: 3, widget: $widget, data: $data);

		$this->assertSame(expected: 3, actual: $entry->index);
		$this->assertSame(expected: $widget, actual: $entry->widget);
		$this->assertSame(expected: $data, actual: $entry->data);
	}//end testItKeepsTheIndexDescriptorAndDataItWasGiven()

	/**
	 * A widget whose data did not resolve carries null; the writer then shows a "No data available" line.
	 *
	 * @return void
	 */
	public function testAWidgetThatDidNotResolveHasNullData(): void {
		$entry = new ReportWidgetEntry(index: 0, widget: ['type' => 'table'], data: null);

		$this->assertSame(expected: 0, actual: $entry->index);
		$this->assertSame(expected: ['type' => 'table'], actual: $entry->widget);
		$this->assertNull(actual: $entry->data);
	}//end testAWidgetThatDidNotResolveHasNullData()

	/**
	 * Resolved but empty data stays an empty array, distinct from unresolved.
	 *
	 * @return void
	 */
	public function testEmptyDataStaysAnEmptyArrayAndIsNotTurnedIntoNull(): void {
		$entry = new ReportWidgetEntry(index: 1, widget: [], data: []);

		$this->assertSame(expected: [], actual: $entry->widget);
		$this->assertSame(expected: [], actual: $entry->data);
	}//end testEmptyDataStaysAnEmptyArrayAndIsNotTurnedIntoNull()

	/**
	 * The fields are readonly: assigning one after construction throws.
	 *
	 * @return void
	 */
	public function testItsFieldsCannotBeChangedAfterConstruction(): void {
		$entry = new ReportWidgetEntry(index: 2, widget: ['type' => 'kpi'], data: ['value' => 1]);

		$this->expectException(exception: Error::class);
		$this->expectExceptionMessage(message: 'Cannot modify readonly property');

		$entry->index = 5;
	}//end testItsFieldsCannotBeChangedAfterConstruction()

	/**
	 * The entry is a final value object.
	 *
	 * @return void
	 */
	public function testTheClassIsFinal(): void {
		$this->assertTrue(condition: (new ReflectionClass(objectOrClass: ReportWidgetEntry::class))->isFinal());
	}//end testTheClassIsFinal()
}//end class
