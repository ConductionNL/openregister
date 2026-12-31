<?php

/**
 * Whether a user belongs to the tenant a flow runs for.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Kernel\Contracts\Core\TenancyInterface;
use OCA\OpenRegister\Service\Flow\FlowTenantMembership;
use PHPUnit\Framework\Attributes\CoversClass;
use RuntimeException;
use PHPUnit\Framework\TestCase;

/**
 * Membership is the organisation's own user list; an unknown organisation has no members.
 */
#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowTenantMembership::class)]
final class FlowTenantMembershipTest extends TestCase {

	/**
	 * A listed user is a member and an unlisted one is not.
	 *
	 * @return void
	 */
	public function testMembershipFollowsTheOrganisationsUsers(): void {
		$tenancy = $this->createMock(TenancyInterface::class);
		$tenancy->method('isMemberOfOrganisation')->willReturnCallback(
			static fn (string $organisationUuid, string $userId): bool => $organisationUuid === 'org-1' && $userId === 'alice'
		);
		$membership = new FlowTenantMembership(tenancy: $tenancy);

		$this->assertTrue($membership->isMember(uid: 'alice', organisation: 'org-1'));
		$this->assertFalse($membership->isMember(uid: 'mallory', organisation: 'org-1'));
	}//end testMembershipFollowsTheOrganisationsUsers()

	/**
	 * An organisation that cannot be read has no members: the check fails closed.
	 *
	 * @return void
	 */
	public function testAnUnreadableOrganisationHasNoMembers(): void {
		$tenancy = $this->createMock(TenancyInterface::class);
		$tenancy->method('isMemberOfOrganisation')->willThrowException(new RuntimeException('database gone'));

		$this->assertFalse((new FlowTenantMembership(tenancy: $tenancy))->isMember(uid: 'alice', organisation: 'org-x'));
	}//end testAnUnknownOrganisationHasNoMembers()
}//end class
