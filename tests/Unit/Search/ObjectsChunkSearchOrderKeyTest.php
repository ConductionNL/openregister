<?php

/**
 * The key ObjectsChunkSearch orders merged rows by: relevance, then id, read from `@self` first.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search;

use OCA\OpenRegister\Search\ObjectsChunkSearch;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Characterisation of ObjectsChunkSearch::orderKey() for row arrays.
 */
class ObjectsChunkSearchOrderKeyTest extends TestCase {

	/**
	 * The order key of a row.
	 *
	 * @param mixed $row The row.
	 *
	 * @return array{0: float, 1: string} The key.
	 */
	private function keyOf(mixed $row): array {
		$reflection = new ReflectionClass(ObjectsChunkSearch::class);

		return $reflection->getMethod('orderKey')->invoke($reflection->newInstanceWithoutConstructor(), $row);
	}//end keyOf()

	/**
	 * Something that is not a row has the lowest key.
	 *
	 * @return void
	 */
	public function testANonRowHasTheLowestKey(): void {
		self::assertSame([0.0, ''], $this->keyOf('text'));
	}//end testANonRowHasTheLowestKey()

	/**
	 * The `@self` block wins over the top-level keys, and the id wins over the uuid.
	 *
	 * @return void
	 */
	public function testSelfWinsOverTheTopLevelKeys(): void {
		self::assertSame(
			[0.75, 'self-id'],
			$this->keyOf(['@self' => ['relevance' => 0.75, 'id' => 'self-id', 'uuid' => 'self-uuid'], 'relevance' => 0.1, 'id' => 'top'])
		);
		self::assertSame([0.5, 'top'], $this->keyOf(['relevance' => 0.5, 'id' => 'top']));
		self::assertSame([0.0, 'only-uuid'], $this->keyOf(['@self' => ['uuid' => 'only-uuid']]));
	}//end testSelfWinsOverTheTopLevelKeys()

	/**
	 * A `@self` that is not an array is ignored.
	 *
	 * @return void
	 */
	public function testAMalformedSelfIsIgnored(): void {
		self::assertSame([2.0, 'x'], $this->keyOf(['@self' => 'oops', 'relevance' => 2, 'id' => 'x']));
	}//end testAMalformedSelfIsIgnored()
}//end class
