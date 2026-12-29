<?php

/**
 * Tests the section type and time interval a section run reads from its section.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionRun;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ReportSectionRunTest extends TestCase {

	/**
	 * A run of the given section over January 2026.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return ReportSectionRun
	 */
	private static function runOf(array $section): ReportSectionRun {
		$source = new ReportSectionSource(template: ['dataSource' => ['register' => 'cases', 'schema' => 'case']], section: $section);

		return new ReportSectionRun(source: $source, section: $section, period: new ReportPeriod(from: '2026-01-01', to: '2026-01-31'));
	}

	public function testASectionWithoutATypeIsGrouped(): void {
		$this->assertSame('grouped', self::runOf(section: [])->type());
	}

	public function testTheSectionsOwnTypeIsKept(): void {
		$this->assertSame('total', self::runOf(section: ['type' => 'total'])->type());
		$this->assertSame('timeseries', self::runOf(section: ['type' => 'timeseries'])->type());
	}

	public function testASectionWithoutAnIntervalCountsPerMonth(): void {
		$this->assertSame('month', self::runOf(section: ['type' => 'timeseries'])->interval());
	}

	/**
	 * @return array<string, array{0: mixed, 1: string}>
	 */
	public static function intervals(): array {
		return [
			'lower case kept' => ['week', 'week'],
			'upper case lowered' => ['QUARTER', 'quarter'],
			'mixed case lowered' => ['Year', 'year'],
		];
	}

	#[DataProvider('intervals')]
	public function testTheIntervalIsReadInLowerCase(mixed $interval, string $expected): void {
		$this->assertSame($expected, self::runOf(section: ['interval' => $interval])->interval());
	}

	public function testTheRunCarriesItsSourceSectionAndPeriod(): void {
		$section = ['type' => 'total', 'title' => 'All'];
		$run = self::runOf(section: $section);

		$this->assertSame($section, $run->section);
		$this->assertSame('cases', $run->source->register);
		$this->assertInstanceOf(ReportPeriod::class, $run->period);
	}
}
