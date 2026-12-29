<?php

/**
 * Tests for ReportHourOffset.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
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

use OCA\OpenRegister\Search\Service\Reporting\ReportHourOffset;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/report-condition-now-and-missing-keys/specs/rapportage-bi-export/spec.md#requirement-a-report-condition-can-compare-against-the-render-moment-in-hours
 */
class ReportHourOffsetTest extends TestCase {

	/**
	 * An offset token gives its signed hours and moves past it; anything else gives 0 and stays.
	 *
	 * @return void
	 */
	public function testReadsTheSignedHoursOrNothing(): void {
		$tokens = [['name', 'NOW'], ['offset', '- 6h'], ['op', '<'], ['offset', '+12h']];

		$this->assertSame(expected: [-6, 2], actual: ReportHourOffset::read(tokens: $tokens, position: 1));
		$this->assertSame(expected: [12, 4], actual: ReportHourOffset::read(tokens: $tokens, position: 3));
		$this->assertSame(expected: [0, 2], actual: ReportHourOffset::read(tokens: $tokens, position: 2));
		$this->assertSame(expected: [0, 4], actual: ReportHourOffset::read(tokens: $tokens, position: 4));
	}
}
