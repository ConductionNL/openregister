<?php

/**
 * Tests for ObjectAccess.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Objects;

use OCA\OpenRegister\Kernel\Contracts\Objects\ObjectAccess;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ObjectAccess::class)]
final class ObjectAccessTest extends TestCase {

	/**
	 * Each flag pair with the access it stands for.
	 *
	 * @return array<string, array{0: bool, 1: bool, 2: ObjectAccess}>
	 */
	public static function pairs(): array {
		return [
			'both'           => [true, true, ObjectAccess::Scoped],
			'only rbac'      => [true, false, ObjectAccess::RbacOnly],
			'only tenancy'   => [false, true, ObjectAccess::TenancyOnly],
			'neither'        => [false, false, ObjectAccess::Unscoped],
		];
	}//end pairs()

	/**
	 * A flag pair becomes its access, and the access gives the same pair back.
	 *
	 * @param bool         $rbac         Whether role-based access applies.
	 * @param bool         $multitenancy Whether organisation scoping applies.
	 * @param ObjectAccess $access       The access the pair stands for.
	 *
	 * @return void
	 */
	#[DataProvider('pairs')]
	public function testAFlagPairRoundTrips(bool $rbac, bool $multitenancy, ObjectAccess $access): void {
		$this->assertSame($access, ObjectAccess::fromFlags(rbac: $rbac, multitenancy: $multitenancy));
		$this->assertSame($rbac, $access->checksRbac());
		$this->assertSame($multitenancy, $access->scopesTenancy());
	}//end testAFlagPairRoundTrips()
}//end class
