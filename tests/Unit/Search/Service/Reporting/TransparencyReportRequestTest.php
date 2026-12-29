<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * TransparencyReportRequest: a Woo report request keeps its register, schema,
 * year, field names and day as given, falls back to today when no day is
 * given, and cannot be changed afterwards.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-woo-transparency-reporting
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTimeImmutable;
use Error;
use OCA\OpenRegister\Search\Service\Reporting\TransparencyReportFields;
use OCA\OpenRegister\Search\Service\Reporting\TransparencyReportRequest;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Search\Service\Reporting\TransparencyReportRequest
 */
final class TransparencyReportRequestTest extends TestCase {

	public function testItKeepsWhatItIsGiven(): void {
		$fields = new TransparencyReportFields(category: 'kind', published: 'issued');
		$today  = new DateTimeImmutable('2026-06-30');

		$request = new TransparencyReportRequest(
			registerRef: 'woo',
			schemaRef: 'publication',
			year: 2026,
			fields: $fields,
			today: $today,
		);

		$this->assertSame('woo', $request->registerRef);
		$this->assertSame('publication', $request->schemaRef);
		$this->assertSame(2026, $request->year);
		$this->assertSame($fields, $request->fields);
		$this->assertSame($today, $request->today);
	}

	public function testWithoutADayItIsDrawnUpForToday(): void {
		$before  = new DateTimeImmutable('now');
		$request = new TransparencyReportRequest(registerRef: '7', schemaRef: '', year: 2025, fields: new TransparencyReportFields());
		$after   = new DateTimeImmutable('now');

		$this->assertGreaterThanOrEqual($before, $request->today);
		$this->assertLessThanOrEqual($after, $request->today);
		$this->assertSame('', $request->schemaRef);
	}

	public function testTheRequestCannotBeChangedAfterwards(): void {
		$request = new TransparencyReportRequest(registerRef: 'woo', schemaRef: '', year: 2026, fields: new TransparencyReportFields());

		$this->expectException(Error::class);
		$request->year = 2027;
	}
}
