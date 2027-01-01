<?php

/**
 * Tests the report-template kind of a scheduled report: its options, the
 * period a run covers, and the run itself.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-scheduled-report-generation
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use DateTimeImmutable;
use InvalidArgumentException;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectFinderInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportTemplateGenerator;
use OCA\OpenRegister\Search\Service\Reporting\ScheduledTemplateReport;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ScheduledTemplateReportTest extends TestCase {

	public function testOptionsAreNormalisedWithDefaults(): void {
		$this->assertSame(
			['templateId' => 'jaarverslag', 'period' => 'previous-month', 'format' => 'pdf'],
			ScheduledTemplateReport::options(options: ['templateId' => ' jaarverslag '])
		);
		$this->assertSame(
			['templateId' => '12', 'period' => 'previous-week', 'format' => 'ods'],
			ScheduledTemplateReport::options(options: ['templateId' => 12, 'period' => 'previous-week', 'format' => 'ODS'])
		);
	}//end testOptionsAreNormalisedWithDefaults()

	/**
	 * @return array<string, array{0: mixed, 1: string}>
	 */
	public static function badOptions(): array {
		return [
			'no options'      => [null, 'templateId'],
			'no template'     => [['period' => 'previous-week'], 'templateId'],
			'empty template'  => [['templateId' => '  '], 'templateId'],
			'unknown period'  => [['templateId' => 'a', 'period' => 'last-fortnight'], 'options.period'],
			'unknown format'  => [['templateId' => 'a', 'format' => 'docx'], 'options.format'],
		];
	}//end badOptions()

	#[DataProvider('badOptions')]
	public function testBadOptionsAreRefused(mixed $options, string $named): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage($named);

		ScheduledTemplateReport::options(options: $options);
	}//end testBadOptionsAreRefused()

	/**
	 * @return array<string, array{0: string, 1: string, 2: string, 3: string}>
	 */
	public static function periods(): array {
		return [
			'day'                  => ['previous-day', '2026-03-16 08:00', '2026-03-15', '2026-03-15'],
			'week on a monday'     => ['previous-week', '2026-03-16 08:00', '2026-03-09', '2026-03-15'],
			'week on a sunday'     => ['previous-week', '2026-03-22 23:00', '2026-03-09', '2026-03-15'],
			'month'                => ['previous-month', '2026-03-01 02:00', '2026-02-01', '2026-02-28'],
			'month in january'     => ['previous-month', '2026-01-31 02:00', '2025-12-01', '2025-12-31'],
			'quarter'              => ['previous-quarter', '2026-05-20 02:00', '2026-01-01', '2026-03-31'],
			'quarter in january'   => ['previous-quarter', '2026-01-02 02:00', '2025-10-01', '2025-12-31'],
			'year'                 => ['previous-year', '2026-01-01 00:30', '2025-01-01', '2025-12-31'],
		];
	}//end periods()

	#[DataProvider('periods')]
	public function testThePeriodIsTheOneThatJustEnded(string $period, string $now, string $from, string $to): void {
		$covered = ScheduledTemplateReport::periodFor(options: ['period' => $period], now: new DateTimeImmutable($now));

		$this->assertSame([$from, $to], [$covered->from, $covered->to]);
	}//end testThePeriodIsTheOneThatJustEnded()

	public function testAnUnknownPeriodIsRefused(): void {
		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('options.period must be one of: previous-day, previous-week, previous-month, previous-quarter, previous-year');

		ScheduledTemplateReport::periodFor(options: ['period' => 'previous-fortnight'], now: new DateTimeImmutable('2026-03-16 08:00'));
	}//end testAnUnknownPeriodIsRefused()

	public function testARunRendersTheTemplateOverThePeriodInItsFormat(): void {
		$template = ['title' => 'Meldingen', 'sections' => [['type' => 'total']]];
		$object = new ObjectEntity();
		$object->setObject($template);
		$finder = $this->createMock(MagicObjectFinderInterface::class);
		$finder->expects($this->once())->method('find')->with(42)->willReturn($object);
		$generator = $this->createMock(ReportTemplateGenerator::class);
		$generator->expects($this->once())->method('generate')
			->with(
				$this->callback(static fn (array $t): bool => ($t['title'] ?? null) === 'Meldingen' && $t['sections'] === $template['sections']),
				$this->callback(static fn (ReportPeriod $p): bool => $p->from === '2026-03-09' && $p->to === '2026-03-15'),
				'pdf'
			)
			->willReturn(['mime' => 'application/pdf', 'filename' => 'meldingen.pdf', 'bytes' => '%PDF-1.7']);

		$result = (new ScheduledTemplateReport(generator: $generator, objectMapper: $finder))->run(
			options: ['templateId' => '42', 'period' => 'previous-week'],
			now: new DateTimeImmutable('2026-03-16 08:00')
		);

		$this->assertSame(['bytes' => '%PDF-1.7', 'rowCount' => 0, 'extension' => 'pdf'], $result);
	}//end testARunRendersTheTemplateOverThePeriodInItsFormat()

	public function testScheduleParametersAreStoredAndBoundIntoEveryRun(): void {
		$options = ScheduledTemplateReport::options(options: ['templateId' => 'a', 'parameters' => ['caseType' => 'X']]);
		$this->assertSame(['caseType' => 'X'], $options['parameters']);

		$object = new ObjectEntity();
		$object->setObject(['parameters' => [['name' => 'caseType']], 'dataSource' => ['filters' => ['t' => ['$param' => 'caseType']]], 'sections' => [['type' => 'total']]]);
		$finder = $this->createMock(MagicObjectFinderInterface::class);
		$finder->method('find')->willReturn($object);
		$generator = $this->createMock(ReportTemplateGenerator::class);
		$generator->expects($this->once())->method('generate')
			->with($this->callback(static fn (array $t): bool => $t['dataSource']['filters'] === ['t' => 'X']), $this->anything(), 'pdf')
			->willReturn(['mime' => 'application/pdf', 'filename' => 'a.pdf', 'bytes' => '%PDF']);

		(new ScheduledTemplateReport(generator: $generator, objectMapper: $finder))->run(
			options: $options,
			now: new DateTimeImmutable('2026-03-16 08:00')
		);
	}

	public function testParametersThatAreNotAMapAreRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('options.parameters');

		ScheduledTemplateReport::options(options: ['templateId' => 'a', 'parameters' => 'X']);
	}
	/**
	 * A last-hours period keeps its hours and renders over the hours before the run.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/report-period-last-hours/specs/rapportage-bi-export/spec.md#requirement-a-scheduled-template-can-run-over-the-last-hours
	 */
	public function testALastHoursPeriodRunsOverTheHoursBeforeTheRun(): void {
		$options = ScheduledTemplateReport::options(options: ['templateId' => 'a', 'period' => 'last-hours', 'hours' => 24]);
		$this->assertSame(24, $options['hours']);
		$this->assertArrayNotHasKey('hours', ScheduledTemplateReport::options(options: ['templateId' => 'a', 'hours' => 24]));

		$period = ScheduledTemplateReport::periodFor(options: ['period' => 'last-hours', 'hours' => 24], now: new DateTimeImmutable('2026-11-13T07:00:00Z'));
		$this->assertSame('2026-11-12T07:00:00Z', $period->fromMoment);
		$this->assertSame('2026-11-13T07:00:00Z', $period->toMoment);
	}

	/**
	 * A last-hours period without hours from 1 to 168 is refused, naming options.hours.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/report-period-last-hours/specs/rapportage-bi-export/spec.md#requirement-a-scheduled-template-can-run-over-the-last-hours
	 */
	public function testALastHoursPeriodWithoutValidHoursIsRefused(): void {
		foreach ([null, 0, 169, '24'] as $hours) {
			try {
				ScheduledTemplateReport::options(options: ['templateId' => 'a', 'period' => 'last-hours', 'hours' => $hours]);
				$this->fail('hours ' . var_export($hours, true) . ' was accepted');
			} catch (InvalidArgumentException $error) {
				$this->assertStringContainsString('options.hours', $error->getMessage());
			}
		}
	}
}//end class
