<?php

/**
 * ReportRankedGroupsTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use OCA\OpenRegister\Search\Service\Reporting\ReportRankedGroups;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */
#[CoversClass(ReportRankedGroups::class)]
final class ReportRankedGroupsTest extends TestCase {

	public function testGroupsComeLargestFirstThenByKey(): void {
		$groups = (new ReportRankedGroups())->fromCounts(['b' => 1, 'c' => 3, 'a' => 1]);

		$this->assertSame(expected: [['key' => 'c', 'value' => 3], ['key' => 'a', 'value' => 1], ['key' => 'b', 'value' => 1]], actual: $groups);
	}

	public function testANumericKeyBecomesText(): void {
		$this->assertSame(expected: [['key' => '7', 'value' => 2]], actual: (new ReportRankedGroups())->fromCounts([7 => 2]));
	}

	public function testNoCountsGiveNoGroups(): void {
		$this->assertSame(expected: [], actual: (new ReportRankedGroups())->fromCounts([]));
	}
}
