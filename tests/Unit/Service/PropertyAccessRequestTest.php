<?php

/**
 * Unit tests for the property access request.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Service\PropertyAccessRequest;
use PHPUnit\Framework\TestCase;

/**
 * PropertyAccessRequestTest.
 */
class PropertyAccessRequestTest extends TestCase {


	/**
	 * The object and create flag are kept as given.
	 *
	 * @return void
	 */
	public function testKeepsObjectAndCreateFlag(): void {
		$request = new PropertyAccessRequest(object: ['a' => 1], isCreate: true);

		self::assertSame(['a' => 1], $request->object);
		self::assertTrue($request->isCreate);
		self::assertFalse((new PropertyAccessRequest(object: []))->isCreate);
	}//end testKeepsObjectAndCreateFlag()


	/**
	 * Naming the user returns a new request and leaves the original anonymous.
	 *
	 * @return void
	 */
	public function testWithUserReturnsACopy(): void {
		$anonymous = new PropertyAccessRequest(object: []);
		$named     = $anonymous->withUser(userId: 'alice', userGroups: ['staff']);

		self::assertNotSame($anonymous, $named);
		self::assertFalse($anonymous->qualifiesFor('authenticated'));
		self::assertTrue($named->qualifiesFor('authenticated'));
	}//end testWithUserReturnsACopy()


	/**
	 * The public group always qualifies, also without a user.
	 *
	 * @return void
	 */
	public function testPublicAlwaysQualifies(): void {
		self::assertTrue((new PropertyAccessRequest(object: []))->qualifiesFor('public'));
	}//end testPublicAlwaysQualifies()


	/**
	 * Any other group qualifies only through membership.
	 *
	 * @return void
	 */
	public function testNamedGroupQualifiesOnlyThroughMembership(): void {
		$request = (new PropertyAccessRequest(object: []))->withUser(userId: 'alice', userGroups: ['staff']);

		self::assertTrue($request->qualifiesFor('staff'));
		self::assertFalse($request->qualifiesFor('finance'));
	}//end testNamedGroupQualifiesOnlyThroughMembership()


	/**
	 * Without a user no group but public qualifies.
	 *
	 * @return void
	 */
	public function testAnonymousQualifiesForNothingElse(): void {
		$request = (new PropertyAccessRequest(object: []))->withUser(userId: null, userGroups: []);

		self::assertFalse($request->qualifiesFor('authenticated'));
		self::assertFalse($request->qualifiesFor('staff'));
	}//end testAnonymousQualifiesForNothingElse()


	/**
	 * Without an explicit flag, membership of the admin group makes the caller an administrator.
	 *
	 * @return void
	 */
	public function testAdminGroupMakesAnAdministratorWhenNotStated(): void {
		$base = new PropertyAccessRequest(object: []);

		self::assertTrue($base->withUser(userId: 'root', userGroups: ['admin'])->isAdmin());
		self::assertFalse($base->withUser(userId: 'alice', userGroups: ['staff'])->isAdmin());
		self::assertFalse($base->isAdmin());
	}//end testAdminGroupMakesAnAdministratorWhenNotStated()


	/**
	 * An explicit administrator flag wins over group membership.
	 *
	 * @return void
	 */
	public function testExplicitAdministratorFlagWins(): void {
		$base = new PropertyAccessRequest(object: []);

		self::assertTrue($base->withUser(userId: 'alice', userGroups: [], administrator: true)->isAdmin());
		self::assertFalse($base->withUser(userId: 'root', userGroups: ['admin'], administrator: false)->isAdmin());
	}//end testExplicitAdministratorFlagWins()
}//end class
