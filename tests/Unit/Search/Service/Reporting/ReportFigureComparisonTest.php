<?php

/**
 * Tests for ReportFigureComparison: a flag's shape and its comparison.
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
 *
 * @spec openspec/changes/report-carried-figures/specs/rapportage-bi-export/spec.md#requirement-a-grouped-section-may-carry-a-figure-from-period-to-period-and-compare-two-figures-as-a-flag
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use OCA\OpenRegister\Search\Service\Reporting\ReportFigureComparison;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReportFigureComparison::class)]
class ReportFigureComparisonTest extends TestCase {

	public function testAFlagNeedsANameBothFiguresAndAKnownOp(): void {
		$compare = new ReportFigureComparison();

		$this->assertTrue($compare->isFlag(['name' => 'under', 'left' => 'a', 'op' => '<', 'right' => 'b']));
		$this->assertFalse($compare->isFlag(['name' => 'under', 'left' => 'a', 'op' => '<<', 'right' => 'b']));
		$this->assertFalse($compare->isFlag(['left' => 'a', 'op' => '<', 'right' => 'b']));
		$this->assertFalse($compare->isFlag(['name' => 'under', 'left' => 'a', 'op' => '<']));
		$this->assertFalse($compare->isFlag('under'));
	}//end testAFlagNeedsANameBothFiguresAndAKnownOp()

	public function testEachComparisonAndAnAbsentFigure(): void {
		$compare = new ReportFigureComparison();

		$this->assertTrue($compare->holds('<', [1, 2]));
		$this->assertFalse($compare->holds('<', [2, 2]));
		$this->assertTrue($compare->holds('<=', [2, 2]));
		$this->assertTrue($compare->holds('>', [3, 2]));
		$this->assertTrue($compare->holds('>=', ['2', 2.0]));
		$this->assertTrue($compare->holds('=', [2, '2']));
		$this->assertTrue($compare->holds('!=', [2, 3]));
		$this->assertFalse($compare->holds('<', [null, 2]), 'An absent figure never holds.');
		$this->assertFalse($compare->holds('<', [1, 'none']));
	}//end testEachComparisonAndAnAbsentFigure()
}//end class
