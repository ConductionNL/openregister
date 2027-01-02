<?php

/**
 * Tests for the report sections counted over the NL GOV rule results.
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
 *
 * @spec openspec/changes/nl-gov-conformance-report-template/specs/rapportage-bi-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\ApiConformanceRowsInterface;
use OCA\OpenRegister\Search\Service\Reporting\ReportApiConformanceCounts;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionRun;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReportApiConformanceCounts::class)]
#[UsesClass(ReportSectionRun::class)]
#[UsesClass(ReportSectionSource::class)]
#[UsesClass(ReportPeriod::class)]
class ReportApiConformanceCountsTest extends TestCase {
	/**
	 * The registers the port was asked for.
	 *
	 * @var list<string|null>
	 */
	private array $asked = [];

	private function counts(): ReportApiConformanceCounts {
		$rows = [
			['id' => 'r1', 'title' => 'One', 'level' => 'must', 'result' => 'pass', 'findingCount' => 0, 'registerId' => '7'],
			['id' => 'r2', 'title' => 'Two', 'level' => 'should', 'result' => 'fail', 'findingCount' => 2, 'registerId' => '7'],
			['id' => 'r3', 'title' => 'Three', 'level' => 'must', 'result' => 'fail', 'findingCount' => 1, 'registerId' => '7'],
		];
		$port = new class($rows, $this->asked) implements ApiConformanceRowsInterface {
			public function __construct(private array $rows, private array &$asked) {
			}

			public function rows(?string $register): array {
				$this->asked[] = $register;
				return $this->rows;
			}
		};

		return new ReportApiConformanceCounts($port);
	}

	private static function sectionRun(array $section, array $dataSource = []): ReportSectionRun {
		$source = new ReportSectionSource(template: ['dataSource' => ['type' => 'apiConformance'] + $dataSource], section: $section);
		return new ReportSectionRun($source, $section, new ReportPeriod('2026-01-01', '2026-03-31'));
	}

	public function testGroupedByResultCountsTheRulesLargestFirst(): void {
		$data = $this->counts()->data(self::sectionRun(['type' => 'grouped', 'groupBy' => 'result']));

		$this->assertSame([['key' => 'fail', 'value' => 2], ['key' => 'pass', 'value' => 1]], $data['groups']);
	}

	public function testATotalCountsEveryRuleThatMeetsTheFilters(): void {
		$all  = $this->counts()->data(self::sectionRun(['type' => 'total', 'title' => 'Rules']));
		$must = $this->counts()->data(self::sectionRun(['type' => 'total'], ['filters' => ['level' => 'must']]));

		$this->assertSame([['key' => 'Rules', 'value' => 3]], $all['groups']);
		$this->assertSame(2, $must['groups'][0]['value']);
	}

	public function testEntriesListTheNamedColumns(): void {
		$data = $this->counts()->data(self::sectionRun(['type' => 'entries', 'columns' => ['id', 'result', 'findingCount']], ['filters' => ['result' => 'fail']]));

		$this->assertSame(['id', 'result', 'findingCount'], $data['table']['columns']);
		$this->assertSame([['r2', 'fail', '2'], ['r3', 'fail', '1']], $data['table']['rows']);
	}

	public function testTheRegisterNarrowsThroughThePortAndIsNotComparedAgain(): void {
		$counts = $this->counts();
		$data   = $counts->data(self::sectionRun(['type' => 'total'], ['register' => 'zaken']));

		$this->assertSame(3, $data['groups'][0]['value']);
	}

	public function testAFilterTheRulesCannotAnswerIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('ipAddress');

		$this->counts()->data(self::sectionRun(['type' => 'total'], ['filters' => ['ipAddress' => '1.2.3.4']]));
	}

	public function testAListOfRegistersIsRefusedInsteadOfJudgingTheCombinedDocument(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('single id');

		$this->counts()->data(self::sectionRun(['type' => 'total'], ['filters' => ['register' => ['a', 'b']]]));
	}

	public function testAGroupingOrColumnTheRulesCannotAnswerIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);

		$this->counts()->data(self::sectionRun(['type' => 'grouped', 'groupBy' => 'title']));
	}

	public function testAnEntryListWithoutKnownColumnsIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);

		$this->counts()->data(self::sectionRun(['type' => 'entries', 'columns' => ['password']]));
	}
}
