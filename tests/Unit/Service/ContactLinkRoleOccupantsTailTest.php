<?php

/**
 * Tail tests for ContactLinkRoleOccupants: a link whose validity cannot be read.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/party-model/spec.md#requirement-a-party-holds-a-typed-role-on-an-object-for-a-period-req-prm-001
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\Service;

use DateTime;
use OCA\OpenRegister\Db\ContactLink;
use OCA\OpenRegister\Db\ContactLinkMapperInterface;
use OCA\OpenRegister\Service\ContactLinkRoleOccupants;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A link whose period throws gives no role; a readable link beside it still does.
 */
#[CoversClass(ContactLinkRoleOccupants::class)]
#[UsesClass(ContactLink::class)]
final class ContactLinkRoleOccupantsTailTest extends TestCase {

	/**
	 * The throwing link is passed over, the active one counts.
	 *
	 * @return void
	 */
	public function testALinkWhosePeriodThrowsGivesNoRole(): void {
		$broken = new class () extends ContactLink {
			/**
			 * Always fails to read the period.
			 *
			 * @param DateTime|null $today Ignored.
			 *
			 * @return bool
			 */
			public function isActiveOn(DateTime|null $today = null): bool {
				throw new RuntimeException('unreadable period');
			}
		};
		$broken->setUserId('jan');
		$broken->setRole('behandelaar');
		$active = new ContactLink();
		$active->setUserId('jan');
		$active->setRole('aanvrager');
		$links = $this->createMock(ContactLinkMapperInterface::class);
		$links->method('findByObjectUuid')->with('obj-1')->willReturn([$broken, $active]);

		$this->assertSame(['aanvrager'], (new ContactLinkRoleOccupants($links))->activeUserRoles('obj-1', 'jan'));
	}//end testALinkWhosePeriodThrowsGivesNoRole()
}//end class
