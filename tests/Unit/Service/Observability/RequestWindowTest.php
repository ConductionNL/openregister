<?php

/**
 * Unit tests for RequestWindow: the window between two request metric snapshots.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Observability
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/production-observability/spec.md#requirement-alerting-threshold-configuration
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Observability;

use OCA\OpenRegister\Service\Observability\RequestWindow;
use PHPUnit\Framework\TestCase;

/**
 * The window arithmetic RequestAlertEvaluator judges and stores.
 */
class RequestWindowTest extends TestCase {

	/**
	 * The p95 is interpolated inside its bucket, counts above the largest bound as that bound, and is null without observations.
	 *
	 * @return void
	 */
	public function testPercentileMs(): void {
		$window = new RequestWindow();
		$this->assertNull(actual: $window->percentileMs(buckets: []));
		$this->assertSame(expected: 9.5, actual: $window->percentileMs(buckets: ['10' => 10]));
		$this->assertEqualsWithDelta(expected: 973.68, actual: $window->percentileMs(buckets: ['500' => 5, '1000' => 95]), delta: 0.01);
		$this->assertSame(expected: 10000.0, actual: $window->percentileMs(buckets: ['10' => 1, 'inf' => 99]));
	}//end testPercentileMs()

	/**
	 * The window is the difference of the totals, its length in whole minutes (at least one), and no bucket goes below zero.
	 *
	 * @return void
	 */
	public function testTheWindowIsTheDifferenceOfTwoSnapshots(): void {
		$previous = ['at' => 1000, 'requests' => 10, 'errors' => 2, 'sumMs' => 500, 'buckets' => ['10' => 8, '100' => 5]];
		$current  = ['at' => 1300, 'requests' => 25, 'errors' => 3, 'sumMs' => 800, 'buckets' => ['10' => 12, '100' => 4]];

		$this->assertSame(
			expected: ['minutes' => 5, 'requests' => 15, 'errors' => 1, 'sumMs' => 300, 'buckets' => ['10' => 4, '100' => 0]],
			actual: (new RequestWindow())->between(previous: $previous, current: $current)
		);

		$soon = ['at' => 1010] + $current;
		$this->assertSame(expected: 1, actual: (new RequestWindow())->between(previous: $previous, current: $soon)['minutes']);
	}//end testTheWindowIsTheDifferenceOfTwoSnapshots()

	/**
	 * Without a previous snapshot, or when a total went down (retention removed rows), there is no window.
	 *
	 * @return void
	 */
	public function testNoWindowWithoutAUsablePreviousSnapshot(): void {
		$current = ['at' => 1300, 'requests' => 25, 'errors' => 3, 'sumMs' => 800, 'buckets' => []];
		$window  = new RequestWindow();
		$empty   = ['sumMs' => 0, 'buckets' => []];

		$this->assertNull(actual: $window->between(previous: ['at' => null, 'requests' => 0, 'errors' => 0] + $empty, current: $current));
		$this->assertNull(actual: $window->between(previous: ['at' => 1000, 'requests' => 30, 'errors' => 0] + $empty, current: $current));
		$this->assertNull(actual: $window->between(previous: ['at' => 1000, 'requests' => 0, 'errors' => 4] + $empty, current: $current));
	}//end testNoWindowWithoutAUsablePreviousSnapshot()

	/**
	 * The stored summary carries the average over the timed requests, null without any, and is null without a window.
	 *
	 * @return void
	 */
	public function testTheSummaryAveragesTheTimedRequests(): void {
		$window = new RequestWindow();

		$this->assertNull(actual: $window->summary(window: null));
		$this->assertSame(
			expected: ['minutes' => 2, 'requests' => 4, 'errors' => 1, 'averageMs' => 33],
			actual: $window->summary(window: ['minutes' => 2, 'requests' => 4, 'errors' => 1, 'sumMs' => 100, 'buckets' => ['10' => 1, '100' => 2]])
		);
		$this->assertSame(
			expected: ['minutes' => 1, 'requests' => 3, 'errors' => 0, 'averageMs' => null],
			actual: $window->summary(window: ['minutes' => 1, 'requests' => 3, 'errors' => 0, 'sumMs' => 0, 'buckets' => []])
		);
	}//end testTheSummaryAveragesTheTimedRequests()
}//end class
