<?php

/**
 * Tests for ReportCarriedFiguresCheck: a section's `carry` and `flags`, refused before anything is read.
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

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Reporting\ReportCarriedFiguresCheck;
use OCA\OpenRegister\Search\Service\Reporting\ReportFigureComparison;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReportCarriedFiguresCheck::class)]
#[UsesClass(ReportFigureComparison::class)]
class ReportCarriedFiguresCheckTest extends TestCase {

	/**
	 * The metric columns of a reserves section.
	 *
	 * @var array<string, int>
	 */
	private const COLUMNS = ['opening' => 1, 'closing' => 2, 'floor' => 3];

	/**
	 * The refusal message for a section, or null when it is accepted.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return string|null
	 */
	private function refusal(array $section): ?string {
		try {
			(new ReportCarriedFiguresCheck($section, 2))->assert(self::COLUMNS);
		} catch (InvalidArgumentException $e) {
			return $e->getMessage();
		}

		return null;
	}//end refusal()

	public function testASectionWithoutCarryOrFlagsAndAWellFormedOneAreAccepted(): void {
		$this->assertNull($this->refusal(['groupBy' => 'reserve']));
		$this->assertNull(
			$this->refusal(
				[
					'years'   => 3,
					'metrics' => [['metric' => 'sum', 'field' => 'closing', 'as' => 'closing']],
					'carry'   => ['into' => 'opening', 'from' => 'closing'],
					'flags' => [['name' => 'under', 'left' => 'closing', 'op' => '<', 'right' => 'floor']],
				]
			)
		);
	}//end testASectionWithoutCarryOrFlagsAndAWellFormedOneAreAccepted()

	public function testACarryIsRefusedWithoutYearsWithoutBothMetricsOrWithAnUnknownOne(): void {
		$carry = ['into' => 'opening', 'from' => 'closing'];

		$this->assertSame('Section 2: `carry` needs `years`, the periods it carries a figure across', $this->refusal(['carry' => $carry]));
		$this->assertStringContainsString('(`from`)', (string) $this->refusal(['years' => 3, 'carry' => ['into' => 'opening']]));

		$unknown = $this->refusal(['years' => 3, 'carry' => $carry + ['start' => 'balance']]);
		$this->assertStringContainsString('`carry.start` names `balance`', (string) $unknown);

		$notText = $this->refusal(['years' => 3, 'carry' => $carry + ['start' => ['x']]]);
		$this->assertStringContainsString('`carry.start` names `array`', (string) $notText);
	}//end testACarryIsRefusedWithoutYearsWithoutBothMetricsOrWithAnUnknownOne()

	public function testFlagsAreRefusedWhenNotAListMalformedOrNamingAnUnknownFigure(): void {
		$flag = ['name' => 'under', 'left' => 'closing', 'op' => '<', 'right' => 'floor'];

		$this->assertSame('Section 2: `flags` MUST be a list', $this->refusal(['flags' => ['under' => []]]));
		$this->assertStringContainsString('`op` of', (string) $this->refusal(['flags' => [['op' => '<<'] + $flag]]));
		$this->assertStringContainsString('`flag under.right` names `ceiling`', (string) $this->refusal(['flags' => [['right' => 'ceiling'] + $flag]]));
	}//end testFlagsAreRefusedWhenNotAListMalformedOrNamingAnUnknownFigure()

	public function testCarryAndFlagsAreRefusedOnASectionWithoutAMetricsTable(): void {
		$flags   = ['flags' => [['name' => 'under', 'left' => 'closing', 'op' => '<', 'right' => 'floor']]];
		$metrics = ['metrics' => [['metric' => 'sum', 'field' => 'closing', 'as' => 'closing']]];

		$this->assertStringContainsString('own `metrics`', (string) $this->refusal($flags));
		$this->assertStringContainsString('`columnBy`', (string) $this->refusal($flags + $metrics + ['columnBy' => 'year']));
		$this->assertStringContainsString('`missingFromPeriod`', (string) $this->refusal($flags + $metrics + ['missingFromPeriod' => true]));
		$this->assertNull($this->refusal($flags + $metrics));
	}//end testCarryAndFlagsAreRefusedOnASectionWithoutAMetricsTable()
}//end class
