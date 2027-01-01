<?php

/**
 * Unit tests for ReportValuePair: the two sides of a comparison and its by-day flag.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use OCA\OpenRegister\Search\Service\Reporting\ReportValuePair;
use PHPUnit\Framework\TestCase;

/**
 * The constructor's unpacking and default.
 */
class ReportValuePairTest extends TestCase {

	/**
	 * The first value is the left side, the second the right, and by-day defaults to false.
	 *
	 * @return void
	 */
	public function testUnpacksLeftAndRightWithByDayOff(): void {
		$pair = new ReportValuePair(values: [3, '2026-12-26']);

		$this->assertSame(expected: 3, actual: $pair->left);
		$this->assertSame(expected: '2026-12-26', actual: $pair->right);
		$this->assertFalse(condition: $pair->byDay);
	}//end testUnpacksLeftAndRightWithByDayOff()

	/**
	 * The by-day flag is kept, and null sides stay null.
	 *
	 * @return void
	 */
	public function testKeepsByDayAndNullSides(): void {
		$pair = new ReportValuePair(values: [null, null], byDay: true);

		$this->assertNull(actual: $pair->left);
		$this->assertNull(actual: $pair->right);
		$this->assertTrue(condition: $pair->byDay);
	}//end testKeepsByDayAndNullSides()

}//end class
