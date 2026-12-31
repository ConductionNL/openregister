<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for methods no test named: DashboardScope (containment and
 * the register and log filters of an open or narrowed scope) and
 * TextSplitPass (pieces joined up to the chunk size; a closed chunk carries
 * its overlap into the next with the offset moved back; chunks shorter than
 * the minimum are dropped while their offset still counts; split pieces
 * placed at the running offset).
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Files\Service\TextSplitPass;
use OCA\OpenRegister\Search\Service\DashboardScope;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Search\Service\DashboardScope::class)]
#[CoversClass(\OCA\OpenRegister\Files\Service\TextSplitPass::class)]
final class ScopeAndSplitObjectsTest extends TestCase {

	public function testAnOpenScopeContainsEverything(): void {
		$scope = new DashboardScope();

		$this->assertTrue($scope->contains(1, 2));
		$this->assertSame([], $scope->registerFilters());
		$this->assertSame([], $scope->logFilters());
	}

	public function testANarrowedScope(): void {
		$scope = new DashboardScope(3, 7);

		$this->assertTrue($scope->contains(3, 7));
		$this->assertFalse($scope->contains(3, 8));
		$this->assertFalse($scope->contains(4, 7));
		$this->assertSame(['id' => 3], $scope->registerFilters());
		$this->assertSame(['register' => 3, 'schema' => 7], $scope->logFilters());

		$schemaOnly = new DashboardScope(null, 7);
		$this->assertTrue($schemaOnly->contains(99, 7));
		$this->assertSame([], $schemaOnly->registerFilters());
		$this->assertSame(['schema' => 7], $schemaOnly->logFilters());
	}

	public function testPiecesJoinUpToTheChunkSize(): void {
		$pass = new TextSplitPass(' ', 250, 0);
		$a = str_repeat('a', 120);
		$b = str_repeat('b', 120);

		$this->assertFalse($pass->hasCurrent());
		$this->assertTrue($pass->append($a));
		$this->assertTrue($pass->hasCurrent());
		$this->assertTrue($pass->append($b));
		$this->assertFalse($pass->append(str_repeat('c', 20)));
		$this->assertSame([['text' => $a.' '.$b, 'start_offset' => 0, 'end_offset' => 241]], array_values($pass->chunks()));
	}

	public function testAClosedChunkCarriesItsOverlap(): void {
		$pass = new TextSplitPass(' ', 1000, 10);
		$first = str_repeat('x', 140).'0123456789';
		$second = str_repeat('y', 150);

		$pass->append($first);
		$pass->closeWith($second);
		$chunks = array_values($pass->chunks());

		$this->assertSame(['text' => $first, 'start_offset' => 0, 'end_offset' => 150], $chunks[0]);
		$this->assertSame('0123456789 '.$second, $chunks[1]['text']);
		$this->assertSame(140, $chunks[1]['start_offset']);
	}

	public function testAShortChunkIsDroppedButItsOffsetCounts(): void {
		$pass = new TextSplitPass(' ', 1000, 0);
		$long = str_repeat('z', 120);

		$pass->append('short');
		$pass->closeWith($long);

		$this->assertSame([['text' => $long, 'start_offset' => 5, 'end_offset' => 125]], array_values($pass->chunks()));
	}

	public function testSplitPiecesArePlacedAtTheRunningOffset(): void {
		$pass = new TextSplitPass(' ', 1000, 0);
		$pass->addSplitPiece(str_repeat('p', 300), [
			['text' => 'first part', 'start_offset' => 0, 'end_offset' => 150],
			['text' => '   ', 'start_offset' => 150, 'end_offset' => 300],
		]);
		$pass->addSplitPiece('second', [['text' => 'second part', 'start_offset' => 2, 'end_offset' => 6]]);

		$this->assertSame(
			[
				['text' => 'first part', 'start_offset' => 0, 'end_offset' => 150],
				['text' => 'second part', 'start_offset' => 302, 'end_offset' => 306],
			],
			array_values($pass->chunks())
		);
	}
}
