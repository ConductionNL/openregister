<?php

/**
 * ReportRowFields reads metadata, nested metadata and properties off a rendered object.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/quality-statistics-engine-template/specs/mdm-quality-api/spec.md#requirement-quality-statistics-must-be-rendered-by-the-report-engine
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use OCA\OpenRegister\Search\Service\Reporting\ReportRowFields;
use PHPUnit\Framework\TestCase;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

final class ReportRowFieldsTest extends TestCase {
	/**
	 * A rendered object with a quality assessment in its metadata.
	 *
	 * @return array<string, mixed>
	 */
	private static function row(): array {
		return [
			'qualityScore' => 0.4,
			'@self' => [
				'created' => '2026-12-01T10:00:00+00:00',
				'quality' => ['score' => 0.75, 'status' => 'fair'],
				'tmlo' => null,
			],
		];
	}//end row()

	public function testSelfColumnDotKeyReadsOneKeyInsideTheColumn(): void {
		self::assertSame(0.75, ReportRowFields::valueOf(row: self::row(), field: '@self.quality.score'));
		self::assertSame('fair', ReportRowFields::valueOf(row: self::row(), field: '@self.quality.status'));
	}//end testSelfColumnDotKeyReadsOneKeyInsideTheColumn()

	public function testAMissingKeyOrANonListColumnReadsNull(): void {
		self::assertNull(ReportRowFields::valueOf(row: self::row(), field: '@self.quality.missing'));
		self::assertNull(ReportRowFields::valueOf(row: self::row(), field: '@self.tmlo.level'));
		self::assertNull(ReportRowFields::valueOf(row: self::row(), field: '@self.created.year'));
		self::assertNull(ReportRowFields::valueOf(row: ['score' => 1], field: '@self.quality.score'));
	}//end testAMissingKeyOrANonListColumnReadsNull()

	public function testPlainMetadataAndPropertiesReadAsBefore(): void {
		self::assertSame('2026-12-01T10:00:00+00:00', ReportRowFields::valueOf(row: self::row(), field: '@self.created'));
		self::assertSame('2026-12-01T10:00:00+00:00', ReportRowFields::valueOf(row: self::row(), field: '_created'));
		self::assertSame(0.4, ReportRowFields::valueOf(row: self::row(), field: 'qualityScore'));
		self::assertSame(['score' => 0.75, 'status' => 'fair'], ReportRowFields::valueOf(row: self::row(), field: '@self.quality'));
	}//end testPlainMetadataAndPropertiesReadAsBefore()

	public function testAMetadataColumnWhoseNameHasADotIsReadWhole(): void {
		$row = ['@self' => ['a.b' => 'whole', 'a' => ['b' => 'nested']]];
		self::assertSame('whole', ReportRowFields::valueOf(row: $row, field: '@self.a.b'));
	}//end testAMetadataColumnWhoseNameHasADotIsReadWhole()
}//end class
