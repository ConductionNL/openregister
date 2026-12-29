<?php

/**
 * A preload scope names schemas only when it lists at least one.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Service\Object\ObjectPreloadScope;
use PHPUnit\Framework\TestCase;

final class ObjectPreloadScopeTest extends TestCase {

	public function testNoOrEmptySchemasNameNone(): void {
		$this->assertFalse((new ObjectPreloadScope(registerId: 3))->namesSchemas());
		$this->assertFalse((new ObjectPreloadScope(registerId: 3, schemaIds: []))->namesSchemas());
	}

	public function testListedSchemasAreNamed(): void {
		$scope = new ObjectPreloadScope(registerId: null, schemaIds: [4, 5]);

		$this->assertTrue($scope->namesSchemas());
		$this->assertSame([4, 5], $scope->schemaIds);
		$this->assertNull($scope->registerId);
	}
}
