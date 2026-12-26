<?php

/**
 * Unit test for the reports of a cache clear.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Settings
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Settings;

use OCA\OpenRegister\Service\Settings\CacheClearReports;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A clear report says how many entries went, with the statistics before and after; missing
 * statistics count as zero.
 */
#[CoversClass(CacheClearReports::class)]
class CacheClearReportsTest extends TestCase {

	/**
	 * The names report counts the cleared names and keeps only the name statistics.
	 *
	 * @return void
	 */
	public function testNamesClearedCountsTheDifference(): void {
		$report = (new CacheClearReports())->namesCleared(
			before: ['name_cache_size' => 40, 'name_hits' => 7, 'name_misses' => 2, 'other' => 1],
			after: ['name_cache_size' => 5]
		);

		$this->assertSame(
			[
				'service' => 'names',
				'cleared' => 35,
				'before'  => ['name_cache_size' => 40, 'name_hits' => 7, 'name_misses' => 2],
				'after'   => ['name_cache_size' => 5, 'name_hits' => 0, 'name_misses' => 0],
				'success' => true,
			],
			$report
		);
	}//end testNamesClearedCountsTheDifference()

	/**
	 * The warmup statistics keep the cache size and the warmup count, zero when missing.
	 *
	 * @return void
	 */
	public function testNameWarmupStats(): void {
		$reports = new CacheClearReports();

		$this->assertSame(['name_cache_size' => 12, 'name_warmups' => 3], $reports->nameWarmupStats(stats: ['name_cache_size' => 12, 'name_warmups' => 3, 'name_hits' => 9]));
		$this->assertSame(['name_cache_size' => 0, 'name_warmups' => 0], $reports->nameWarmupStats(stats: []));
	}//end testNameWarmupStats()

	/**
	 * The schema report counts the cleared entries and keeps the full statistics.
	 *
	 * @return void
	 */
	public function testSchemaClearReport(): void {
		$before = ['entries' => 10, 'memory' => 2048];
		$after = ['memory' => 0];

		$this->assertSame(
			['service' => 'schema', 'cleared' => 10, 'before' => $before, 'after' => $after, 'success' => true],
			(new CacheClearReports())->schemaClearReport(beforeStats: $before, afterStats: $after)
		);
	}//end testSchemaClearReport()
}//end class
