<?php

/**
 * ObjectScopeResolver asks Nextcloud who is an administrator.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/platform-provided-capabilities/specs/platform-provided-capabilities/spec.md#REQ-PPC-005
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Service\Rbac\ObjectScopeResolver;
use OCP\IGroupManager;
use PHPUnit\Framework\TestCase;

/**
 * An admin-group member outside `allowed_admin_ranges` is not admitted unconditionally.
 */
class ObjectScopeResolverAdministratorTest extends TestCase {

	/**
	 * A resolver whose group manager answers isAdmin with the given verdict.
	 *
	 * @param bool $isAdmin What Nextcloud answers.
	 *
	 * @return ObjectScopeResolver The resolver.
	 */
	private function resolverAnswering(bool $isAdmin): ObjectScopeResolver {
		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('isAdmin')->with('anna')->willReturn($isAdmin);

		return new ObjectScopeResolver(groupManager: $groupManager);
	}//end resolverAnswering()

	/**
	 * An admin-group member Nextcloud does not count as administrator (outside the range) is refused.
	 *
	 * @return void
	 */
	public function testAnAdminGroupMemberOutsideTheRangeIsNotAdmitted(): void {
		$resolver = $this->resolverAnswering(isAdmin: false);

		self::assertFalse($resolver->admitsUnconditionally(userId: 'anna', userGroups: ['admin'], objectOwner: 'bram'));
	}//end testAnAdminGroupMemberOutsideTheRangeIsNotAdmitted()

	/**
	 * An administrator Nextcloud confirms is admitted.
	 *
	 * @return void
	 */
	public function testAnAdministratorNextcloudConfirmsIsAdmitted(): void {
		$resolver = $this->resolverAnswering(isAdmin: true);

		self::assertTrue($resolver->admitsUnconditionally(userId: 'anna', userGroups: [], objectOwner: 'bram'));
	}//end testAnAdministratorNextcloudConfirmsIsAdmitted()

	/**
	 * The owner and the owning group still admit when Nextcloud says no administrator.
	 *
	 * @return void
	 */
	public function testOwnerAndOwningGroupStillAdmit(): void {
		$resolver = $this->resolverAnswering(isAdmin: false);

		self::assertTrue($resolver->admitsUnconditionally(userId: 'anna', userGroups: [], objectOwner: 'anna'));
		self::assertTrue(
			$resolver->admitsUnconditionally(userId: 'anna', userGroups: ['team-a'], objectOwner: 'bram', authorization: ['ownerGroup' => 'team-a'])
		);
	}//end testOwnerAndOwningGroupStillAdmit()

	/**
	 * Without a group manager the group list decides, as before.
	 *
	 * @return void
	 */
	public function testWithoutAGroupManagerTheGroupListDecides(): void {
		$resolver = new ObjectScopeResolver();

		self::assertTrue($resolver->admitsUnconditionally(userId: 'anna', userGroups: ['admin'], objectOwner: 'bram'));
		self::assertFalse($resolver->admitsUnconditionally(userId: 'anna', userGroups: ['staff'], objectOwner: 'bram'));
	}//end testWithoutAGroupManagerTheGroupListDecides()
}//end class
