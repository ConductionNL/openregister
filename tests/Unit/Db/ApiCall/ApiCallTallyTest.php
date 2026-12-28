<?php

/**
 * ApiCallTally: the calls one count adds never drop below one, and keep their moment.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\ApiCall
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\ApiCall;

use DateTime;
use OCA\OpenRegister\Db\ApiCall\ApiCallTally;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The tally a count of the API caller record adds.
 */
#[CoversClass(ApiCallTally::class)]
final class ApiCallTallyTest extends TestCase {

	/**
	 * Requested calls and the calls the tally counts.
	 *
	 * @return array<string, array{0: int, 1: int}>
	 */
	public static function callCounts(): array {
		return [
			'several'  => [7, 7],
			'one'      => [1, 1],
			'zero'     => [0, 1],
			'negative' => [-3, 1],
		];
	}//end callCounts()

	/**
	 * A tally counts the calls asked for, and at least the one call that asked.
	 *
	 * @param int $asked    The calls asked for.
	 * @param int $expected The calls the tally counts.
	 *
	 * @return void
	 */
	#[DataProvider('callCounts')]
	public function testTheTallyCountsAtLeastOneCall(int $asked, int $expected): void {
		$moment = new DateTime('2026-03-04 05:06:07');
		$tally  = new ApiCallTally(moment: $moment, calls: $asked);

		$this->assertSame($expected, $tally->calls);
		$this->assertSame($moment, $tally->moment);
	}//end testTheTallyCountsAtLeastOneCall()

	/**
	 * Without a number of calls the tally counts one.
	 *
	 * @return void
	 */
	public function testATallyWithoutCallsCountsOne(): void {
		$this->assertSame(1, (new ApiCallTally(moment: new DateTime()))->calls);
	}//end testATallyWithoutCallsCountsOne()
}//end class
