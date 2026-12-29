<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * ReportWidgetEntry: one resolved widget for the spreadsheet writer keeps its
 * index, descriptor and data as given, a widget that did not resolve has null
 * data, and none of them can be changed afterwards.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Error;
use OCA\OpenRegister\Search\Service\Reporting\ReportWidgetEntry;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Search\Service\Reporting\ReportWidgetEntry
 */
final class ReportWidgetEntryTest extends TestCase {

	public function testItKeepsTheIndexDescriptorAndData(): void {
		$widget = ['type' => 'kpi', 'title' => 'Open cases'];
		$data   = ['value' => 12];

		$entry = new ReportWidgetEntry(index: 3, widget: $widget, data: $data);

		$this->assertSame(3, $entry->index);
		$this->assertSame($widget, $entry->widget);
		$this->assertSame($data, $entry->data);
	}

	public function testAWidgetThatDidNotResolveHasNullData(): void {
		$entry = new ReportWidgetEntry(index: 0, widget: ['type' => 'chart'], data: null);

		$this->assertNull($entry->data);
		$this->assertSame(['type' => 'chart'], $entry->widget);
	}

	public function testTheEntryCannotBeChangedAfterwards(): void {
		$entry = new ReportWidgetEntry(index: 1, widget: [], data: []);

		$this->expectException(Error::class);
		$entry->index = 2;
	}
}
