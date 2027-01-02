<?php

/**
 * Tests that TransparencyReportRequest keeps what a Woo report is asked about, with today as its default day.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-woo-transparency-reporting
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use DateTimeImmutable;
use OCA\OpenRegister\Search\Service\Reporting\TransparencyReportFields;
use OCA\OpenRegister\Search\Service\Reporting\TransparencyReportRequest;
use PHPUnit\Framework\TestCase;

/**
 * TransparencyReportRequest: the register, schema, year, fields and day of a Woo report.
 */
final class TransparencyReportRequestTest extends TestCase {
	public function testItKeepsEverythingItIsGiven(): void {
		$fields = new TransparencyReportFields(category: 'soort', published: 'gepubliceerd', deadline: 'termijn', title: 'naam');
		$today  = new DateTimeImmutable('2026-06-15T10:00:00Z');

		$request = new TransparencyReportRequest(
			registerRef: 'woo',
			schemaRef: 'besluiten',
			year: 2025,
			fields: $fields,
			today: $today
		);

		self::assertSame('woo', $request->registerRef);
		self::assertSame('besluiten', $request->schemaRef);
		self::assertSame(2025, $request->year);
		self::assertSame($fields, $request->fields);
		self::assertSame($today, $request->today);
	}

	public function testWithoutADayItIsToday(): void {
		$before  = new DateTimeImmutable('now');
		$request = new TransparencyReportRequest(registerRef: '7', schemaRef: '', year: 2026, fields: new TransparencyReportFields());
		$after   = new DateTimeImmutable('now');

		self::assertGreaterThanOrEqual($before, $request->today);
		self::assertLessThanOrEqual($after, $request->today);
		self::assertSame('', $request->schemaRef);
		self::assertSame(['categorie', 'publicatiedatum', 'wettelijke_deadline', 'titel'], $request->fields->read());
	}
}
