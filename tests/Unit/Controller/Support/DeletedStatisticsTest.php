<?php

/**
 * DeletedStatistics: the trash bin's statistics block and top deleters.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec exclude Unit test of the trash bin statistics (plumbing).
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use DateTimeImmutable;
use OCA\OpenRegister\Controller\Support\DeletedControllerServices;
use OCA\OpenRegister\Controller\Support\DeletedStatistics;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Tests for DeletedStatistics (the parts that need no store).
 */
class DeletedStatisticsTest extends TestCase {

	/**
	 * Statistics over an unused services bundle.
	 *
	 * @return DeletedStatistics
	 */
	private function statistics(): DeletedStatistics {
		$services = (new ReflectionClass(DeletedControllerServices::class))->newInstanceWithoutConstructor();
		return new DeletedStatistics(services: $services);
	}

	/**
	 * The counts map onto the response keys, with the oldest age in whole days.
	 *
	 * @return void
	 */
	public function testStatisticsData(): void {
		$data = $this->statistics()->statisticsData(
			[
				'total' => 12,
				'since' => ['today' => 2, 'week' => 5],
				'oldest' => new DateTimeImmutable('-3 days -2 hours'),
			]
		);
		$this->assertSame(['totalDeleted' => 12, 'deletedToday' => 2, 'deletedThisWeek' => 5, 'oldestDays' => 3], $data);
	}

	/**
	 * An empty trash bin has no oldest object: zero days.
	 *
	 * @return void
	 */
	public function testStatisticsDataWithoutAnOldestObject(): void {
		$data = $this->statistics()->statisticsData(['total' => 0, 'since' => ['today' => 0, 'week' => 0], 'oldest' => null]);
		$this->assertSame(0, $data['oldestDays']);
	}

	/**
	 * Deleters rank by count, highest first, ties by user id.
	 *
	 * @return void
	 */
	public function testRankDeletersOrdersByCountThenName(): void {
		$ranked = $this->statistics()->rankDeleters(['carol' => 2, 'bob' => 5, 'alice' => 2, 123 => 1]);
		$this->assertSame(
			[
				['user' => 'bob', 'count' => 5],
				['user' => 'alice', 'count' => 2],
				['user' => 'carol', 'count' => 2],
				['user' => '123', 'count' => 1],
			],
			$ranked
		);
	}

	/**
	 * Only the top ten deleters are kept.
	 *
	 * @return void
	 */
	public function testRankDeletersKeepsTheTopTen(): void {
		$byDeleter = [];
		for ($i = 1; $i <= 12; $i++) {
			$byDeleter['user' . str_pad((string) $i, 2, '0', STR_PAD_LEFT)] = $i;
		}
		$ranked = $this->statistics()->rankDeleters($byDeleter);
		$this->assertCount(10, $ranked);
		$this->assertSame(['user' => 'user12', 'count' => 12], $ranked[0]);
		$this->assertSame(['user' => 'user03', 'count' => 3], $ranked[9]);
	}
}
