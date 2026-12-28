<?php

/**
 * The database statistics tables SettingsService reads from settings-database-stats.json.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Service\SettingsService;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * @spec exclude refactor: the tables moved out of SettingsService unchanged, no capability of their own
 */
class SettingsDatabaseStatsTablesTest extends TestCase {

	/**
	 * Read one table through the service's own reader.
	 *
	 * @param string $name The table.
	 *
	 * @return array<int|string, string> The table.
	 */
	private static function table(string $name): array {
		$reader = new ReflectionMethod(SettingsService::class, 'statsTable');

		return $reader->invoke(null, $name);
	}

	public function testTheFileHoldsExactlyTheFiveTables(): void {
		$file = json_decode((string) file_get_contents(__DIR__ . '/../../../lib/Service/settings-database-stats.json'), true, 4, JSON_THROW_ON_ERROR);

		$this->assertSame(['countedTables', 'warnings', 'totals', 'emptyWarnings', 'emptyTotals'], array_keys($file));
	}

	public function testEveryCountedTableIsAnOpenRegisterTableUnderATotalColumn(): void {
		foreach (self::table('countedTables') as $column => $table) {
			$this->assertStringStartsWith('total_', $column);
			$this->assertStringStartsWith('openregister_', $table);
		}

		$this->assertCount(6, self::table('countedTables'));
	}

	public function testEveryReportedTotalReadsAColumnTheQueryProduces(): void {
		$produced = array_merge(array_keys(self::table('countedTables')), ['total_sources', 'total_webhook_logs']);

		foreach (self::table('totals') as $key => $column) {
			$this->assertContains($column, $produced, $key . ' reads a column the counts query does not select.');
		}
	}

	public function testTheEmptyAnswerNamesEveryWarningAndTotalTheFullAnswerHas(): void {
		$this->assertSame([], array_diff(array_keys(self::table('warnings')), self::table('emptyWarnings')));
		$this->assertSame(
			[],
			array_diff(array_merge(['totalObjects', 'totalSize'], array_keys(self::table('totals'))), self::table('emptyTotals'))
		);
		$this->assertSame(array_values(array_unique(self::table('emptyTotals'))), self::table('emptyTotals'));
	}

	public function testTheListsStayLists(): void {
		$this->assertTrue(array_is_list(self::table('emptyWarnings')));
		$this->assertTrue(array_is_list(self::table('emptyTotals')));
		$this->assertFalse(array_is_list(self::table('warnings')));
	}
}
