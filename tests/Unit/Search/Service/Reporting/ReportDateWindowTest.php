<?php

/**
 * Tests for report templates without a date window (dateField none).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/changes/report-template-without-date-window/specs/rapportage-bi-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use DateTimeImmutable;
use InvalidArgumentException;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectFinderInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Search\Service\Reporting\ReportDateWindow;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use OCA\OpenRegister\Search\Service\Reporting\ReportTemplateGenerator;
use OCA\OpenRegister\Search\Service\Reporting\ScheduledTemplateReport;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A template whose date property is `none` counts every selected object and
 * refuses the options that need a date.
 */
class ReportDateWindowTest extends TestCase {

	/**
	 * A ledger-style template that selects its objects by a period id.
	 *
	 * @return array<string, mixed>
	 */
	private static function template(): array {
		return [
			'dateField' => 'none',
			'parameters' => [['name' => 'periodId', 'required' => true]],
			'dataSource' => ['register' => 'books', 'schema' => 'line', 'filters' => ['periodId' => ['$param' => 'periodId']]],
			'sections' => [['key' => 'perAccount', 'type' => 'grouped', 'groupBy' => 'account', 'metric' => 'sum', 'field' => 'amount']],
		];
	}//end template()

	public function testWithoutADateWindowTheFilterIsLeftAsItIs(): void {
		$period = new ReportPeriod(from: '2026-01-01', to: '2026-03-31');
		$filter = ['periodId' => '2026-Q1', 'eliminationFlag' => false];

		$this->assertSame(expected: $filter, actual: $period->narrow(filter: $filter, field: ReportDateWindow::NONE));
	}//end testWithoutADateWindowTheFilterIsLeftAsItIs()

	public function testWithADateFieldThePeriodStillNarrows(): void {
		$period = new ReportPeriod(from: '2026-01-01', to: '2026-03-31');

		$this->assertSame(
			expected: ['periodId' => '2026-Q1', 'postingDate' => ['gte' => '2026-01-01', 'lt' => '2026-04-01']],
			actual: $period->narrow(filter: ['periodId' => '2026-Q1'], field: 'postingDate')
		);
	}//end testWithADateFieldThePeriodStillNarrows()

	public function testASectionTakesTheTemplatesNoneUnlessItNamesItsOwnField(): void {
		$template = self::template();

		$this->assertTrue(condition: ReportDateWindow::hasNoWindow(template: $template, section: $template['sections'][0]));
		$this->assertFalse(condition: ReportDateWindow::hasNoWindow(template: $template, section: ['dateField' => 'bookedAt']));
		$this->assertFalse(condition: ReportDateWindow::hasNoWindow(template: ['dateField' => 'bookedAt'], section: []));
		$this->assertTrue(condition: ReportDateWindow::hasNoWindow(template: [], section: ['dateField' => 'none']));
		$this->assertSame(
			expected: 'none',
			actual: (new ReportSectionSource(template: $template, section: $template['sections'][0]))->dateField
		);
	}//end testASectionTakesTheTemplatesNoneUnlessItNamesItsOwnField()

	/**
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	public static function datedOptions(): array {
		return [
			'previous period' => [['compareWithPreviousPeriod' => true], 'compareWithPreviousPeriod'],
			'previous year' => [['compareWithPreviousYear' => true], 'compareWithPreviousYear'],
			'years' => [['years' => 3], 'years'],
			'interval' => [['interval' => 'month'], 'interval'],
			'series' => [['type' => 'series'], 'series section'],
		];
	}//end datedOptions()

	#[DataProvider('datedOptions')]
	public function testADatedOptionIsRefusedBeforeAnythingIsRead(array $option, string $named): void {
		$template = self::template();
		$section  = array_merge($template['sections'][0], $option);

		$this->expectException(exception: InvalidArgumentException::class);
		$this->expectExceptionMessage(message: $named);
		ReportDateWindow::assertSection(template: $template, section: $section);
	}//end testADatedOptionIsRefusedBeforeAnythingIsRead()

	public function testDatedOptionsStayAllowedWithADateWindowOrWhenSwitchedOff(): void {
		$template = self::template();
		ReportDateWindow::assertSection(template: $template, section: ['compareWithPreviousYear' => false, 'years' => null]);
		ReportDateWindow::assertSection(template: $template, section: ['years' => 1]);
		ReportDateWindow::assertSection(template: ['dateField' => 'bookedAt'], section: ['type' => 'series', 'interval' => 'month', 'years' => 3]);

		$this->addToAssertionCount(count: 1);
	}//end testDatedOptionsStayAllowedWithADateWindowOrWhenSwitchedOff()

	public function testAScheduleRendersItWithItsParametersAndNoWindowApplies(): void {
		$object = new ObjectEntity();
		$object->setObject(self::template());
		$finder = $this->createMock(type: MagicObjectFinderInterface::class);
		$finder->method('find')->willReturn($object);
		$generator = $this->createMock(type: ReportTemplateGenerator::class);
		$generator->expects($this->once())->method('generate')
			->with(
				$this->callback(callback: static fn (array $t): bool => $t['dateField'] === 'none' && $t['dataSource']['filters'] === ['periodId' => '2026-Q1']),
				$this->callback(
					callback: static fn (ReportPeriod $p): bool => $p->narrow(filter: ['periodId' => '2026-Q1'], field: 'none') === ['periodId' => '2026-Q1']
				),
				'csv'
			)
			->willReturn(['mime' => 'text/csv', 'filename' => 'tb.csv', 'bytes' => 'a,b']);

		$result = (new ScheduledTemplateReport(generator: $generator, objectMapper: $finder))->run(
			options: ScheduledTemplateReport::options(options: ['templateId' => 'tb', 'format' => 'csv', 'period' => 'previous-month', 'parameters' => ['periodId' => '2026-Q1']]),
			now: new DateTimeImmutable('2026-04-02 08:00')
		);

		$this->assertSame(expected: 'a,b', actual: $result['bytes']);
	}//end testAScheduleRendersItWithItsParametersAndNoWindowApplies()
}//end class
