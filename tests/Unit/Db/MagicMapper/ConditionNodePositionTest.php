<?php

/**
 * Unit tests for ConditionNodePosition.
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

use OCA\OpenRegister\Db\MagicMapper\ConditionNodePosition;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A node position builds child paths at the same depth and nests one level deeper.
 */
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\ConditionNodePosition::class)]
class ConditionNodePositionTest extends TestCase {
	/**
	 * The root is path `$` at depth 1.
	 *
	 * @return void
	 */
	public function testRootIsDollarAtDepthOne(): void {
		$root = ConditionNodePosition::root();

		self::assertSame('$', $root->path);
		self::assertSame(1, $root->depth);
	}//end testRootIsDollarAtDepthOne()

	/**
	 * A child's path appends its index and keeps the parent's depth.
	 *
	 * @return void
	 */
	public function testChildAtAppendsIndexAndKeepsDepth(): void {
		$child = (new ConditionNodePosition(path: '$.children[2]', depth: 3))->childAt(index: 4);

		self::assertSame('$.children[2].children[4]', $child->path);
		self::assertSame(3, $child->depth);
	}//end testChildAtAppendsIndexAndKeepsDepth()

	/**
	 * Nesting keeps the path and adds one to the depth, without changing the original.
	 *
	 * @return void
	 */
	public function testNestedAddsOneDepthAndKeepsPath(): void {
		$position = new ConditionNodePosition(path: '$.children[0]', depth: 2);
		$nested = $position->nested();

		self::assertSame('$.children[0]', $nested->path);
		self::assertSame(3, $nested->depth);
		self::assertSame(2, $position->depth);
	}//end testNestedAddsOneDepthAndKeepsPath()
}//end class
