<?php

/**
 * A pivot section reads `@self.created` and `@self.updated` as its row or column field.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.MissingReturn -- PHPUnit fixtures and tests; the signature IS the contract.

use OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery;
use OCA\OpenRegister\Search\Service\Reporting\ReportPivotSection;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 */
#[CoversClass(\OCA\OpenRegister\Search\Service\Reporting\ReportPivotSection::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Aggregation\AggregateReportEnvelope::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Aggregation\AggregationLayout::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportPivotTable::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportSectionRows::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource::class)]
final class ReportPivotSectionMetadataFieldsTest extends TestCase {

	/**
	 * The key the runner groups a field under in a multi-field run, as the aggregation runner names it.
	 *
	 * @param string $field The field as the section names it.
	 */
	private static function runnerKey(string $field): string {
		return ['@self.created' => '_created', '@self.updated' => '_updated'][$field] ?? $field;
	}

	/**
	 * The section's cells, run over a fake runner that answers like the real one:
	 * single-field runs return `key`, the two-field run keys each field under its column.
	 *
	 * @param string $row    The section's groupBy.
	 * @param string $column The section's columnBy.
	 */
	private static function cells(string $row, string $column): array {
		$values = [
			$row => ['a', 'b'],
			$column => ['2026-01', '2026-02'],
		];
		$run = static function (ReportSectionSource $source, AggregationQuery $query) use ($row, $column, $values): array {
			$fields = $query->getGroupByFields();
			if (count($fields) === 1) {
				return ['groups' => array_map(static fn (string $key): array => ['key' => $key, 'value' => 1], $values[$fields[0]])];
			}

			return ['groups' => [
				['keys' => [self::runnerKey($row) => 'a', self::runnerKey($column) => '2026-01'], 'value' => 2],
				['keys' => [self::runnerKey($row) => 'b', self::runnerKey($column) => '2026-02'], 'value' => 3],
			]];
		};
		$section = ['groupBy' => $row, 'columnBy' => $column];
		$source = new ReportSectionSource(['dataSource' => ['register' => 'cases', 'schema' => 'case']], $section);

		return (new ReportPivotSection(source: $source, run: $run))->data(section: $section, filter: [])['pivot']['cells'];
	}

	public static function fieldPairs(): array {
		return [
			'@self.created as column' => ['type', '@self.created'],
			'@self.updated as column' => ['type', '@self.updated'],
			'@self.created as row' => ['@self.created', 'type'],
			'@self.updated as row' => ['@self.updated', 'type'],
			'two plain fields' => ['type', 'month'],
		];
	}

	#[DataProvider('fieldPairs')]
	public function testEveryCellCarriesItsRowAndColumnKey(string $row, string $column): void {
		$cells = self::cells($row, $column);

		$this->assertSame(
			[
				['row' => 'a', 'column' => '2026-01', 'value' => 2],
				['row' => 'b', 'column' => '2026-02', 'value' => 3],
			],
			$cells
		);
	}
}//end class
