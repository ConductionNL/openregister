<?php

/**
 * Tests for AdminGroupAuthorization.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/saas-multi-tenant/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Organisation;

use OCA\OpenRegister\Service\Organisation\AdminGroupAuthorization;
use PHPUnit\Framework\TestCase;

/**
 * The admin group reaches every group list of an authorization, once.
 */
class AdminGroupAuthorizationTest extends TestCase {

	/**
	 * A CRUD list without the admin group gets it appended, and a list that has it is left alone.
	 *
	 * @return void
	 */
	public function testTheAdminGroupIsAddedToEveryCrudListOnce(): void {
		$result = (new AdminGroupAuthorization())->everywhere(
			authorization: ['schema' => ['read' => ['users'], 'update' => ['admin', 'users']]]
		);

		self::assertSame(expected: ['users', 'admin'], actual: $result['schema']['read']);
		self::assertSame(expected: ['admin', 'users'], actual: $result['schema']['update']);
	}//end testTheAdminGroupIsAddedToEveryCrudListOnce()

	/**
	 * Entries that are not group lists are left as they are.
	 *
	 * @return void
	 */
	public function testAnEntryThatIsNotAGroupListIsLeftAlone(): void {
		$result = (new AdminGroupAuthorization())->everywhere(
			authorization: ['object' => 'admin', 'schema' => ['read' => ['users']]]
		);

		self::assertSame(expected: 'admin', actual: $result['object']);
		self::assertSame(expected: ['users', 'admin'], actual: $result['schema']['read']);
	}//end testAnEntryThatIsNotAGroupListIsLeftAlone()

	/**
	 * The admin group is found in any one list, and not in a list that is not an array.
	 *
	 * @return void
	 */
	public function testHoldsAdminGroupFindsItInAnyList(): void {
		$guard = new AdminGroupAuthorization();

		self::assertTrue($guard->holdsAdminGroup(authorization: ['schema' => ['read' => ['users'], 'update' => ['admin']]]));
		self::assertFalse($guard->holdsAdminGroup(authorization: ['schema' => ['read' => ['users']], 'object' => 'admin']));
		self::assertFalse($guard->holdsAdminGroup(authorization: []));
	}//end testHoldsAdminGroupFindsItInAnyList()
}//end class
