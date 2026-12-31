<?php

/**
 * How many rows of a bulk save no status accounts for.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Dto
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Dto;

use OCA\OpenRegister\Dto\BulkRowCount;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Rows asked for, minus rows accounted for, minus rows rejected.
 */
#[CoversClass(\OCA\OpenRegister\Dto\BulkRowCount::class)]
final class BulkRowCountTest extends TestCase {
	/**
	 * Every row accounted for or rejected leaves none unaccounted.
	 *
	 * @return void
	 */
	public function testNothingIsUnaccountedWhenEveryRowIsAccountedFor(): void {
		self::assertSame(0, (new BulkRowCount(requested: 10, accounted: 10))->unaccounted(rejected: 0));
		self::assertSame(0, (new BulkRowCount(requested: 10, accounted: 7))->unaccounted(rejected: 3));
	}//end testNothingIsUnaccountedWhenEveryRowIsAccountedFor()

	/**
	 * Rows neither accounted for nor rejected are the unaccounted ones.
	 *
	 * @return void
	 */
	public function testMissingRowsAreCounted(): void {
		self::assertSame(4, (new BulkRowCount(requested: 10, accounted: 6))->unaccounted(rejected: 0));
		self::assertSame(2, (new BulkRowCount(requested: 10, accounted: 6))->unaccounted(rejected: 2));
	}//end testMissingRowsAreCounted()

	/**
	 * More rows accounted for than requested never gives a negative count.
	 *
	 * @return void
	 */
	public function testTheCountNeverGoesNegative(): void {
		self::assertSame(0, (new BulkRowCount(requested: 5, accounted: 8))->unaccounted(rejected: 0));
		self::assertSame(0, (new BulkRowCount(requested: 5, accounted: 5))->unaccounted(rejected: 2));
	}//end testTheCountNeverGoesNegative()
}//end class
