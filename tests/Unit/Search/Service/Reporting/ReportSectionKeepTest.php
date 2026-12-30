<?php

/**
 * Unit tests for ReportSectionKeep.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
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

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionKeep;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/report-section-keep-groups/specs/rapportage-bi-export/spec.md#requirement-a-grouped-report-section-keeps-only-the-groups-that-reach-a-figure
 */
class ReportSectionKeepTest extends TestCase {

	private const DATA = ['groups' => [['key' => 'anna', 'value' => 5], ['key' => 'bram', 'value' => 3]]];

	public function testAtLeastKeepsTheGroupsThatReachTheFigure(): void {
		$kept = (new ReportSectionKeep())->apply(['keep' => ['atLeast' => 5]], self::DATA);

		$this->assertSame([['key' => 'anna', 'value' => 5]], $kept['groups']);
	}//end testAtLeastKeepsTheGroupsThatReachTheFigure()

	public function testAtMostAndANamedTotalBothApply(): void {
		$kept = (new ReportSectionKeep(['floor' => 2]))->apply(['keep' => ['atLeast' => 'floor', 'atMost' => 4]], self::DATA);

		$this->assertSame([['key' => 'bram', 'value' => 3]], $kept['groups']);
	}//end testAtMostAndANamedTotalBothApply()

	public function testASectionWithoutKeepIsUnchanged(): void {
		$this->assertSame(self::DATA, (new ReportSectionKeep())->apply([], self::DATA));
	}//end testASectionWithoutKeepIsUnchanged()

	public function testNamedKeysListsOnlyTheSectionKeys(): void {
		$this->assertSame(['lessons'], ReportSectionKeep::namedKeys(['keep' => ['atLeast' => 'lessons', 'atMost' => 9]]));
	}//end testNamedKeysListsOnlyTheSectionKeys()

	public function testAMalformedKeepIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		ReportSectionKeep::namedKeys(['keep' => ['around' => 3]]);
	}//end testAMalformedKeepIsRefused()

	public function testAKeepOnASectionThatIsNotGroupedIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		ReportSectionKeep::namedKeys(['type' => 'total', 'keep' => ['atLeast' => 1]]);
	}//end testAKeepOnASectionThatIsNotGroupedIsRefused()

	public function testABoundThatIsNotAComputedTotalIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		(new ReportSectionKeep())->apply(['keep' => ['atLeast' => 'lessons']], self::DATA);
	}//end testABoundThatIsNotAComputedTotalIsRefused()
}//end class
