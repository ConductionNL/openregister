<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * TablesReadScope: a read of a Tables table reads the table itself until a
 * view is chosen, then the view; the page is unset until one is given; and
 * choosing a view or page returns a copy, leaving the original alone.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ObjectSource;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\ObjectSource\TablesReadScope;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\ObjectSource\TablesReadScope::class)]
final class TablesReadScopeTest extends TestCase {

	public function testWithoutAViewTheTableItselfIsReadWithoutAPage(): void {
		$scope = new TablesReadScope(tableId: 5, userId: 'alice');

		$this->assertFalse($scope->isView());
		$this->assertSame(5, $scope->sourceId());
		$this->assertSame('alice', $scope->userId);
		$this->assertNull($scope->limit());
		$this->assertNull($scope->offset());
	}

	public function testAChosenViewIsReadInsteadOfTheTable(): void {
		$scope = (new TablesReadScope(tableId: 5, userId: 'alice'))->withView(viewId: 9);

		$this->assertTrue($scope->isView());
		$this->assertSame(9, $scope->sourceId());
		$this->assertSame(5, $scope->tableId);
	}

	public function testViewZeroMeansTheTable(): void {
		$scope = (new TablesReadScope(tableId: 5, userId: 'alice'))->withView(viewId: 0);

		$this->assertFalse($scope->isView());
		$this->assertSame(5, $scope->sourceId());
	}

	public function testAPageIsKeptAndTheViewSurvivesIt(): void {
		$scope = (new TablesReadScope(tableId: 5, userId: 'alice'))->withView(viewId: 9)->withPage(limit: 10, offset: 20);

		$this->assertSame(10, $scope->limit());
		$this->assertSame(20, $scope->offset());
		$this->assertSame(9, $scope->sourceId());
	}

	public function testChoosingAViewOrPageLeavesTheOriginalAlone(): void {
		$scope = new TablesReadScope(tableId: 5, userId: 'alice');

		$viewed = $scope->withView(viewId: 9);
		$paged  = $scope->withPage(limit: 10, offset: 0);

		$this->assertNotSame($scope, $viewed);
		$this->assertNotSame($scope, $paged);
		$this->assertFalse($scope->isView());
		$this->assertNull($scope->limit());
		$this->assertFalse($paged->isView());
	}
}
