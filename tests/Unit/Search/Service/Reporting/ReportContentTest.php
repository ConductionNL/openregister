<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Search\Service\Reporting\ReportContent;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * ReportContent: the dashboard payload of a report with the widgets resolved from it.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md
 */
final class ReportContentTest extends TestCase {

	public function testTheContentKeepsTheDashboardAndTheResolvedWidgetsAsGiven(): void {
		$dashboard = ['title' => 'Cases', 'widgets' => [['id' => 'w1']]];
		$widgets   = [['id' => 'w1', 'type' => 'table', 'rows' => []]];

		$content = new ReportContent(dashboard: $dashboard, resolvedWidgets: $widgets);

		$this->assertSame($dashboard, $content->dashboard);
		$this->assertSame($widgets, $content->resolvedWidgets);
	}//end testTheContentKeepsTheDashboardAndTheResolvedWidgetsAsGiven()

	public function testAnEmptyReportHasEmptyParts(): void {
		$content = new ReportContent(dashboard: [], resolvedWidgets: []);

		$this->assertSame([], $content->dashboard);
		$this->assertSame([], $content->resolvedWidgets);
	}//end testAnEmptyReportHasEmptyParts()

	public function testTheContentCannotBeChangedAfterItIsMade(): void {
		$content = new ReportContent(dashboard: ['title' => 'Cases'], resolvedWidgets: []);

		$this->assertTrue((new ReflectionProperty($content, 'dashboard'))->isReadOnly());
		$this->assertTrue((new ReflectionProperty($content, 'resolvedWidgets'))->isReadOnly());
		$this->expectException(\Error::class);
		$content->dashboard = ['title' => 'Other'];
	}//end testTheContentCannotBeChangedAfterItIsMade()
}//end class
