<?php

/**
 * Direct test of stored datetimes put back in the form a save accepts.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Merge
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Merge;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Merge\MergeService;
use OCA\OpenRegister\Service\Merge\RoundTripDates;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins RoundTripDates::normalise and that MergeService::normaliseRoundTripDates delegates.
 */
#[CoversClass(\OCA\OpenRegister\Service\Merge\RoundTripDates::class)]
#[CoversClass(\OCA\OpenRegister\Service\Merge\MergeService::class)]
final class RoundTripDatesTest extends TestCase {

	/**
	 * A stored `Y-m-d H:i:s` becomes ISO 8601 UTC at any depth; other values are left alone.
	 *
	 * @return void
	 */
	public function testNormalisesStoredDatetimesOnly(): void {
		$data = [
			'created' => '2026-12-05 09:30:15',
			'nested' => ['when' => '2026-01-02 03:04:05', 'list' => ['2026-01-02 03:04:05', 'x']],
			'iso' => '2026-12-05T09:30:15+00:00',
			'date' => '2026-12-05',
			'trailing' => "2026-12-05 09:30:15\n",
			'number' => 7,
			'none' => null,
		];

		$this->assertSame(
			[
				'created' => '2026-12-05T09:30:15+00:00',
				'nested' => ['when' => '2026-01-02T03:04:05+00:00', 'list' => ['2026-01-02T03:04:05+00:00', 'x']],
				'iso' => '2026-12-05T09:30:15+00:00',
				'date' => '2026-12-05',
				'trailing' => "2026-12-05 09:30:15\n",
				'number' => 7,
				'none' => null,
			],
			RoundTripDates::normalise(data: $data)
		);
		$this->assertSame([], RoundTripDates::normalise(data: []));
	}//end testNormalisesStoredDatetimesOnly()

	/**
	 * MergeService::normaliseRoundTripDates delegates, so old callers get the same data.
	 *
	 * @return void
	 */
	public function testMergeServiceAnswersTheSame(): void {
		$data = ['a' => ['b' => '2026-12-05 09:30:15']];

		$this->assertSame(RoundTripDates::normalise(data: $data), MergeService::normaliseRoundTripDates(data: $data));
	}//end testMergeServiceAnswersTheSame()
}//end class
