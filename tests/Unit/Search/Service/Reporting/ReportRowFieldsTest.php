<?php

/**
 * Tests how a report reads a field from an object row and turns its filter into search parameters.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Reporting\ReportRowFields;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ReportRowFieldsTest extends TestCase {

	/**
	 * @return array<string, array{0: string, 1: ?string}>
	 */
	public static function columns(): array {
		return [
			'dotted metadata'           => ['@self.created', 'created'],
			'dotted, any column'        => ['@self.register', 'register'],
			'underscored metadata'      => ['_owner', 'owner'],
			'underscored organisation'  => ['_organisation', 'organisation'],
			'underscored, not metadata' => ['_status', null],
			'a plain property'          => ['status', null],
			'a bare underscore'         => ['_', null],
		];
	}

	#[DataProvider('columns')]
	public function testOnlyMetadataNamesMapToAMetadataColumn(string $name, ?string $column): void {
		$this->assertSame($column, ReportRowFields::metadataColumn(name: $name));
	}

	public function testAPropertyIsReadFromTheRowAndMetadataFromItsSelfBlock(): void {
		$row = ['status' => 'open', 'created' => 'not this', '@self' => ['created' => '2026-01-02', 'uuid' => 'u-1']];

		$this->assertSame('open', ReportRowFields::valueOf(row: $row, field: 'status'));
		$this->assertSame('2026-01-02', ReportRowFields::valueOf(row: $row, field: '_created'));
		$this->assertSame('u-1', ReportRowFields::valueOf(row: $row, field: '@self.uuid'));
	}

	public function testAMissingFieldIsNull(): void {
		$this->assertNull(ReportRowFields::valueOf(row: ['status' => 'open'], field: 'amount'));
		$this->assertNull(ReportRowFields::valueOf(row: ['status' => 'open'], field: '_owner'));
	}

	public function testAFilterSplitsIntoPropertiesAndMetadata(): void {
		$params = ReportRowFields::searchParams(filter: [
			'status'         => 'open',
			'_owner'         => 'alice',
			'@self.register' => 5,
			'amount'         => ['gte' => 10],
		]);

		$this->assertSame(
			['status' => 'open', '@self' => ['owner' => 'alice', 'register' => 5], 'amount' => ['gte' => 10]],
			$params
		);
	}

	public function testAnExactValueIsUnwrapped(): void {
		$params = ReportRowFields::searchParams(filter: ['status' => ['eq' => 'closed'], '_name' => ['eq' => 'x']]);

		$this->assertSame(['status' => 'closed', '@self' => ['name' => 'x']], $params);
	}

	public function testAnExactValueBesideARangeIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('The filter on amount has an exact value and a range');

		ReportRowFields::searchParams(filter: ['amount' => ['eq' => 3, 'lt' => 9]]);
	}

	public function testAnEmptyFilterIsNoParameters(): void {
		$this->assertSame([], ReportRowFields::searchParams(filter: []));
	}
}
