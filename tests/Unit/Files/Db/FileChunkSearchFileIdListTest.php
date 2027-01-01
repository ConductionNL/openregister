<?php

/**
 * FileChunkSearch::fileIdList keeps unique positive ids, integers or digit strings, in order.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Db;

use OCA\OpenRegister\Files\Db\FileChunkSearch;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Files\Db\FileChunkSearch::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class FileChunkSearchFileIdListTest extends TestCase {

	/**
	 * Positive integers and digit strings are kept once, in the given order; anything else is dropped.
	 *
	 * @return void
	 */
	public function testOnlyUniquePositiveIdsAreKept(): void {
		$given = [7, '3', 7, '03', 0, -2, '0', 'x1', '4.5', 4.0, null, true, ['1'], '12'];
		self::assertSame([7, 3, 12], FileChunkSearch::fileIdList($given));
	}//end testOnlyUniquePositiveIdsAreKept()

	/**
	 * No ids give an empty list.
	 *
	 * @return void
	 */
	public function testNoIdsGiveAnEmptyList(): void {
		self::assertSame([], FileChunkSearch::fileIdList([]));
		self::assertSame([], FileChunkSearch::fileIdList(['', 'abc', 0]));
	}//end testNoIdsGiveAnEmptyList()
}//end class
