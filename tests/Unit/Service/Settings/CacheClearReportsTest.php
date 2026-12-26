<?php

declare(strict_types=1);

/**
 * CacheClearReports Unit Tests.
 *
 * The result arrays of the names-cache and schema-cache clears and of the names-cache warm-up,
 * with missing statistics counted as zero.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-3
 */

namespace OCA\OpenRegister\Tests\Unit\Service\Settings;

use OCA\OpenRegister\Service\Settings\CacheClearReports;
use PHPUnit\Framework\TestCase;

/**
 * Tests for CacheClearReports.
 */
class CacheClearReportsTest extends TestCase {

	/**
	 * A names clear reports how many names went and only the name statistics either side.
	 *
	 * @return void
	 */
	public function testNamesCleared(): void {
		$report = (new CacheClearReports())->namesCleared(
			['name_cache_size' => 40, 'name_hits' => 7, 'name_misses' => 3, 'object_hits' => 99],
			['name_cache_size' => 5]
		);

		$this->assertSame(
			[
				'service' => 'names',
				'cleared' => 35,
				'before'  => ['name_cache_size' => 40, 'name_hits' => 7, 'name_misses' => 3],
				'after'   => ['name_cache_size' => 5, 'name_hits' => 0, 'name_misses' => 0],
				'success' => true,
			],
			$report
		);
	}//end testNamesCleared()

	/**
	 * Without statistics nothing is counted as cleared.
	 *
	 * @return void
	 */
	public function testNamesClearedWithoutStatistics(): void {
		$report = (new CacheClearReports())->namesCleared([], []);

		$this->assertSame(0, $report['cleared']);
		$this->assertTrue($report['success']);
	}//end testNamesClearedWithoutStatistics()

	/**
	 * The warm-up statistics are the names-cache size and warm-up count, zero when missing.
	 *
	 * @return void
	 */
	public function testNameWarmupStats(): void {
		$reports = new CacheClearReports();

		$this->assertSame(
			['name_cache_size' => 12, 'name_warmups' => 2],
			$reports->nameWarmupStats(['name_cache_size' => 12, 'name_warmups' => 2, 'name_hits' => 4])
		);
		$this->assertSame(['name_cache_size' => 0, 'name_warmups' => 0], $reports->nameWarmupStats([]));
	}//end testNameWarmupStats()

	/**
	 * A schema clear counts the entries that went and carries both statistics unchanged.
	 *
	 * @return void
	 */
	public function testSchemaClearReport(): void {
		$before = ['entries' => 9, 'hits' => 20];
		$after  = ['entries' => 2, 'hits' => 20];

		$this->assertSame(
			[
				'service' => 'schema',
				'cleared' => 7,
				'before'  => $before,
				'after'   => $after,
				'success' => true,
			],
			(new CacheClearReports())->schemaClearReport($before, $after)
		);
	}//end testSchemaClearReport()
}//end class
