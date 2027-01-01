<?php

/**
 * Unit test of the row-reading report sections: which sections they take, the
 * render date's time zone and the up-front checks.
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

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Reporting\ReportConditionCount;
use OCA\OpenRegister\Search\Service\Reporting\ReportRowSections;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionQuery;
use OCA\OpenRegister\Search\Service\Reporting\ReportTemplateGenerator;
use OCP\IConfig;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The row-reading sections.
 *
 * @spec openspec/changes/report-conditions-classify-rows/specs/rapportage-bi-export/spec.md
 */
class ReportRowSectionsTest extends TestCase {

	/**
	 * Which sections read row by row.
	 *
	 * @return void
	 */
	public function testItTakesClassifyRowsAndConditionedMetricOrGroupedSections(): void {
		$this->assertTrue(ReportRowSections::handles(['type' => 'classify']));
		$this->assertTrue(ReportRowSections::handles(['type' => 'rows']));
		$this->assertTrue(ReportRowSections::handles(['type' => 'metric', 'condition' => 'a = 1']));
		$this->assertTrue(ReportRowSections::handles(['condition' => 'a = 1']));
		$this->assertFalse(ReportRowSections::handles(['type' => 'metric', 'expression' => 'COUNT(*)']));
		$this->assertFalse(ReportRowSections::handles(['type' => 'series', 'condition' => 'a = 1']));
		$this->assertTrue(in_array('classify', ReportTemplateGenerator::SECTION_TYPES, true));
		$this->assertTrue(in_array('rows', ReportTemplateGenerator::SECTION_TYPES, true));
	}//end testItTakesClassifyRowsAndConditionedMetricOrGroupedSections()

	/**
	 * TODAY is read in the instance time zone, and in UTC when that is unknown.
	 *
	 * @return void
	 */
	public function testTodayIsInTheInstanceTimeZone(): void {
		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValueString')->with('default_timezone', 'UTC')->willReturnOnConsecutiveCalls('Europe/Amsterdam', 'Nowhere/Else');
		$reader = $this->createMock(\OCA\OpenRegister\Search\Service\Reporting\ReportRowReader::class);
		$sections = new ReportRowSections($this->createMock(ReportSectionQuery::class), new ReportConditionCount($reader, $config));

		$first = $sections->today();
		$this->assertSame('Europe/Amsterdam', $first->getTimezone()->getName());
		$this->assertSame($first, $sections->today(), 'TODAY is read once, so every section reads the same day');
		$unknown = new ReportRowSections($this->createMock(ReportSectionQuery::class), new ReportConditionCount($reader, $config));
		$this->assertSame('UTC', $unknown->today()->getTimezone()->getName());
		$this->assertSame('UTC', (new ReportRowSections($this->createMock(ReportSectionQuery::class)))->today()->getTimezone()->getName());
	}//end testTodayIsInTheInstanceTimeZone()

	/**
	 * Malformed configuration is refused before anything is read.
	 *
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function malformed(): array {
		return [
			'condition' => [['type' => 'metric', 'condition' => 'a <']],
			'classify' => [['type' => 'classify']],
			'rows' => [['type' => 'rows', 'columns' => []]],
		];
	}//end malformed()

	/**
	 * A malformed section is refused up front.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return void
	 */
	#[DataProvider('malformed')]
	public function testMalformedConfigurationIsRefusedUpFront(array $section): void {
		$this->expectException(InvalidArgumentException::class);

		(new ReportRowSections($this->createMock(ReportSectionQuery::class)))->assertConfig($section);
	}//end testMalformedConfigurationIsRefusedUpFront()

	/**
	 * Well-formed configuration passes.
	 *
	 * @return void
	 */
	/**
	 * A total section's metric list is checked with the rest of the configuration.
	 *
	 * @return void
	 */
	public function testATotalSectionWithAnUnreadableMetricExpressionIsRefusedUpFront(): void {
		$sections = new ReportRowSections($this->createMock(ReportSectionQuery::class));

		$this->expectException(InvalidArgumentException::class);
		$sections->assertConfig(['type' => 'total', 'metrics' => [['expression' => 'SUM(currentBalance, currentBalance>0)']]]);
	}

	public function testWellFormedConfigurationPasses(): void {
		$sections = new ReportRowSections($this->createMock(ReportSectionQuery::class));
		$sections->assertConfig(['type' => 'rows', 'columns' => ['title'], 'condition' => 'a IS NULL']);
		$sections->assertConfig(['type' => 'grouped', 'groupBy' => 'x']);

		$this->addToAssertionCount(1);
	}//end testWellFormedConfigurationPasses()
}//end class
