<?php

/**
 * DbalReadGuards: an absent scope or guard is the default one, absent breakers stay absent.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ObjectSource;

use OCA\OpenRegister\Kernel\Contracts\DependencyBreakerInterface;
use OCA\OpenRegister\Service\Dbal\ReadOnlyQueryGuard;
use OCA\OpenRegister\Service\Dbal\ReadOnlyReadScope;
use OCA\OpenRegister\Service\ObjectSource\DbalReadGuards;
use PHPUnit\Framework\TestCase;

/**
 * The guards the DBAL object source reads through.
 */
class DbalReadGuardsTest extends TestCase {
	public function testNothingGivenIsTheDefaultScopeAndGuardWithoutBreakers(): void {
		$guards = new DbalReadGuards();

		$this->assertInstanceOf(ReadOnlyReadScope::class, $guards->readScope);
		$this->assertInstanceOf(ReadOnlyQueryGuard::class, $guards->queryGuard);
		$this->assertNull($guards->breakers);
	}//end testNothingGivenIsTheDefaultScopeAndGuardWithoutBreakers()

	public function testGivenGuardsAreKept(): void {
		$scope    = new ReadOnlyReadScope();
		$guard    = new ReadOnlyQueryGuard();
		$breakers = $this->createMock(DependencyBreakerInterface::class);
		$guards   = new DbalReadGuards(readScope: $scope, queryGuard: $guard, breakers: $breakers);

		$this->assertSame($scope, $guards->readScope);
		$this->assertSame($guard, $guards->queryGuard);
		$this->assertSame($breakers, $guards->breakers);
	}//end testGivenGuardsAreKept()
}//end class
