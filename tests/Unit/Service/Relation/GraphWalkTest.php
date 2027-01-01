<?php

/**
 * Tests for the edge and visit bookkeeping of a relation graph walk.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Relation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Relation;

use OCA\OpenRegister\Service\Relation\GraphWalk;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(GraphWalk::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class GraphWalkTest extends TestCase {

	public function testAnEdgeIsRecordedOnceAndListedInOrder(): void {
		$walk   = new GraphWalk();
		$first  = ['from' => 'a', 'to' => 'b', 'label' => 'owner', 'direction' => 'outgoing'];
		$second = ['from' => 'a', 'to' => 'c', 'direction' => 'outgoing'];

		self::assertTrue($walk->recordEdge(edge: $first));
		self::assertTrue($walk->recordEdge(edge: $second));
		self::assertFalse($walk->recordEdge(edge: $first));
		self::assertSame([$first, $second], $walk->edges);
		self::assertSame(['a|b|owner|outgoing' => true, 'a|c||outgoing' => true], $walk->seenEdges);
	}//end testAnEdgeIsRecordedOnceAndListedInOrder()

	public function testTheSameEndsWithAnotherLabelOrDirectionAreAnotherEdge(): void {
		$walk = new GraphWalk();

		self::assertTrue($walk->recordEdge(edge: ['from' => 'a', 'to' => 'b', 'label' => 'owner', 'direction' => 'outgoing']));
		self::assertTrue($walk->recordEdge(edge: ['from' => 'a', 'to' => 'b', 'label' => 'author', 'direction' => 'outgoing']));
		self::assertTrue($walk->recordEdge(edge: ['from' => 'a', 'to' => 'b', 'label' => 'owner', 'direction' => 'incoming']));
		self::assertCount(3, $walk->edges);
	}//end testTheSameEndsWithAnotherLabelOrDirectionAreAnotherEdge()

	public function testOnlyANonEmptyEndNotVisitedYetIsUnvisited(): void {
		$walk          = new GraphWalk();
		$walk->visited = ['a' => true];

		self::assertTrue($walk->isUnvisited(other: 'b'));
		self::assertFalse($walk->isUnvisited(other: 'a'));
		self::assertFalse($walk->isUnvisited(other: ''));
	}//end testOnlyANonEmptyEndNotVisitedYetIsUnvisited()
}//end class
