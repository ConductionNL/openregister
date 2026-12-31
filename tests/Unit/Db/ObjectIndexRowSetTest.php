<?php

/**
 * ObjectIndexRowSet unit tests
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\ObjectIndexRowSet;
use PHPUnit\Framework\TestCase;

/**
 * A row set splits its uuids into chunks, each chunk keeping every id.
 *
 * @spec openspec/changes/object-write-sub-500ms/tasks.md
 */
class ObjectIndexRowSetTest extends TestCase {

	/**
	 * The uuids are cut into chunks of the size asked, as strings and in order; the ids go along whole.
	 *
	 * @return void
	 */
	public function testUuidsAreChunkedAndIdsKept(): void {
		$set    = new ObjectIndexRowSet([3, 4], ['a' => 'u1', 'b' => 'u2', 'c' => 7]);
		$chunks = $set->chunks(2);

		$this->assertCount(2, $chunks);
		$this->assertSame(['u1', 'u2'], $chunks[0]->uuids);
		$this->assertSame(['7'], $chunks[1]->uuids);
		$this->assertSame([3, 4], $chunks[0]->ids);
		$this->assertSame([3, 4], $chunks[1]->ids);
		$this->assertSame(['a' => 'u1', 'b' => 'u2', 'c' => 7], $set->uuids);
	}//end testUuidsAreChunkedAndIdsKept()

	/**
	 * A set without uuids has no chunks.
	 *
	 * @return void
	 */
	public function testNoUuidsGiveNoChunks(): void {
		$this->assertSame([], (new ObjectIndexRowSet([1], []))->chunks(10));
	}//end testNoUuidsGiveNoChunks()
}//end class
