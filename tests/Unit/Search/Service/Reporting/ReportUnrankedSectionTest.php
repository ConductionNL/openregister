<?php

/**
 * Unit tests for ReportUnrankedSection.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use OCA\OpenRegister\Search\Service\Reporting\ReportUnrankedSection;
use PHPUnit\Framework\TestCase;

/**
 * A pivot or metric-list section names its first ordering option as the problem; any other section passes.
 */
class ReportUnrankedSectionTest extends TestCase {
	public function testAPivotNamesItsFirstOrderingOption(): void {
		$this->assertSame(
			expected: '`orderBy` cannot order or cut a pivot section (`columnBy`); leave it out',
			actual: ReportUnrankedSection::problem(section: ['groupBy' => 'a', 'columnBy' => 'b', 'orderBy' => 'key', 'limit' => 2])
		);
	}//end testAPivotNamesItsFirstOrderingOption()

	public function testAMetricListNamesTheOption(): void {
		$this->assertSame(
			expected: '`limit` cannot order or cut a section with a metric list (`metrics`); leave it out',
			actual: ReportUnrankedSection::problem(section: ['groupBy' => 'a', 'metrics' => [], 'limit' => 2])
		);
	}//end testAMetricListNamesTheOption()

	public function testOtherFalseAndARankableSectionPass(): void {
		$this->assertNull(actual: ReportUnrankedSection::problem(section: ['groupBy' => 'a', 'columnBy' => 'b', 'other' => false]));
		$this->assertNull(actual: ReportUnrankedSection::problem(section: ['groupBy' => 'a', 'limit' => 2, 'other' => 'Rest']));
		$this->assertNull(actual: ReportUnrankedSection::problem(section: ['groupBy' => 'a', 'columnBy' => null, 'limit' => 2]));
	}//end testOtherFalseAndARankableSectionPass()
}//end class
