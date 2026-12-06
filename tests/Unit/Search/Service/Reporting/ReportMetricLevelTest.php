<?php

/**
 * A report metric's declared thresholds and the level a value reaches.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Reporting\ReportMetricLevel;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for ReportMetricLevel.
 */
class ReportMetricLevelTest extends TestCase {

	/**
	 * No thresholds means none.
	 *
	 * @return void
	 */
	public function testNoThresholdsMeansNone(): void {
		$this->assertSame(expected: [], actual: ReportMetricLevel::thresholds(thresholds: null));
		$this->assertSame(expected: [], actual: ReportMetricLevel::thresholds(thresholds: []));
	}//end testNoThresholdsMeansNone()

	/**
	 * Thresholds are trimmed, their minimum read as a number, and sorted highest first with the floor last.
	 *
	 * @return void
	 */
	public function testThresholdsAreSortedHighestFirst(): void {
		$thresholds = ReportMetricLevel::thresholds(
			thresholds: [
				['level' => ' laag '],
				['level' => 'hoog', 'min' => '80'],
				['level' => 'midden', 'min' => 40],
			]
		);

		$this->assertSame(
			expected: [['level' => 'hoog', 'min' => 80.0], ['level' => 'midden', 'min' => 40.0], ['level' => 'laag', 'min' => null]],
			actual: $thresholds
		);
	}//end testThresholdsAreSortedHighestFirst()

	/**
	 * Malformed thresholds are refused.
	 *
	 * @param mixed  $thresholds The declared thresholds.
	 * @param string $message    The refusal.
	 *
	 * @return void
	 */
	#[DataProvider('malformed')]
	public function testMalformedThresholdsAreRefused(mixed $thresholds, string $message): void {
		$this->expectException(exception: InvalidArgumentException::class);
		$this->expectExceptionMessage(message: $message);

		ReportMetricLevel::thresholds(thresholds: $thresholds);
	}//end testMalformedThresholdsAreRefused()

	/**
	 * The malformed declarations.
	 *
	 * @return array<string, array{0: mixed, 1: string}>
	 */
	public static function malformed(): array {
		$list  = '`thresholds` MUST be a list of {min?, level}';
		$level = 'Every threshold MUST name a `level`';

		return [
			'a string' => ['hoog', $list],
			'a map' => [['hoog' => ['min' => 80]], $list],
			'an entry that is not an object' => [['hoog'], $level],
			'an entry without level' => [[['min' => 80]], $level],
			'a blank level' => [[['level' => ' ', 'min' => 80]], $level],
			'a minimum that is not a number' => [[['level' => 'hoog', 'min' => 'veel']], 'Threshold "hoog" has a `min` that is not a number'],
		];
	}//end malformed()

	/**
	 * A value reaches the highest level whose minimum it meets, the floor otherwise, and none without a floor.
	 *
	 * @return void
	 */
	public function testAValueReachesTheHighestLevelItMeets(): void {
		$withFloor = ReportMetricLevel::thresholds(thresholds: [['level' => 'laag'], ['level' => 'hoog', 'min' => 80], ['level' => 'midden', 'min' => 40]]);

		$this->assertSame(expected: 'hoog', actual: ReportMetricLevel::levelOf(value: 80.0, thresholds: $withFloor));
		$this->assertSame(expected: 'midden', actual: ReportMetricLevel::levelOf(value: 79.9, thresholds: $withFloor));
		$this->assertSame(expected: 'laag', actual: ReportMetricLevel::levelOf(value: -5.0, thresholds: $withFloor));
		$this->assertNull(actual: ReportMetricLevel::levelOf(value: null, thresholds: $withFloor));

		$withoutFloor = ReportMetricLevel::thresholds(thresholds: [['level' => 'hoog', 'min' => 80]]);
		$this->assertNull(actual: ReportMetricLevel::levelOf(value: 10.0, thresholds: $withoutFloor));
		$this->assertNull(actual: ReportMetricLevel::levelOf(value: 10.0, thresholds: []));
	}//end testAValueReachesTheHighestLevelItMeets()
}//end class
