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

use DateTimeImmutable;
use Generator;
use InvalidArgumentException;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Search\Service\Reporting\ReportConditionCount;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportReadScope;
use OCA\OpenRegister\Search\Service\Reporting\ReportReadWindow;
use OCA\OpenRegister\Search\Service\Reporting\ReportRowReader;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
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
	 * A grouped section with a condition and a metrics list answers its table over the objects that meet the condition.
	 *
	 * @return void
	 */
	public function testAGroupedSectionWithAConditionKeepsItsMetrics(): void {
		$rows = [
			['@self' => ['uuid' => 'a'], 'stage' => 'new', 'value' => 10],
			['@self' => ['uuid' => 'b'], 'stage' => null, 'value' => 20],
			['@self' => ['uuid' => 'c'], 'stage' => 'won', 'value' => 30],
		];
		$reader = $this->createMock(ReportRowReader::class);
		$reader->method('pair')->willReturn([new Register(), new Schema()]);
		$reader->method('rows')->willReturnCallback(
			static function () use ($rows): Generator {
				yield from $rows;
			}
		);

		$section  = [
			'groupBy'   => 'stage',
			'condition' => 'stage IS NOT NULL',
			'metrics'   => [['metric' => 'count', 'as' => 'n'], ['metric' => 'sum', 'field' => 'value', 'as' => 'total']],
		];
		$answer   = ['groups' => [], 'table' => ['columns' => ['stage', 'n', 'total'], 'rows' => [['new', 1, 10], ['won', 1, 30]]]];
		$received = [];
		$query    = $this->createMock(ReportSectionQuery::class);
		$query->method('data')->willReturnCallback(
			function (ReportSectionSource $source, array $given) use (&$received, $answer): array {
				$received = ['filter' => $source->filter, 'section' => $given];
				return $answer;
			}
		);

		$scope = new ReportReadScope(
			new ReportSectionSource(['dataSource' => ['register' => 'leads', 'schema' => 'lead']], []),
			new ReportReadWindow(new ReportPeriod('2026-01-01', '2026-12-31'), new DateTimeImmutable('2026-12-25'))
		);
		$data  = (new ReportRowSections($query, new ReportConditionCount($reader)))->data($scope, $section);

		$this->assertSame($answer, $data, 'the table has a column per metric, as it does without the condition');
		$this->assertSame(['uuid' => ['in' => ['a', 'c']]], $received['filter'], 'the metrics read only the objects that meet the condition');
		$this->assertArrayNotHasKey('condition', $received['section']);
		$this->assertSame($section['metrics'], $received['section']['metrics']);
	}//end testAGroupedSectionWithAConditionKeepsItsMetrics()

	/**
	 * Nothing meeting the condition reads no object at all, not every object.
	 *
	 * @return void
	 */
	public function testNoMatchingObjectReadsNoObject(): void {
		$source = new ReportSectionSource(['dataSource' => ['register' => 'leads', 'schema' => 'lead', 'filters' => ['open' => true]]], []);

		$this->assertSame(['open' => true, 'uuid' => ['in' => ['']]], $source->onlyObjects([])->filter);
		$this->assertSame(['open' => true], $source->filter, 'the original source keeps its filter');
	}//end testNoMatchingObjectReadsNoObject()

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
	public function testWellFormedConfigurationPasses(): void {
		$sections = new ReportRowSections($this->createMock(ReportSectionQuery::class));
		$sections->assertConfig(['type' => 'rows', 'columns' => ['title'], 'condition' => 'a IS NULL']);
		$sections->assertConfig(['type' => 'grouped', 'groupBy' => 'x']);

		$this->addToAssertionCount(1);
	}//end testWellFormedConfigurationPasses()
}//end class
