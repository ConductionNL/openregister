<?php

/**
 * Unit tests for MagicBulkBatch.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\MagicBulkBatch;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A bulk batch hands back the table and the clock it was built with.
 */
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\MagicBulkBatch::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\RegisterSchema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
class MagicBulkBatchTest extends TestCase {
	/**
	 * The table and the clock come back as given.
	 *
	 * @return void
	 */
	public function testCarriesTheTableAndTheClock(): void {
		$table = new RegisterSchema(register: new Register(), schema: new Schema());

		$batch = new MagicBulkBatch(table: $table, now: '2026-12-28 06:00:00');

		self::assertSame($table, $batch->table);
		self::assertSame('2026-12-28 06:00:00', $batch->now);
	}//end testCarriesTheTableAndTheClock()
}//end class
