<?php

/**
 * Tests for RevealScope: a provider row's numeric schema and register ids become the scope of a reveal entry,
 * and an id that is missing or not numeric is unknown (null).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Rbac\RevealScope;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Rbac\RevealScope::class)]
final class RevealScopeTest extends TestCase {

	/**
	 * Numeric ids, as int or as string, become ints.
	 *
	 * @return void
	 */
	public function testNumericProviderIdsBecomeTheScope(): void {
		$scope = RevealScope::ofProvider(['schema' => 7, 'register' => '3']);

		$this->assertSame(7, $scope->schemaId);
		$this->assertSame(3, $scope->registerId);
	}//end testNumericProviderIdsBecomeTheScope()

	/**
	 * A slug or a missing id is unknown, never cast to zero.
	 *
	 * @return void
	 */
	public function testANonNumericOrMissingIdIsUnknown(): void {
		$scope = RevealScope::ofProvider(['schema' => 'person-schema']);

		$this->assertNull($scope->schemaId);
		$this->assertNull($scope->registerId);
	}//end testANonNumericOrMissingIdIsUnknown()

	/**
	 * A scope built without ids names neither.
	 *
	 * @return void
	 */
	public function testAnEmptyScopeNamesNeither(): void {
		$scope = new RevealScope();

		$this->assertNull($scope->schemaId);
		$this->assertNull($scope->registerId);
	}//end testAnEmptyScopeNamesNeither()
}//end class
