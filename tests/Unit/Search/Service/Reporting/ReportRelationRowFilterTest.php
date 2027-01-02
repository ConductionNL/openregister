<?php

/**
 * ReportRelationRowFilter: a section filters and dates its rows through a relation path.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/changes/report-relation-path-filters/specs/rapportage-bi-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.MissingReturn -- PHPUnit tests; the signature IS the contract.

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportRelationRowFilter;
use PHPUnit\Framework\TestCase;

final class ReportRelationRowFilterTest extends TestCase {
	private ReportPeriod $march;

	protected function setUp(): void {
		$this->march = new ReportPeriod(from: '2026-03-01', to: '2026-03-31');
	}

	public function testPlainFilterAndDateStayInTheDatabaseFilter(): void {
		$filter = ReportRelationRowFilter::split(filter: ['side' => 'credit'], dateField: 'bookedOn');

		$this->assertFalse($filter->readsRelations());
		$this->assertSame([], $filter->readPaths());
		$this->assertSame(
			['side' => 'credit', 'bookedOn' => ['gte' => '2026-03-01', 'lt' => '2026-04-01']],
			$filter->databaseFilter(period: $this->march, dateField: 'bookedOn')
		);
	}

	public function testRelationKeysLeaveTheDatabaseFilter(): void {
		$filter = ReportRelationRowFilter::split(
			filter: ['side' => 'credit', 'transaction.status' => 'settled'],
			dateField: 'transaction.settledAt'
		);

		$this->assertTrue($filter->readsRelations());
		$this->assertSame(['transaction.status', 'transaction.settledAt'], $filter->readPaths());
		$this->assertSame(['side' => 'credit'], $filter->databaseFilter(period: $this->march, dateField: 'transaction.settledAt'));
	}

	public function testOnlyRowsWithAMatchingRelatedValueAreKept(): void {
		$filter = ReportRelationRowFilter::split(filter: ['transaction.status' => 'settled'], dateField: '@self.created');
		$rows = [
			['id' => 'a', 'transaction.status' => 'settled'],
			['id' => 'b', 'transaction.status' => 'open'],
			['id' => 'c', 'transaction.status' => null],
			['id' => 'd'],
		];

		$this->assertSame(['a'], array_column($filter->kept(rows: $rows, period: $this->march), 'id'));
	}

	public function testARelatedDatePlacesTheRowInThePeriod(): void {
		$filter = ReportRelationRowFilter::split(filter: [], dateField: 'transaction.settledAt');
		$rows = [
			['id' => 'first-day', 'transaction.settledAt' => '2026-03-01'],
			['id' => 'last-moment', 'transaction.settledAt' => '2026-03-31T23:59:59'],
			['id' => 'april', 'transaction.settledAt' => '2026-04-01'],
			['id' => 'february', 'transaction.settledAt' => '2026-02-28T12:00:00'],
			['id' => 'no-date', 'transaction.settledAt' => null],
			['id' => 'not-a-date', 'transaction.settledAt' => 'soon'],
		];

		$this->assertSame(['first-day', 'last-moment'], array_column($filter->kept(rows: $rows, period: $this->march), 'id'));
	}

	public function testListsAndOperatorsCompare(): void {
		$filter = ReportRelationRowFilter::split(
			filter: ['account.type' => ['revenue', 'expenses'], 'account.number' => ['gte' => 4000, 'lt' => 9000]],
			dateField: '@self.created'
		);
		$rows = [
			['id' => 'kept', 'account.type' => 'revenue', 'account.number' => '8000'],
			['id' => 'wrong-type', 'account.type' => 'assets', 'account.number' => '8000'],
			['id' => 'too-low', 'account.type' => 'expenses', 'account.number' => '1000'],
			['id' => 'numeric-not-text', 'account.type' => 'expenses', 'account.number' => '10000'],
		];

		$this->assertSame(['kept'], array_column($filter->kept(rows: $rows, period: $this->march), 'id'));
	}

	public function testNotEqualAndBooleansCompare(): void {
		$filter = ReportRelationRowFilter::split(filter: ['case.closed' => true, 'case.status' => ['ne' => 'void']], dateField: '@self.created');

		$this->assertTrue($filter->keeps(row: ['case.closed' => true, 'case.status' => 'done'], period: $this->march));
		$this->assertFalse($filter->keeps(row: ['case.closed' => false, 'case.status' => 'done'], period: $this->march));
		$this->assertFalse($filter->keeps(row: ['case.closed' => true, 'case.status' => 'void'], period: $this->march));
	}

	public function testAnUnsupportedOperatorIsRefusedByName(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('relation path "transaction.status" supports eq, ne, gt, gte, lt, lte and in, not "like"');

		ReportRelationRowFilter::split(filter: ['transaction.status' => ['like' => 'sett%']], dateField: '@self.created');
	}

	public function testAConditionFilterIsMetOnPlainAndRelatedValues(): void {
		$row = ['side' => 'credit', 'account.type' => 'revenue', 'amount' => 5];

		$this->assertTrue(ReportRelationRowFilter::meetsFilter(row: $row, filter: ['side' => 'credit', 'account.type' => ['ne' => 'assets']]));
		$this->assertFalse(ReportRelationRowFilter::meetsFilter(row: $row, filter: ['side' => ['ne' => 'credit']]));
		$this->assertFalse(ReportRelationRowFilter::meetsFilter(row: $row, filter: ['missing' => 'x']));
		$this->assertTrue(ReportRelationRowFilter::meetsFilter(row: $row, filter: []));
	}
}
