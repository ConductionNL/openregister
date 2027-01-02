<?php

/**
 * Unit tests for ActionScope and ActionLookupOptions: which audit actions a read takes in, and how many.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\AuditTrail
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\AuditTrail;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Error;
use OCA\OpenRegister\Db\AuditTrail\ActionLookupOptions;
use OCA\OpenRegister\Db\AuditTrail\ActionScope;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\AuditTrail\ActionScope::class)]
#[CoversClass(\OCA\OpenRegister\Db\AuditTrail\ActionLookupOptions::class)]
final class ActionScopeLookupOptionsTest extends TestCase {

	public function testAnEmptyScopeTakesInEveryAction(): void {
		$scope = new ActionScope();

		$this->assertNull($scope->onlyActions, 'null means no allow-list, not an empty one');
		$this->assertSame([], $scope->excludeActions);
	}

	public function testAScopeKeepsItsAllowListAndItsExclusions(): void {
		$scope = new ActionScope(onlyActions: ['create', 'update'], excludeActions: ['read']);

		$this->assertSame(['create', 'update'], $scope->onlyActions);
		$this->assertSame(['read'], $scope->excludeActions);
	}

	public function testAnEmptyAllowListIsKeptApartFromNone(): void {
		$this->assertSame([], (new ActionScope(onlyActions: []))->onlyActions);
	}

	public function testLookupOptionsDefaultToAnyActionAndFiftyEntries(): void {
		$options = new ActionLookupOptions();

		$this->assertSame([], $options->actions);
		$this->assertSame(50, $options->limit);
	}

	public function testLookupOptionsKeepTheActionsAndLimitAsked(): void {
		$options = new ActionLookupOptions(actions: ['delete', 'archival.transfer_approved'], limit: 10);

		$this->assertSame(['delete', 'archival.transfer_approved'], $options->actions);
		$this->assertSame(10, $options->limit);
	}

	public function testAScopeCannotBeWidenedAfterItIsMade(): void {
		$scope = new ActionScope(onlyActions: ['create']);

		$this->expectException(Error::class);
		$this->expectExceptionMessage('readonly');

		$scope->onlyActions = null;
	}
}
